<?php
/**
 * Encrypted, non-public PDF artifact storage.
 *
 * @package Codela\CommerceToolkit
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Stores PDF bytes as authenticated ciphertext and returns portable manifests.
 *
 * Authorization, order-meta persistence and retention policy deliberately stay
 * with the calling module. This class owns only validation, encryption and safe
 * filesystem lifecycle operations.
 */
final class PrivatePdfArtifactStore {

    public const MAX_PDF_BYTES = 33554432; // 32 MiB.
    public const MIN_PDF_BYTES = 256;

    private const MANIFEST_VERSION = 1;
    private const MANIFEST_KIND    = 'codela_private_pdf';
    private const KEY_OPTION       = 'codela_private_pdf_artifact_key_v1';
    private const KEY_CONSTANT     = 'CODELA_PRIVATE_PDF_ARTIFACT_KEY';
    private const KEYRING_CONSTANT = 'CODELA_PRIVATE_PDF_ARTIFACT_KEYRING';
    private const KEY_BYTES        = 32;
    private const MAX_KEYRING_KEYS = 32;
    private const MAGIC_XCHACHA    = 'CDLPDF1X';
    private const MAGIC_GCM        = 'CDLPDF1G';
    private const ALG_XCHACHA      = 'xchacha20-poly1305-ietf';
    private const ALG_GCM          = 'aes-256-gcm';
    private const XCHACHA_NONCE    = 24;
    private const GCM_NONCE        = 12;
    private const AEAD_TAG_BYTES   = 16;

    private const INDEX_GUARD = "<?php\nhttp_response_code( 404 );\nexit;\n";
    private const APACHE_GUARD = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
    private const IIS_GUARD = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\"/><add accessType=\"Deny\" users=\"*\"/></authorization></security></system.webServer></configuration>\n";

    /** @var string */
    private $root;

    /** @var string */
    private $master_key = '';

    /** @var string */
    private $key_id = '';

    /** @var array<string,string> Exact key id => raw 32-byte key. */
    private $keys_by_id = [];

    /** @var int */
    private $site_id;

    /** @var bool */
    private $enforce_site_context = true;

    /** @var string */
    private $forced_algorithm = '';

    /** @var \WP_Error|null */
    private $configuration_error = null;

    /** @var array<string,bool> */
    private $temporary_files = [];

    /** @var string */
    private $runtime_directory = '';

    /** @var bool */
    private $shutdown_registered = false;

    /**
     * @param string   $root_dir         Optional absolute storage root for tests/custom deployments.
     * @param string   $raw_key          Optional raw 32-byte master key for tests.
     * @param int|null $site_id          Optional multisite id override.
     * @param string   $force_algorithm  Optional test override: xchacha20-poly1305-ietf|aes-256-gcm.
     */
    public function __construct(
        string $root_dir = '',
        string $raw_key = '',
        ?int $site_id = null,
        string $force_algorithm = ''
    ) {
        $this->root    = $this->resolve_root( $root_dir );
        $this->site_id = null !== $site_id
            ? max( 1, $site_id )
            : ( function_exists( 'get_current_blog_id' ) ? max( 1, (int) get_current_blog_id() ) : 1 );
        $this->enforce_site_context = null === $site_id;

        if ( '' !== $force_algorithm && ! in_array( $force_algorithm, [ self::ALG_XCHACHA, self::ALG_GCM ], true ) ) {
            $this->configuration_error = $this->error(
                'codela_private_pdf_algorithm_invalid',
                'The requested PDF encryption algorithm is invalid.'
            );
        }
        $this->forced_algorithm = $force_algorithm;

        if ( '' !== $raw_key ) {
            if ( self::KEY_BYTES !== strlen( $raw_key ) ) {
                $this->configuration_error = $this->error(
                    'codela_private_pdf_key_invalid',
                    'The private PDF key must contain exactly 32 raw bytes.'
                );
            } else {
                $this->master_key = $raw_key;
                $this->key_id     = $this->key_id_for( $raw_key );
                $this->keys_by_id = [ $this->key_id => $raw_key ];
            }
        } else {
            $keyring = $this->load_or_create_keyring();
            if ( $this->is_error( $keyring ) ) {
                $this->configuration_error = $keyring;
            } else {
                $this->master_key = $keyring['active_key'];
                $this->key_id     = $keyring['active_key_id'];
                $this->keys_by_id = $keyring['keys'];
            }
        }
    }

    /** Returns the configured absolute root without exposing it in manifests. */
    public function root_dir(): string {
        return $this->root;
    }

    /**
     * Encrypts validated PDF bytes and atomically commits a new artifact.
     *
     * @return array|\WP_Error Portable manifest on success.
     */
    public function store_bytes(
        int $order_id,
        string $purpose,
        string $bytes,
        string $original_name = '',
        string $source = 'admin_upload',
        int $created_by = 0
    ) {
        $context = $this->normalize_context( $order_id, $purpose );
        if ( $this->is_error( $context ) ) {
            return $context;
        }

        $valid_pdf = $this->validate_pdf_bytes( $bytes );
        if ( $this->is_error( $valid_pdf ) ) {
            return $valid_pdf;
        }

        $ready = $this->configuration_ready();
        if ( $this->is_error( $ready ) ) {
            return $ready;
        }

        $storage = $this->storage_context( $context['order_id'], $context['purpose'], true );
        if ( $this->is_error( $storage ) ) {
            return $storage;
        }

        $algorithm = $this->preferred_algorithm();
        if ( '' === $algorithm ) {
            return $this->error(
                'codela_private_pdf_crypto_unavailable',
                'No supported authenticated-encryption algorithm is available.'
            );
        }

        try {
            $artifact_id = bin2hex( random_bytes( 16 ) );
        } catch ( \Throwable $exception ) {
            return $this->error(
                'codela_private_pdf_random_failed',
                'A cryptographically secure artifact identifier could not be generated.'
            );
        }

        $relative_path = $storage['relative_purpose_dir'] . '/' . $artifact_id . '.cdlpdf';
        $target        = $this->root . '/' . $relative_path;
        if ( file_exists( $target ) || is_link( $target ) ) {
            return $this->error(
                'codela_private_pdf_artifact_collision',
                'The generated private PDF artifact identifier already exists.'
            );
        }

        $encrypted = $this->encrypt_bytes(
            $bytes,
            $context['order_id'],
            $context['purpose'],
            $artifact_id,
            $algorithm
        );
        if ( $this->is_error( $encrypted ) ) {
            return $encrypted;
        }

        $cipher_hash = hash( 'sha256', $encrypted['payload'] );
        $stored = $this->atomic_write_no_overwrite(
            $storage['purpose_dir'],
            $artifact_id . '.cdlpdf',
            $encrypted['payload'],
            $cipher_hash
        );
        if ( $this->is_error( $stored ) ) {
            return $stored;
        }

        return [
            'version'       => self::MANIFEST_VERSION,
            'kind'          => self::MANIFEST_KIND,
            'purpose'       => $context['purpose'],
            'order_id'      => $context['order_id'],
            'artifact_id'   => $artifact_id,
            'relative_path' => $relative_path,
            'sha256'        => hash( 'sha256', $bytes ),
            'bytes'         => strlen( $bytes ),
            'cipher_sha256' => $cipher_hash,
            'stored_bytes'  => strlen( $encrypted['payload'] ),
            'mime'          => 'application/pdf',
            'original_name' => $this->sanitize_original_name( $original_name ),
            'source'        => $this->normalize_slug( $source, 'admin_upload' ),
            'created_by'    => max( 0, $created_by ),
            'created_at'    => gmdate( 'c' ),
            'encryption'    => [
                'alg'    => $encrypted['algorithm'],
                'format' => $encrypted['format'],
                'key_id' => $this->key_id,
            ],
        ];
    }

    /**
     * Reads a bounded local file and delegates to store_bytes().
     *
     * @return array|\WP_Error
     */
    public function store_file(
        int $order_id,
        string $purpose,
        string $source_path,
        string $original_name = '',
        string $source = 'admin_upload',
        int $created_by = 0
    ) {
        $site_ready = $this->site_context_ready();
        if ( $this->is_error( $site_ready ) ) {
            return $site_ready;
        }

        if ( '' === $source_path || false !== strpos( $source_path, "\0" ) || is_link( $source_path ) ) {
            return $this->error(
                'codela_private_pdf_source_invalid',
                'The source PDF path is invalid.'
            );
        }

        $real_source = realpath( $source_path );
        if ( false === $real_source || ! is_file( $real_source ) || ! is_readable( $real_source ) ) {
            return $this->error(
                'codela_private_pdf_source_unreadable',
                'The source PDF file is not readable.'
            );
        }

        $size = @filesize( $real_source );
        if ( false === $size || $size < self::MIN_PDF_BYTES || $size > self::MAX_PDF_BYTES ) {
            return $this->error(
                'codela_private_pdf_size_invalid',
                'The PDF size is outside the permitted range.'
            );
        }

        $handle = @fopen( $real_source, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        if ( false === $handle ) {
            return $this->error(
                'codela_private_pdf_source_unreadable',
                'The source PDF file could not be opened.'
            );
        }

        $before = @fstat( $handle );
        $bytes  = @stream_get_contents( $handle, self::MAX_PDF_BYTES + 1 );
        $after  = @fstat( $handle );
        @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

        if (
            ! is_string( $bytes )
            || strlen( $bytes ) !== (int) $size
            || ! is_array( $before )
            || ! is_array( $after )
            || (int) ( $before['size'] ?? -1 ) !== (int) ( $after['size'] ?? -2 )
        ) {
            return $this->error(
                'codela_private_pdf_source_changed',
                'The source PDF changed or could not be read completely.'
            );
        }

        if ( '' === $original_name ) {
            $original_name = basename( $real_source );
        }

        return $this->store_bytes(
            $order_id,
            $purpose,
            $bytes,
            $original_name,
            $source,
            $created_by
        );
    }

    /**
     * Authenticates, decrypts and validates an artifact before returning bytes.
     *
     * @return string|\WP_Error
     */
    public function read_bytes( int $order_id, string $purpose, array $manifest ) {
        $ready = $this->configuration_ready();
        if ( $this->is_error( $ready ) ) {
            return $ready;
        }

        $resolved = $this->resolve_manifest_file( $order_id, $purpose, $manifest );
        if ( $this->is_error( $resolved ) ) {
            return $resolved;
        }

        $stored_size = @filesize( $resolved['path'] );
        if (
            false === $stored_size
            || $stored_size !== $resolved['stored_bytes']
            || $stored_size < 40
            || $stored_size > self::MAX_PDF_BYTES + 4096
        ) {
            return $this->error(
                'codela_private_pdf_stored_size_mismatch',
                'The encrypted PDF size does not match its manifest.'
            );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads only a verified, bounded plugin-owned ciphertext file.
        $payload = @file_get_contents( $resolved['path'] );
        if ( ! is_string( $payload ) || strlen( $payload ) !== $stored_size ) {
            return $this->error(
                'codela_private_pdf_read_failed',
                'The encrypted PDF could not be read completely.'
            );
        }

        if ( ! hash_equals( $resolved['cipher_sha256'], hash( 'sha256', $payload ) ) ) {
            return $this->error(
                'codela_private_pdf_cipher_hash_mismatch',
                'The encrypted PDF failed its storage hash verification.'
            );
        }

        $plaintext = $this->decrypt_bytes(
            $payload,
            $resolved['order_id'],
            $resolved['purpose'],
            $resolved['artifact_id'],
            $resolved['algorithm'],
            $resolved['format'],
            $resolved['master_key']
        );
        if ( $this->is_error( $plaintext ) ) {
            return $plaintext;
        }

        $valid_pdf = $this->validate_pdf_bytes( $plaintext );
        if ( $this->is_error( $valid_pdf ) ) {
            return $valid_pdf;
        }

        if (
            strlen( $plaintext ) !== $resolved['bytes']
            || ! hash_equals( $resolved['sha256'], hash( 'sha256', $plaintext ) )
        ) {
            return $this->error(
                'codela_private_pdf_plaintext_mismatch',
                'The decrypted PDF does not match its manifest.'
            );
        }

        return $plaintext;
    }

    /**
     * Creates a short-lived, permission-restricted plaintext PDF for APIs such
     * as PHPMailer that require a local attachment path.
     *
     * @return string|\WP_Error Absolute temporary path.
     */
    public function materialize(
        int $order_id,
        string $purpose,
        array $manifest,
        string $filename = ''
    ) {
        $bytes = $this->read_bytes( $order_id, $purpose, $manifest );
        if ( $this->is_error( $bytes ) ) {
            return $bytes;
        }

        $runtime = $this->ensure_runtime_directory();
        if ( $this->is_error( $runtime ) ) {
            return $runtime;
        }

        $name = $this->sanitize_original_name( $filename );
        if ( '' === $name ) {
            $name = $this->sanitize_original_name( (string) ( $manifest['original_name'] ?? '' ) );
        }
        $base = preg_replace( '/\.pdf$/i', '', $name );
        $base = is_string( $base ) && '' !== $base ? $base : 'document';
        $base = (string) preg_replace( '/[^A-Za-z0-9._-]+/', '-', $base );
        $base = trim( $base, '.-_' );
        $base = '' !== $base ? $base : 'document';

        try {
            $suffix = bin2hex( random_bytes( 8 ) );
        } catch ( \Throwable $exception ) {
            return $this->error(
                'codela_private_pdf_random_failed',
                'A secure temporary filename could not be generated.'
            );
        }

        $temporary_name = substr( $base, 0, 120 ) . '-' . $suffix . '.pdf';
        $stored = $this->atomic_write_no_overwrite(
            $runtime,
            $temporary_name,
            $bytes,
            hash( 'sha256', $bytes )
        );
        if ( $this->is_error( $stored ) ) {
            return $stored;
        }

        $path = $this->normalize_path( $stored );
        $this->temporary_files[ $path ] = true;
        if ( ! $this->shutdown_registered && function_exists( 'register_shutdown_function' ) ) {
            register_shutdown_function( [ $this, 'cleanup_temporary_files' ] );
            $this->shutdown_registered = true;
        }

        return $stored;
    }

    /**
     * Removes this instance's leases immediately and bounded crash-left leases
     * after a grace period. The latter lets cron use a fresh store instance.
     *
     * @return int|\WP_Error Number of plaintext files removed.
     */
    public function cleanup_temporary_files( int $max_age = 3600, int $limit = 100 ) {
        $strict  = $max_age <= 0;
        $removed = 0;

        // Exact leases registered by this object remain safe to remove even if
        // another component switched the current blog before shutdown.
        foreach ( array_keys( $this->temporary_files ) as $path ) {
            if ( $this->is_registered_runtime_file( $path ) ) {
                $existed = file_exists( $path ) || is_link( $path );
                $this->delete_file( $path );
                if ( file_exists( $path ) || is_link( $path ) ) {
                    return $this->error( 'codela_private_pdf_runtime_delete_failed', 'A private PDF plaintext lease could not be deleted.' );
                }
                if ( $existed ) {
                    $removed++;
                }
            }
            unset( $this->temporary_files[ $path ] );
        }

        // A fresh-instance scan derives paths from site/key context, so never
        // run that broader cleanup after switch_to_blog() without reinstantiation.
        $site_ready = $this->site_context_ready();
        if ( $this->is_error( $site_ready ) ) {
            return $site_ready;
        }

        // A zero grace period is reserved for explicit uninstall cleanup.
        // Normal request/cron callers use the one-hour default or a positive
        // grace period so another in-flight mail request is never disturbed.
        $max_age = max( 0, $max_age );
        $limit   = max( 1, min( 500, $limit ) );
        $runtime_candidates = [];
        if ( '' !== $this->runtime_directory ) {
            $runtime_candidates[ $this->normalize_path( $this->runtime_directory ) ] = true;
        }
        foreach ( $this->keys_by_id as $key ) {
            $candidate = $this->runtime_directory_candidate( $key );
            if ( '' !== $candidate ) {
                $runtime_candidates[ $this->normalize_path( $candidate ) ] = true;
            }
        }

        $inspected = 0;
        $cutoff    = time() - $max_age;
        $limit_reached = false;
        foreach ( array_keys( $runtime_candidates ) as $runtime ) {
            if ( '' === $runtime || ( ! file_exists( $runtime ) && ! is_link( $runtime ) ) ) {
                continue;
            }
            if ( is_link( $runtime ) || ! is_dir( $runtime ) ) {
                if ( $strict ) {
                    return $this->error( 'codela_private_pdf_runtime_unsafe', 'The private PDF runtime directory is unsafe.' );
                }
                continue;
            }

            $real_runtime = realpath( $runtime );
            if ( false === $real_runtime || ! $this->paths_equal( $real_runtime, $runtime ) ) {
                if ( $strict ) {
                    return $this->error( 'codela_private_pdf_runtime_unresolved', 'The private PDF runtime directory could not be resolved safely.' );
                }
                continue;
            }

            foreach ( $this->public_roots() as $public_root ) {
                if ( $this->path_is_within( $real_runtime, $public_root ) || $this->paths_equal( $real_runtime, $public_root ) ) {
                    return $this->error( 'codela_private_pdf_runtime_public', 'The private PDF runtime directory is inside a public web root.' );
                }
            }

            $entries = @scandir( $real_runtime );
            if ( ! is_array( $entries ) ) {
                if ( $strict ) {
                    return $this->error( 'codela_private_pdf_runtime_scan_failed', 'The private PDF runtime directory could not be inspected.' );
                }
                continue;
            }
            foreach ( $entries as $entry ) {
                if ( '.' === $entry || '..' === $entry ) {
                    continue;
                }
                $is_lease = 1 === preg_match( '/^[A-Za-z0-9._-]+-[a-f0-9]{16}\.pdf$/', $entry );
                $is_atomic_temporary = 1 === preg_match( '/^\.codela-write-[A-Za-z0-9._-]+$/', $entry );
                if ( ! $is_lease && ! $is_atomic_temporary ) {
                    if ( $strict ) {
                        return $this->error( 'codela_private_pdf_runtime_unknown_entry', 'The private PDF runtime directory contains an unknown entry.' );
                    }
                    continue;
                }
                if ( $inspected >= $limit ) {
                    $limit_reached = true;
                    break 2;
                }
                $inspected++;
                $path  = $this->normalize_path( $real_runtime ) . '/' . $entry;
                $mtime = @filemtime( $path );
                if ( is_link( $path ) || ! is_file( $path ) || false === $mtime ) {
                    if ( $strict ) {
                        return $this->error( 'codela_private_pdf_runtime_entry_unsafe', 'A private PDF runtime entry is unsafe.' );
                    }
                    continue;
                }
                if ( ! isset( $this->temporary_files[ $path ] ) && $mtime <= $cutoff ) {
                    $this->delete_file( $path );
                    if ( file_exists( $path ) || is_link( $path ) ) {
                        return $this->error( 'codela_private_pdf_runtime_delete_failed', 'A private PDF plaintext lease could not be deleted.' );
                    }
                    $removed++;
                } elseif ( $strict ) {
                    return $this->error( 'codela_private_pdf_runtime_entry_active', 'A private PDF plaintext lease is still active.' );
                }
            }

            $entries = @scandir( $runtime );
            if ( is_array( $entries ) && 2 === count( $entries ) ) {
                @rmdir( $runtime ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            }
        }

        if ( $limit_reached ) {
            return $this->error( 'codela_private_pdf_runtime_cleanup_limit', 'Private PDF plaintext cleanup reached its safety limit.' );
        }

        return $removed;
    }

    /**
     * Deletes one exact artifact after validating its context and path.
     *
     * @return true|\WP_Error
     */
    public function delete_artifact( int $order_id, string $purpose, array $manifest ) {
        $ready = $this->configuration_ready();
        if ( $this->is_error( $ready ) ) {
            return $ready;
        }

        $structure = $this->validate_manifest( $order_id, $purpose, $manifest );
        if ( $this->is_error( $structure ) ) {
            return $structure;
        }

        $root = $this->ensure_root();
        if ( $this->is_error( $root ) ) {
            return $root;
        }

        $path = $this->root . '/' . $structure['relative_path'];
        if ( ! file_exists( $path ) && ! is_link( $path ) ) {
            return true;
        }

        $resolved = $this->resolve_manifest_file( $order_id, $purpose, $manifest );
        if ( $this->is_error( $resolved ) ) {
            return $resolved;
        }

        $this->delete_file( $resolved['path'] );
        if ( file_exists( $resolved['path'] ) || is_link( $resolved['path'] ) ) {
            return $this->error(
                'codela_private_pdf_delete_failed',
                'The private PDF artifact could not be deleted.'
            );
        }

        $this->remove_empty_context_directories( $resolved['purpose_dir'], $resolved['order_dir'] );
        return true;
    }

    /**
     * Deletes every owned artifact in one order/purpose directory.
     * Unknown files, links and nested directories make the operation fail closed.
     *
     * @return true|\WP_Error
     */
    public function delete_order_artifacts( int $order_id, string $purpose ) {
        $context = $this->normalize_context( $order_id, $purpose );
        if ( $this->is_error( $context ) ) {
            return $context;
        }

        $ready = $this->configuration_ready();
        if ( $this->is_error( $ready ) ) {
            return $ready;
        }

        if ( ! file_exists( $this->root ) && ! is_link( $this->root ) ) {
            return true;
        }

        $root = $this->ensure_root();
        if ( $this->is_error( $root ) ) {
            return $root;
        }

        foreach ( $this->keys_by_id as $master_key ) {
            $deleted = $this->delete_order_artifacts_for_key(
                $context['order_id'],
                $context['purpose'],
                $master_key
            );
            if ( $this->is_error( $deleted ) ) {
                return $deleted;
            }
        }

        return true;
    }

    /** @return true|\WP_Error */
    private function delete_order_artifacts_for_key( int $order_id, string $purpose, string $master_key ) {
        $storage = $this->storage_context( $order_id, $purpose, false, $master_key );
        if ( $this->is_error( $storage ) ) {
            return $storage;
        }

        $directory = $storage['purpose_dir'];
        if ( ! file_exists( $directory ) && ! is_link( $directory ) ) {
            return true;
        }
        if ( is_link( $storage['order_dir'] ) || is_link( $directory ) || ! is_dir( $directory ) ) {
            return $this->error(
                'codela_private_pdf_delete_directory_invalid',
                'The private PDF artifact directory is unsafe.'
            );
        }

        $real_root      = realpath( $this->root );
        $real_order     = realpath( $storage['order_dir'] );
        $real_directory = realpath( $directory );
        if (
            false === $real_root
            || false === $real_order
            || false === $real_directory
            || ! $this->paths_equal( $real_directory, $directory )
            || ! $this->path_is_within( $real_order, $real_root )
            || ! $this->path_is_within( $real_directory, $real_order )
        ) {
            return $this->error(
                'codela_private_pdf_delete_path_invalid',
                'The private PDF artifact directory could not be resolved safely.'
            );
        }

        $entries = @scandir( $real_directory );
        if ( false === $entries ) {
            return $this->error(
                'codela_private_pdf_delete_scan_failed',
                'The private PDF artifact directory could not be inspected.'
            );
        }

        $owned = [];
        foreach ( $entries as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }
            if (
                ! preg_match( '/^[a-f0-9]{32}\.cdlpdf$/', $entry )
                && ! preg_match( '/^\.codela-write-[A-Za-z0-9._-]+$/', $entry )
            ) {
                return $this->error(
                    'codela_private_pdf_delete_unknown_entry',
                    'The private PDF directory contains an unknown entry.'
                );
            }

            $path = $real_directory . '/' . $entry;
            if ( is_link( $path ) || ! is_file( $path ) ) {
                return $this->error(
                    'codela_private_pdf_delete_entry_invalid',
                    'The private PDF directory contains an unsafe entry.'
                );
            }
            $owned[] = $path;
        }

        foreach ( $owned as $path ) {
            $this->delete_file( $path );
            if ( file_exists( $path ) || is_link( $path ) ) {
                return $this->error(
                    'codela_private_pdf_delete_failed',
                    'A private PDF artifact could not be deleted.'
                );
            }
        }

        $this->remove_empty_context_directories( $real_directory, $real_order );
        return true;
    }

    /**
     * Bounded cleanup for crash-left atomic temporary files.
     *
     * @return int|\WP_Error Number of files removed.
     */
    public function cleanup_stale_storage_temporary_files( int $max_age = 86400, int $limit = 100 ) {
        $ready = $this->configuration_ready();
        if ( $this->is_error( $ready ) ) {
            return $ready;
        }

        $max_age = max( 300, $max_age );
        $limit   = max( 1, min( 500, $limit ) );

        if ( ! file_exists( $this->root ) && ! is_link( $this->root ) ) {
            return 0;
        }

        $root = $this->ensure_root( false );
        if ( $this->is_error( $root ) ) {
            return $root;
        }

        $removed   = 0;
        $inspected = 0;
        $cutoff    = time() - $max_age;
        $orders    = @scandir( $this->root );
        if ( ! is_array( $orders ) ) {
            return $this->error( 'codela_private_pdf_cleanup_scan_failed', 'Private PDF storage could not be inspected.' );
        }

        foreach ( $orders as $order_entry ) {
            if ( $inspected >= $limit ) {
                break;
            }
            if ( ! preg_match( '/^[a-f0-9]{40}$/', $order_entry ) ) {
                continue;
            }
            $order_dir = $this->root . '/' . $order_entry;
            if ( is_link( $order_dir ) || ! is_dir( $order_dir ) ) {
                continue;
            }
            $purposes = @scandir( $order_dir );
            if ( ! is_array( $purposes ) ) {
                continue;
            }
            foreach ( $purposes as $purpose_entry ) {
                if ( $inspected >= $limit ) {
                    break 2;
                }
                if ( ! preg_match( '/^[a-z0-9_-]{1,80}$/', $purpose_entry ) ) {
                    continue;
                }
                $purpose_dir = $order_dir . '/' . $purpose_entry;
                if ( is_link( $purpose_dir ) || ! is_dir( $purpose_dir ) ) {
                    continue;
                }
                $entries = @scandir( $purpose_dir );
                if ( ! is_array( $entries ) ) {
                    continue;
                }
                foreach ( $entries as $entry ) {
                    if ( $inspected >= $limit ) {
                        break 3;
                    }
                    if ( ! preg_match( '/^\.codela-write-[A-Za-z0-9._-]+$/', $entry ) ) {
                        continue;
                    }
                    $inspected++;
                    $path  = $purpose_dir . '/' . $entry;
                    $mtime = @filemtime( $path );
                    if ( ! is_link( $path ) && is_file( $path ) && false !== $mtime && $mtime <= $cutoff ) {
                        $this->delete_file( $path );
                        if ( ! file_exists( $path ) ) {
                            $removed++;
                        }
                    }
                }
            }
        }

        return $removed;
    }

    /** @return array|\WP_Error */
    private function normalize_context( int $order_id, string $purpose ) {
        if ( $order_id <= 0 ) {
            return $this->error(
                'codela_private_pdf_order_invalid',
                'A positive order id is required.'
            );
        }

        $normalized_purpose = $this->normalize_slug( $purpose );
        if ( '' === $normalized_purpose || strlen( $normalized_purpose ) > 80 ) {
            return $this->error(
                'codela_private_pdf_purpose_invalid',
                'The private PDF purpose is invalid.'
            );
        }

        return [
            'order_id' => $order_id,
            'purpose'  => $normalized_purpose,
        ];
    }

    /** @return true|\WP_Error */
    private function validate_pdf_bytes( string $pdf ) {
        $length = strlen( $pdf );
        if ( $length < self::MIN_PDF_BYTES || $length > self::MAX_PDF_BYTES ) {
            return $this->error(
                'codela_private_pdf_size_invalid',
                'The PDF size is outside the permitted range.',
                [ 'bytes' => $length ]
            );
        }

        if ( 0 !== strncmp( $pdf, '%PDF-', 5 ) ) {
            return $this->error(
                'codela_private_pdf_signature_invalid',
                'The artifact does not have a valid PDF signature.'
            );
        }

        if ( false === strpos( substr( $pdf, -2048 ), '%%EOF' ) ) {
            return $this->error(
                'codela_private_pdf_eof_invalid',
                'The PDF artifact is incomplete.'
            );
        }

        return true;
    }

    /** @return true|\WP_Error */
    private function configuration_ready() {
        $site_ready = $this->site_context_ready();
        if ( $this->is_error( $site_ready ) ) {
            return $site_ready;
        }
        if ( $this->configuration_error instanceof \WP_Error ) {
            return $this->configuration_error;
        }
        if (
            '' === $this->root
            || '' === $this->master_key
            || self::KEY_BYTES !== strlen( $this->master_key )
            || '' === $this->key_id
            || ! isset( $this->keys_by_id[ $this->key_id ] )
        ) {
            return $this->error(
                'codela_private_pdf_configuration_invalid',
                'Private PDF storage is not configured securely.'
            );
        }
        return true;
    }

    /** @return true|\WP_Error */
    private function site_context_ready() {
        if ( ! $this->enforce_site_context || ! function_exists( 'get_current_blog_id' ) ) {
            return true;
        }

        $current_site_id = max( 1, (int) get_current_blog_id() );
        if ( $current_site_id !== $this->site_id ) {
            return $this->error(
                'codela_private_pdf_site_context_changed',
                'The private PDF store cannot be reused after the WordPress site context changes.'
            );
        }

        return true;
    }

    /** @return array|\WP_Error */
    private function storage_context( int $order_id, string $purpose, bool $create, string $master_key = '' ) {
        $root = $this->ensure_root( $create );
        if ( $this->is_error( $root ) ) {
            return $root;
        }

        if ( '' === $master_key ) {
            $master_key = $this->master_key;
        }
        if ( self::KEY_BYTES !== strlen( $master_key ) ) {
            return $this->error(
                'codela_private_pdf_key_invalid',
                'The private PDF storage key is invalid.'
            );
        }

        $order_folder = substr(
            hash_hmac(
                'sha256',
                'codela-private-pdf-folder/v1|site:' . $this->site_id . '|order:' . $order_id,
                $master_key
            ),
            0,
            40
        );
        $order_dir   = $this->root . '/' . $order_folder;
        $purpose_dir = $order_dir . '/' . $purpose;

        if ( $create ) {
            $order_ready = $this->ensure_child_directory( $order_dir, $this->root );
            if ( $this->is_error( $order_ready ) ) {
                return $order_ready;
            }
            $purpose_ready = $this->ensure_child_directory( $purpose_dir, $order_dir );
            if ( $this->is_error( $purpose_ready ) ) {
                return $purpose_ready;
            }
        }

        return [
            'order_folder'        => $order_folder,
            'order_dir'           => $order_dir,
            'purpose_dir'         => $purpose_dir,
            'relative_purpose_dir'=> $order_folder . '/' . $purpose,
        ];
    }

    /** @return string|\WP_Error */
    private function ensure_root( bool $create = true ) {
        if ( '' === $this->root || ! $this->is_absolute_path( $this->root ) || $this->is_broad_root( $this->root ) ) {
            return $this->error(
                'codela_private_pdf_root_invalid',
                'The private PDF root must be a specific absolute directory.'
            );
        }

        if ( ! file_exists( $this->root ) && ! is_link( $this->root ) ) {
            if ( ! $create ) {
                return $this->error(
                    'codela_private_pdf_root_missing',
                    'The private PDF root does not exist.'
                );
            }
            if ( ! $this->make_directory( $this->root ) ) {
                return $this->error(
                    'codela_private_pdf_root_create_failed',
                    'The private PDF root could not be created.'
                );
            }
        }

        if ( is_link( $this->root ) || ! is_dir( $this->root ) ) {
            return $this->error(
                'codela_private_pdf_root_unsafe',
                'The private PDF root is not a safe directory.'
            );
        }

        $real_root = realpath( $this->root );
        if ( false === $real_root || ! $this->paths_equal( $real_root, $this->root ) ) {
            return $this->error(
                'codela_private_pdf_root_unresolved',
                'The private PDF root could not be resolved safely.'
            );
        }

        @chmod( $real_root, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        if ( ! $this->protect_root( $real_root ) ) {
            return $this->error(
                'codela_private_pdf_guard_failed',
                'The private PDF storage guards could not be established.'
            );
        }

        return $this->normalize_path( $real_root );
    }

    /** @return true|\WP_Error */
    private function ensure_child_directory( string $directory, string $parent ) {
        if ( ! file_exists( $directory ) && ! is_link( $directory ) && ! $this->make_directory( $directory ) ) {
            return $this->error(
                'codela_private_pdf_directory_create_failed',
                'A private PDF artifact directory could not be created.'
            );
        }

        if ( is_link( $directory ) || ! is_dir( $directory ) ) {
            return $this->error(
                'codela_private_pdf_directory_unsafe',
                'A private PDF artifact directory is unsafe.'
            );
        }

        $real_directory = realpath( $directory );
        $real_parent    = realpath( $parent );
        if (
            false === $real_directory
            || false === $real_parent
            || ! $this->paths_equal( $real_directory, $directory )
            || ! $this->path_is_within( $real_directory, $real_parent )
        ) {
            return $this->error(
                'codela_private_pdf_directory_unresolved',
                'A private PDF artifact directory could not be resolved safely.'
            );
        }

        @chmod( $real_directory, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        return true;
    }

    private function protect_root( string $root ): bool {
        $guards = [
            'index.php' => self::INDEX_GUARD,
            '.htaccess' => self::APACHE_GUARD,
            'web.config'=> self::IIS_GUARD,
        ];

        foreach ( $guards as $filename => $contents ) {
            $path = $root . '/' . $filename;
            if ( is_link( $path ) || is_dir( $path ) ) {
                return false;
            }
            if ( file_exists( $path ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Verifies a fixed, tiny guard file.
                $existing = @file_get_contents( $path );
                if ( ! is_string( $existing ) || ! hash_equals( $contents, $existing ) ) {
                    return false;
                }
                @chmod( $path, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
                continue;
            }

            $handle = @fopen( $path, 'x+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ( false === $handle ) {
                if ( ! file_exists( $path ) || is_link( $path ) ) {
                    return false;
                }
                // Another request may have won the exclusive-create race.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                $existing = @file_get_contents( $path );
                if ( ! is_string( $existing ) || ! hash_equals( $contents, $existing ) ) {
                    return false;
                }
                continue;
            }

            $written = $this->write_all( $handle, $contents );
            @fflush( $handle );
            @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            @chmod( $path, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ( ! $written ) {
                $this->delete_file( $path );
                return false;
            }
        }

        return true;
    }

    /** @return array|\WP_Error */
    private function encrypt_bytes(
        string $plaintext,
        int $order_id,
        string $purpose,
        string $artifact_id,
        string $algorithm
    ) {
        $key = $this->artifact_key( $artifact_id, $algorithm );
        $aad = $this->aad( $order_id, $purpose, $artifact_id, $algorithm );

        try {
            if ( self::ALG_XCHACHA === $algorithm ) {
                if ( ! $this->xchacha_available() ) {
                    return $this->error( 'codela_private_pdf_crypto_unavailable', 'XChaCha20-Poly1305 is unavailable.' );
                }
                $nonce      = random_bytes( self::XCHACHA_NONCE );
                $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( $plaintext, $aad, $nonce, $key );
                return [
                    'payload'   => self::MAGIC_XCHACHA . $nonce . $ciphertext,
                    'algorithm' => self::ALG_XCHACHA,
                    'format'    => self::MAGIC_XCHACHA,
                ];
            }

            if ( self::ALG_GCM === $algorithm && $this->gcm_available() ) {
                $nonce      = random_bytes( self::GCM_NONCE );
                $tag        = '';
                $ciphertext = openssl_encrypt(
                    $plaintext,
                    'aes-256-gcm',
                    $key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    $aad,
                    self::AEAD_TAG_BYTES
                );
                if ( false === $ciphertext || self::AEAD_TAG_BYTES !== strlen( $tag ) ) {
                    return $this->error( 'codela_private_pdf_encrypt_failed', 'AES-256-GCM encryption failed.' );
                }
                return [
                    'payload'   => self::MAGIC_GCM . $nonce . $tag . $ciphertext,
                    'algorithm' => self::ALG_GCM,
                    'format'    => self::MAGIC_GCM,
                ];
            }
        } catch ( \Throwable $exception ) {
            return $this->error( 'codela_private_pdf_encrypt_failed', 'Private PDF encryption failed.' );
        }

        return $this->error( 'codela_private_pdf_crypto_unavailable', 'No supported PDF encryption algorithm is available.' );
    }

    /** @return string|\WP_Error */
    private function decrypt_bytes(
        string $payload,
        int $order_id,
        string $purpose,
        string $artifact_id,
        string $algorithm,
        string $format,
        string $master_key
    ) {
        $key = $this->artifact_key( $artifact_id, $algorithm, $master_key );
        $aad = $this->aad( $order_id, $purpose, $artifact_id, $algorithm );

        try {
            if ( self::ALG_XCHACHA === $algorithm && self::MAGIC_XCHACHA === $format ) {
                if ( ! $this->xchacha_available() || strlen( $payload ) < 8 + self::XCHACHA_NONCE + self::AEAD_TAG_BYTES ) {
                    return $this->error( 'codela_private_pdf_decrypt_failed', 'The encrypted PDF cannot be opened.' );
                }
                if ( self::MAGIC_XCHACHA !== substr( $payload, 0, 8 ) ) {
                    return $this->error( 'codela_private_pdf_format_mismatch', 'The encrypted PDF format does not match its manifest.' );
                }
                $nonce      = substr( $payload, 8, self::XCHACHA_NONCE );
                $ciphertext = substr( $payload, 8 + self::XCHACHA_NONCE );
                $plaintext  = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt( $ciphertext, $aad, $nonce, $key );
                return false === $plaintext
                    ? $this->error( 'codela_private_pdf_decrypt_failed', 'The encrypted PDF failed authentication.' )
                    : $plaintext;
            }

            if ( self::ALG_GCM === $algorithm && self::MAGIC_GCM === $format ) {
                if ( ! $this->gcm_available() || strlen( $payload ) < 8 + self::GCM_NONCE + self::AEAD_TAG_BYTES ) {
                    return $this->error( 'codela_private_pdf_decrypt_failed', 'The encrypted PDF cannot be opened.' );
                }
                if ( self::MAGIC_GCM !== substr( $payload, 0, 8 ) ) {
                    return $this->error( 'codela_private_pdf_format_mismatch', 'The encrypted PDF format does not match its manifest.' );
                }
                $nonce      = substr( $payload, 8, self::GCM_NONCE );
                $tag        = substr( $payload, 8 + self::GCM_NONCE, self::AEAD_TAG_BYTES );
                $ciphertext = substr( $payload, 8 + self::GCM_NONCE + self::AEAD_TAG_BYTES );
                $plaintext  = openssl_decrypt(
                    $ciphertext,
                    'aes-256-gcm',
                    $key,
                    OPENSSL_RAW_DATA,
                    $nonce,
                    $tag,
                    $aad
                );
                return false === $plaintext
                    ? $this->error( 'codela_private_pdf_decrypt_failed', 'The encrypted PDF failed authentication.' )
                    : $plaintext;
            }
        } catch ( \Throwable $exception ) {
            return $this->error( 'codela_private_pdf_decrypt_failed', 'The encrypted PDF failed authentication.' );
        }

        return $this->error( 'codela_private_pdf_format_invalid', 'The encrypted PDF format is unsupported.' );
    }

    /** @return array|\WP_Error */
    private function validate_manifest( int $order_id, string $purpose, array $manifest ) {
        $context = $this->normalize_context( $order_id, $purpose );
        if ( $this->is_error( $context ) ) {
            return $context;
        }

        if (
            self::MANIFEST_VERSION !== (int) ( $manifest['version'] ?? 0 )
            || self::MANIFEST_KIND !== (string) ( $manifest['kind'] ?? '' )
            || $context['order_id'] !== (int) ( $manifest['order_id'] ?? 0 )
            || $context['purpose'] !== (string) ( $manifest['purpose'] ?? '' )
        ) {
            return $this->error(
                'codela_private_pdf_manifest_context_invalid',
                'The private PDF manifest does not match this order and purpose.'
            );
        }

        $artifact_id = strtolower( (string) ( $manifest['artifact_id'] ?? '' ) );
        $sha256       = strtolower( (string) ( $manifest['sha256'] ?? '' ) );
        $cipher_hash  = strtolower( (string) ( $manifest['cipher_sha256'] ?? '' ) );
        $bytes        = (int) ( $manifest['bytes'] ?? 0 );
        $stored_bytes = (int) ( $manifest['stored_bytes'] ?? 0 );
        $encryption   = isset( $manifest['encryption'] ) && is_array( $manifest['encryption'] )
            ? $manifest['encryption']
            : [];
        $algorithm    = (string) ( $encryption['alg'] ?? '' );
        $format       = (string) ( $encryption['format'] ?? '' );
        $key_id       = (string) ( $encryption['key_id'] ?? '' );

        if ( ! preg_match( '/^[a-f0-9]{32}$/', $artifact_id ) ) {
            return $this->error( 'codela_private_pdf_manifest_id_invalid', 'The private PDF artifact id is invalid.' );
        }
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $sha256 ) || ! preg_match( '/^[a-f0-9]{64}$/', $cipher_hash ) ) {
            return $this->error( 'codela_private_pdf_manifest_hash_invalid', 'The private PDF manifest hashes are invalid.' );
        }
        if (
            $bytes < self::MIN_PDF_BYTES
            || $bytes > self::MAX_PDF_BYTES
            || $stored_bytes < 40
            || $stored_bytes > self::MAX_PDF_BYTES + 4096
        ) {
            return $this->error( 'codela_private_pdf_manifest_size_invalid', 'The private PDF manifest sizes are invalid.' );
        }
        if ( 'application/pdf' !== (string) ( $manifest['mime'] ?? '' ) ) {
            return $this->error( 'codela_private_pdf_manifest_mime_invalid', 'The private PDF MIME type is invalid.' );
        }
        if ( ! preg_match( '/^k-[a-f0-9]{16}$/', $key_id ) || ! isset( $this->keys_by_id[ $key_id ] ) ) {
            return $this->error( 'codela_private_pdf_key_mismatch', 'The key required by the private PDF manifest is unavailable.' );
        }
        $manifest_key = $this->keys_by_id[ $key_id ];
        if (
            ! in_array( $algorithm, [ self::ALG_XCHACHA, self::ALG_GCM ], true )
            || ( self::ALG_XCHACHA === $algorithm && self::MAGIC_XCHACHA !== $format )
            || ( self::ALG_GCM === $algorithm && self::MAGIC_GCM !== $format )
        ) {
            return $this->error( 'codela_private_pdf_manifest_encryption_invalid', 'The private PDF encryption metadata is invalid.' );
        }

        $storage = $this->storage_context( $context['order_id'], $context['purpose'], false, $manifest_key );
        if ( $this->is_error( $storage ) ) {
            return $storage;
        }
        $expected_relative = $storage['relative_purpose_dir'] . '/' . $artifact_id . '.cdlpdf';
        $relative_path     = str_replace( '\\', '/', (string) ( $manifest['relative_path'] ?? '' ) );
        if (
            '' === $relative_path
            || false !== strpos( $relative_path, "\0" )
            || false !== strpos( $relative_path, '../' )
            || false !== strpos( $relative_path, '/..' )
            || ! hash_equals( $expected_relative, $relative_path )
        ) {
            return $this->error( 'codela_private_pdf_manifest_path_invalid', 'The private PDF manifest path is invalid.' );
        }

        return [
            'order_id'      => $context['order_id'],
            'purpose'       => $context['purpose'],
            'artifact_id'   => $artifact_id,
            'relative_path' => $relative_path,
            'sha256'        => $sha256,
            'bytes'         => $bytes,
            'cipher_sha256' => $cipher_hash,
            'stored_bytes'  => $stored_bytes,
            'algorithm'     => $algorithm,
            'format'        => $format,
            'key_id'        => $key_id,
            'master_key'    => $manifest_key,
            'order_dir'     => $storage['order_dir'],
            'purpose_dir'   => $storage['purpose_dir'],
        ];
    }

    /** @return array|\WP_Error */
    private function resolve_manifest_file( int $order_id, string $purpose, array $manifest ) {
        $validated = $this->validate_manifest( $order_id, $purpose, $manifest );
        if ( $this->is_error( $validated ) ) {
            return $validated;
        }

        $root = $this->ensure_root( false );
        if ( $this->is_error( $root ) ) {
            return $root;
        }

        $path = $this->root . '/' . $validated['relative_path'];
        if (
            is_link( $validated['order_dir'] )
            || is_link( $validated['purpose_dir'] )
            || is_link( $path )
            || ! is_file( $path )
        ) {
            return $this->error( 'codela_private_pdf_file_missing', 'The private PDF artifact is missing or unsafe.' );
        }

        $real_root    = realpath( $this->root );
        $real_order   = realpath( $validated['order_dir'] );
        $real_purpose = realpath( $validated['purpose_dir'] );
        $real_path    = realpath( $path );
        if (
            false === $real_root
            || false === $real_order
            || false === $real_purpose
            || false === $real_path
            || ! $this->paths_equal( $real_order, $validated['order_dir'] )
            || ! $this->paths_equal( $real_purpose, $validated['purpose_dir'] )
            || ! $this->paths_equal( $real_path, $path )
            || ! $this->path_is_within( $real_order, $real_root )
            || ! $this->path_is_within( $real_purpose, $real_order )
            || ! $this->path_is_within( $real_path, $real_purpose )
        ) {
            return $this->error( 'codela_private_pdf_file_outside_root', 'The private PDF artifact is outside protected storage.' );
        }

        $validated['path']        = $this->normalize_path( $real_path );
        $validated['order_dir']   = $this->normalize_path( $real_order );
        $validated['purpose_dir'] = $this->normalize_path( $real_purpose );
        return $validated;
    }

    /** @return string|\WP_Error */
    private function ensure_runtime_directory() {
        if ( '' !== $this->runtime_directory ) {
            if ( ! is_link( $this->runtime_directory ) && is_dir( $this->runtime_directory ) ) {
                return $this->runtime_directory;
            }
            if ( is_link( $this->runtime_directory ) || file_exists( $this->runtime_directory ) ) {
                return $this->error( 'codela_private_pdf_runtime_unsafe', 'The private PDF runtime directory is unsafe.' );
            }

            // A previous cleanup (possibly from another request) may remove an
            // empty runtime directory. Re-resolve and recreate the same keyed
            // directory, but never replace an existing unexpected filesystem
            // object.
            $this->runtime_directory = '';
        }

        $runtime = $this->runtime_directory_candidate();
        if ( '' === $runtime ) {
            return $this->error( 'codela_private_pdf_runtime_unavailable', 'A safe system temporary directory is unavailable.' );
        }
        if ( ! file_exists( $runtime ) && ! is_link( $runtime ) && ! $this->make_directory( $runtime ) ) {
            return $this->error( 'codela_private_pdf_runtime_create_failed', 'The private PDF runtime directory could not be created.' );
        }
        if ( is_link( $runtime ) || ! is_dir( $runtime ) ) {
            return $this->error( 'codela_private_pdf_runtime_unsafe', 'The private PDF runtime directory is unsafe.' );
        }

        $real_runtime = realpath( $runtime );
        if ( false === $real_runtime || ! $this->paths_equal( $real_runtime, $runtime ) ) {
            return $this->error( 'codela_private_pdf_runtime_unresolved', 'The private PDF runtime directory could not be resolved safely.' );
        }

        foreach ( $this->public_roots() as $public_root ) {
            if ( $this->path_is_within( $real_runtime, $public_root ) || $this->paths_equal( $real_runtime, $public_root ) ) {
                return $this->error( 'codela_private_pdf_runtime_public', 'The system temporary directory is inside a public web root.' );
            }
        }

        @chmod( $real_runtime, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $this->runtime_directory = $this->normalize_path( $real_runtime );
        return $this->runtime_directory;
    }

    private function runtime_directory_candidate( string $master_key = '' ): string {
        if ( '' === $master_key ) {
            $master_key = $this->master_key;
        }
        if ( self::KEY_BYTES !== strlen( $master_key ) ) {
            return '';
        }
        $system_temp = $this->normalize_path( (string) sys_get_temp_dir() );
        if ( '' === $system_temp || ! $this->is_absolute_path( $system_temp ) ) {
            return '';
        }
        $suffix = substr(
            hash_hmac( 'sha256', 'codela-private-pdf-runtime/v1|site:' . $this->site_id, $master_key ),
            0,
            20
        );
        return rtrim( $system_temp, '/' ) . '/codela-private-pdf-' . $suffix;
    }

    /** @return string[] */
    private function public_roots(): array {
        $roots = [];
        if ( defined( 'ABSPATH' ) ) {
            $real = realpath( (string) ABSPATH );
            if ( false !== $real ) {
                $roots[] = $this->normalize_path( $real );
            }
        }
        if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server-generated path is not slashed by wp_magic_quotes(); realpath validates and canonicalizes the existing public root without mutating separators.
            $real = realpath( $_SERVER['DOCUMENT_ROOT'] );
            if ( false !== $real ) {
                $roots[] = $this->normalize_path( $real );
            }
        }
        return array_values( array_unique( $roots ) );
    }

    private function is_registered_runtime_file( string $path ): bool {
        if ( '' === $this->runtime_directory || ! isset( $this->temporary_files[ $path ] ) ) {
            return false;
        }
        $normalized = $this->normalize_path( $path );
        return $this->path_is_within( $normalized, $this->runtime_directory )
            && 1 === preg_match( '/^[A-Za-z0-9._-]+-[a-f0-9]{16}\.pdf$/', basename( $normalized ) );
    }

    /** @return string|\WP_Error */
    private function atomic_write_no_overwrite(
        string $directory,
        string $filename,
        string $bytes,
        string $expected_hash
    ) {
        $filename = basename( $filename );
        if (
            ! preg_match( '/^(?:[a-f0-9]{32}\.cdlpdf|[A-Za-z0-9._-]+-[a-f0-9]{16}\.pdf)$/', $filename )
            || ! preg_match( '/^[a-f0-9]{64}$/', $expected_hash )
        ) {
            return $this->error( 'codela_private_pdf_target_invalid', 'The private PDF target filename is invalid.' );
        }

        if ( is_link( $directory ) || ! is_dir( $directory ) ) {
            return $this->error( 'codela_private_pdf_target_directory_invalid', 'The private PDF target directory is unsafe.' );
        }

        $real_directory = realpath( $directory );
        if ( false === $real_directory || ! $this->paths_equal( $real_directory, $directory ) ) {
            return $this->error( 'codela_private_pdf_target_directory_invalid', 'The private PDF target directory is unsafe.' );
        }

        $target = $this->normalize_path( $real_directory ) . '/' . $filename;
        if ( file_exists( $target ) || is_link( $target ) ) {
            return $this->error( 'codela_private_pdf_target_exists', 'The private PDF target already exists.' );
        }

        $temporary = '';
        $handle    = false;
        for ( $attempt = 0; $attempt < 5; $attempt++ ) {
            try {
                $random = bin2hex( random_bytes( 12 ) );
            } catch ( \Throwable $exception ) {
                break;
            }
            $candidate = $this->normalize_path( $real_directory ) . '/.codela-write-' . $random . '.tmp';
            $handle    = @fopen( $candidate, 'x+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ( false !== $handle ) {
                $temporary = $candidate;
                break;
            }
        }
        if ( false === $handle || '' === $temporary || ! @flock( $handle, LOCK_EX ) ) {
            if ( is_resource( $handle ) ) {
                @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            }
            if ( '' !== $temporary ) {
                $this->delete_file( $temporary );
            }
            return $this->error( 'codela_private_pdf_tempfile_write_failed', 'The private PDF temporary file could not be locked.' );
        }

        @ftruncate( $handle, 0 );
        @rewind( $handle );
        $written = $this->write_all( $handle, $bytes );
        $flushed = @fflush( $handle );
        if ( $flushed && function_exists( 'fsync' ) ) {
            @fsync( $handle );
        }
        @flock( $handle, LOCK_UN );
        @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        @chmod( $temporary, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions

        if (
            ! $written
            || ! $flushed
            || strlen( $bytes ) !== @filesize( $temporary )
            || ! hash_equals( $expected_hash, (string) @hash_file( 'sha256', $temporary ) )
        ) {
            $this->delete_file( $temporary );
            return $this->error( 'codela_private_pdf_tempfile_verification_failed', 'The private PDF temporary file failed verification.' );
        }

        // A same-filesystem hard-link publishes the fully written inode and
        // fails atomically if the unpredictable target name already exists.
        if ( ! function_exists( 'link' ) || ! @link( $temporary, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
            $this->delete_file( $temporary );
            return $this->error( 'codela_private_pdf_atomic_commit_failed', 'The private PDF could not be committed without overwriting.' );
        }
        $this->delete_file( $temporary );
        @chmod( $target, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions

        if (
            ! is_file( $target )
            || is_link( $target )
            || strlen( $bytes ) !== @filesize( $target )
            || ! hash_equals( $expected_hash, (string) @hash_file( 'sha256', $target ) )
        ) {
            $this->delete_file( $target );
            return $this->error( 'codela_private_pdf_commit_verification_failed', 'The committed private PDF failed verification.' );
        }

        return $target;
    }

    private function write_all( $handle, string $bytes ): bool {
        $length = strlen( $bytes );
        $offset = 0;
        while ( $offset < $length ) {
            $written = @fwrite( $handle, substr( $bytes, $offset ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ( false === $written || 0 === $written ) {
                return false;
            }
            $offset += $written;
        }
        return true;
    }

    private function artifact_key( string $artifact_id, string $algorithm, string $master_key = '' ): string {
        if ( '' === $master_key ) {
            $master_key = $this->master_key;
        }
        return hash_hkdf(
            'sha256',
            $master_key,
            self::KEY_BYTES,
            'codela-private-pdf/artifact/v1|' . $algorithm . '|' . $artifact_id,
            'codela-private-pdf-hkdf-v1'
        );
    }

    private function aad( int $order_id, string $purpose, string $artifact_id, string $algorithm ): string {
        return $this->length_prefixed( 'codela-private-pdf-aad-v1' )
            . $this->length_prefixed( (string) $this->site_id )
            . $this->length_prefixed( (string) $order_id )
            . $this->length_prefixed( $purpose )
            . $this->length_prefixed( $artifact_id )
            . $this->length_prefixed( $algorithm );
    }

    private function length_prefixed( string $value ): string {
        return pack( 'N', strlen( $value ) ) . $value;
    }

    private function preferred_algorithm(): string {
        if ( '' !== $this->forced_algorithm ) {
            return $this->algorithm_available( $this->forced_algorithm ) ? $this->forced_algorithm : '';
        }
        if ( $this->xchacha_available() ) {
            return self::ALG_XCHACHA;
        }
        if ( $this->gcm_available() ) {
            return self::ALG_GCM;
        }
        return '';
    }

    private function algorithm_available( string $algorithm ): bool {
        return self::ALG_XCHACHA === $algorithm ? $this->xchacha_available()
            : ( self::ALG_GCM === $algorithm && $this->gcm_available() );
    }

    private function xchacha_available(): bool {
        return function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' )
            && function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' );
    }

    private function gcm_available(): bool {
        if (
            ! function_exists( 'openssl_encrypt' )
            || ! function_exists( 'openssl_decrypt' )
            || ! function_exists( 'openssl_get_cipher_methods' )
        ) {
            return false;
        }
        return in_array( 'aes-256-gcm', array_map( 'strtolower', openssl_get_cipher_methods() ), true );
    }

    /**
     * Loads the active write key plus every explicitly retained read key.
     *
     * The legacy single-key constant remains the active key when no keyring is
     * configured. In that mode the existing database option is retained as a
     * read key, which makes moving an installation from the option to wp-config
     * non-destructive. A keyring constant accepts either an array or JSON using
     * `{ "active": "...", "legacy": [ "..." ] }`; a list uses its first
     * element as active and the remainder as legacy keys.
     *
     * @return array|\WP_Error
     */
    private function load_or_create_keyring() {
        $active_key = '';
        $legacy     = [];

        if ( defined( self::KEYRING_CONSTANT ) ) {
            $configured = $this->parse_configured_keyring( constant( self::KEYRING_CONSTANT ) );
            if ( $this->is_error( $configured ) ) {
                return $configured;
            }
            $active_key = $configured['active_key'];
            $legacy     = $configured['legacy_keys'];
        }

        if ( defined( self::KEY_CONSTANT ) ) {
            $constant_key = constant( self::KEY_CONSTANT );
            $decoded      = is_string( $constant_key ) ? $this->decode_key_material( $constant_key ) : '';
            if ( self::KEY_BYTES !== strlen( $decoded ) ) {
                return $this->error( 'codela_private_pdf_key_invalid', 'The configured private PDF key is invalid.' );
            }
            if ( '' === $active_key ) {
                $active_key = $decoded;
            } else {
                $legacy[] = $decoded;
            }
        }

        $stored_key = '';
        if ( function_exists( 'get_option' ) ) {
            $stored = get_option( self::KEY_OPTION, null );
            if ( is_string( $stored ) && '' !== $stored ) {
                $stored_key = $this->decode_key_material( $stored );
                if ( self::KEY_BYTES !== strlen( $stored_key ) && '' === $active_key ) {
                    return $this->error( 'codela_private_pdf_key_invalid', 'The stored private PDF key is invalid.' );
                }
            } elseif ( null !== $stored && false !== $stored && '' !== $stored && '' === $active_key ) {
                return $this->error( 'codela_private_pdf_key_invalid', 'The stored private PDF key is invalid.' );
            }
        }

        if ( self::KEY_BYTES === strlen( $stored_key ) ) {
            if ( '' === $active_key ) {
                $active_key = $stored_key;
            } else {
                $legacy[] = $stored_key;
            }
        }

        if ( '' !== $active_key ) {
            return $this->build_keyring( $active_key, $legacy );
        }

        if ( ! function_exists( 'get_option' ) || ! function_exists( 'add_option' ) ) {
            return $this->error( 'codela_private_pdf_key_storage_unavailable', 'Private PDF key storage is unavailable.' );
        }

        $has_artifacts = $this->root_has_artifact_directories();
        if ( $this->is_error( $has_artifacts ) ) {
            return $has_artifacts;
        }
        if ( $has_artifacts ) {
            return $this->error(
                'codela_private_pdf_key_missing_for_existing_artifacts',
                'A private PDF key is missing while encrypted artifacts still exist.'
            );
        }

        try {
            $key = random_bytes( self::KEY_BYTES );
        } catch ( \Throwable $exception ) {
            return $this->error( 'codela_private_pdf_key_generation_failed', 'A secure private PDF key could not be generated.' );
        }

        if ( ! add_option( self::KEY_OPTION, base64_encode( $key ), '', false ) ) {
            $stored  = get_option( self::KEY_OPTION, '' );
            $decoded = is_string( $stored ) ? $this->decode_key_material( $stored ) : '';
            if ( self::KEY_BYTES !== strlen( $decoded ) ) {
                return $this->error( 'codela_private_pdf_key_persist_failed', 'The private PDF key could not be persisted safely.' );
            }
            $key = $decoded;
        }

        return $this->build_keyring( $key, [] );
    }

    /** @return array|\WP_Error */
    private function parse_configured_keyring( $configured ) {
        if ( is_string( $configured ) ) {
            $configured = json_decode( $configured, true );
        }
        if ( ! is_array( $configured ) || [] === $configured ) {
            return $this->error( 'codela_private_pdf_keyring_invalid', 'The configured private PDF keyring is invalid.' );
        }

        $keys    = array_keys( $configured );
        $is_list = $keys === range( 0, count( $configured ) - 1 );
        if ( $is_list ) {
            $materials       = array_values( $configured );
            $active_material = array_shift( $materials );
            $legacy_materials = $materials;
        } else {
            if ( ! array_key_exists( 'active', $configured ) ) {
                return $this->error( 'codela_private_pdf_keyring_invalid', 'The configured private PDF keyring has no active key.' );
            }
            $active_material  = $configured['active'];
            $legacy_materials = $configured['legacy'] ?? [];
            if ( null === $legacy_materials ) {
                $legacy_materials = [];
            } elseif ( is_string( $legacy_materials ) ) {
                $legacy_materials = [ $legacy_materials ];
            } elseif ( is_array( $legacy_materials ) ) {
                $legacy_materials = array_values( $legacy_materials );
            } else {
                return $this->error( 'codela_private_pdf_keyring_invalid', 'The configured private PDF legacy keys are invalid.' );
            }
        }

        $active_key = is_string( $active_material ) ? $this->decode_key_material( $active_material ) : '';
        if ( self::KEY_BYTES !== strlen( $active_key ) ) {
            return $this->error( 'codela_private_pdf_keyring_invalid', 'The configured active private PDF key is invalid.' );
        }

        $legacy_keys = [];
        foreach ( $legacy_materials as $material ) {
            $decoded = is_string( $material ) ? $this->decode_key_material( $material ) : '';
            if ( self::KEY_BYTES !== strlen( $decoded ) ) {
                return $this->error( 'codela_private_pdf_keyring_invalid', 'A configured legacy private PDF key is invalid.' );
            }
            $legacy_keys[] = $decoded;
        }

        return [
            'active_key'  => $active_key,
            'legacy_keys' => $legacy_keys,
        ];
    }

    /** @return array|\WP_Error */
    private function build_keyring( string $active_key, array $legacy_keys ) {
        if ( self::KEY_BYTES !== strlen( $active_key ) ) {
            return $this->error( 'codela_private_pdf_key_invalid', 'The active private PDF key is invalid.' );
        }

        $keys = [];
        foreach ( array_merge( [ $active_key ], $legacy_keys ) as $key ) {
            if ( ! is_string( $key ) || self::KEY_BYTES !== strlen( $key ) ) {
                return $this->error( 'codela_private_pdf_keyring_invalid', 'A private PDF keyring entry is invalid.' );
            }
            $key_id = $this->key_id_for( $key );
            if ( isset( $keys[ $key_id ] ) && ! hash_equals( $keys[ $key_id ], $key ) ) {
                return $this->error( 'codela_private_pdf_key_id_collision', 'Two private PDF keys share the same identifier.' );
            }
            $keys[ $key_id ] = $key;
            if ( count( $keys ) > self::MAX_KEYRING_KEYS ) {
                return $this->error( 'codela_private_pdf_keyring_too_large', 'The private PDF keyring contains too many keys.' );
            }
        }

        return [
            'active_key'    => $active_key,
            'active_key_id' => $this->key_id_for( $active_key ),
            'keys'          => $keys,
        ];
    }

    private function key_id_for( string $key ): string {
        return 'k-' . substr(
            hash( 'sha256', 'codela-private-pdf-key-id/v1|' . $key ),
            0,
            16
        );
    }

    /** @return bool|\WP_Error */
    private function root_has_artifact_directories() {
        if ( '' === $this->root || ! $this->is_absolute_path( $this->root ) || $this->is_broad_root( $this->root ) ) {
            return $this->error( 'codela_private_pdf_root_invalid', 'The private PDF root could not be inspected safely.' );
        }
        if ( ! file_exists( $this->root ) && ! is_link( $this->root ) ) {
            return false;
        }
        if ( is_link( $this->root ) || ! is_dir( $this->root ) ) {
            return $this->error( 'codela_private_pdf_root_unsafe', 'The private PDF root could not be inspected safely.' );
        }

        $real_root = realpath( $this->root );
        if ( false === $real_root || ! $this->paths_equal( $real_root, $this->root ) ) {
            return $this->error( 'codela_private_pdf_root_unresolved', 'The private PDF root could not be inspected safely.' );
        }

        $entries = @scandir( $real_root );
        if ( ! is_array( $entries ) ) {
            return $this->error( 'codela_private_pdf_root_scan_failed', 'The private PDF root could not be inspected safely.' );
        }
        foreach ( $entries as $entry ) {
            // Treat any exact hash-shaped entry as evidence. Permission damage
            // or a case-only rename must never trigger replacement-key creation.
            if ( 1 === preg_match( '/^[a-f0-9]{40}$/i', $entry ) ) {
                return true;
            }
        }

        return false;
    }

    private function decode_key_material( string $material ): string {
        if ( self::KEY_BYTES === strlen( $material ) ) {
            return $material;
        }
        if ( 64 === strlen( $material ) && ctype_xdigit( $material ) ) {
            $decoded = hex2bin( $material );
            return false === $decoded ? '' : $decoded;
        }
        $decoded = base64_decode( $material, true );
        return is_string( $decoded ) && self::KEY_BYTES === strlen( $decoded ) ? $decoded : '';
    }

    private function resolve_root( string $override ): string {
        if ( '' !== trim( $override ) ) {
            return rtrim( $this->normalize_path( $override ), '/' );
        }

        if ( ! function_exists( 'wp_upload_dir' ) ) {
            $this->configuration_error = $this->error(
                'codela_private_pdf_uploads_unavailable',
                'WordPress uploads storage is unavailable.'
            );
            return '';
        }
        $uploads = wp_upload_dir();
        if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            $this->configuration_error = $this->error(
                'codela_private_pdf_uploads_error',
                'WordPress uploads storage is unavailable.'
            );
            return '';
        }
        return rtrim( $this->normalize_path( (string) $uploads['basedir'] ), '/' )
            . '/codela-private/invoice-pdfs';
    }

    private function make_directory( string $directory ): bool {
        $created = function_exists( 'wp_mkdir_p' )
            ? wp_mkdir_p( $directory )
            : @mkdir( $directory, 0700, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        if ( $created || is_dir( $directory ) ) {
            @chmod( $directory, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            return true;
        }
        return false;
    }

    private function remove_empty_context_directories( string $purpose_dir, string $order_dir ): void {
        if ( is_dir( $purpose_dir ) && ! is_link( $purpose_dir ) ) {
            $entries = @scandir( $purpose_dir );
            if ( is_array( $entries ) && 2 === count( $entries ) ) {
                @rmdir( $purpose_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            }
        }
        if ( is_dir( $order_dir ) && ! is_link( $order_dir ) ) {
            $entries = @scandir( $order_dir );
            if ( is_array( $entries ) && 2 === count( $entries ) ) {
                @rmdir( $order_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            }
        }
    }

    private function sanitize_original_name( string $name ): string {
        $name = basename( str_replace( '\\', '/', trim( str_replace( [ "\r", "\n", "\0" ], '', $name ) ) ) );
        if ( function_exists( 'sanitize_file_name' ) ) {
            $name = sanitize_file_name( $name );
        } else {
            $name = (string) preg_replace( '/[^A-Za-z0-9._-]+/', '-', $name );
        }
        return substr( $name, 0, 180 );
    }

    private function normalize_slug( string $value, string $fallback = '' ): string {
        $value = strtolower( trim( $value ) );
        $value = (string) preg_replace( '/[^a-z0-9_-]+/', '-', $value );
        $value = trim( $value, '-_' );
        if ( '' === $value ) {
            $value = $fallback;
        }
        return substr( $value, 0, 80 );
    }

    private function normalize_path( string $path ): string {
        return function_exists( 'wp_normalize_path' )
            ? wp_normalize_path( $path )
            : str_replace( '\\', '/', $path );
    }

    private function is_absolute_path( string $path ): bool {
        $path = $this->normalize_path( $path );
        return 1 === preg_match( '#^(?:[A-Za-z]:/|//|/)#', $path );
    }

    private function is_broad_root( string $path ): bool {
        $path = rtrim( $this->normalize_path( $path ), '/' );
        return '' === $path || 1 === preg_match( '#^[A-Za-z]:$#', $path );
    }

    private function path_is_within( string $path, string $root ): bool {
        $path = $this->normalize_path( $path );
        $root = rtrim( $this->normalize_path( $root ), '/' ) . '/';
        if ( '\\' === DIRECTORY_SEPARATOR ) {
            $path = strtolower( $path );
            $root = strtolower( $root );
        }
        return 0 === strpos( $path, $root );
    }

    private function paths_equal( string $first, string $second ): bool {
        $first  = rtrim( $this->normalize_path( $first ), '/' );
        $second = rtrim( $this->normalize_path( $second ), '/' );
        return '\\' === DIRECTORY_SEPARATOR
            ? 0 === strcasecmp( $first, $second )
            : hash_equals( $first, $second );
    }

    private function delete_file( string $path ): void {
        if ( function_exists( 'wp_delete_file' ) ) {
            wp_delete_file( $path );
            return;
        }
        @unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }

    /** @return \WP_Error */
    private function error( string $code, string $message, array $data = [] ) {
        return new \WP_Error( $code, $message, $data );
    }

    private function is_error( $value ): bool {
        return function_exists( 'is_wp_error' )
            ? is_wp_error( $value )
            : $value instanceof \WP_Error;
    }
}
