<?php
namespace Codela\Modules\Kvkk;

use Codela\CommerceToolkit\Vendor\Dompdf\Dompdf;
use Codela\CommerceToolkit\Vendor\Dompdf\Options;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( __NAMESPACE__ . '\\ContractPdfService', false ) ) {
    return;
}

/**
 * Generates and stores presentation-only PDFs from immutable contract snapshots.
 *
 * The resolver, when supplied, receives:
 *     ( $order, string $document, array $context, ContractPdfService $service )
 *
 * For a single document it must return a record accepted by ensure(). For
 * e-mail attachments it is called with document "__email__" and must return:
 *
 *     [
 *         'enabled'   => true,
 *         'email_ids' => [ 'customer_processing_order' ],
 *         'records'   => [ ... document records ... ],
 *     ]
 *
 * Nothing is attached unless "enabled" is explicitly truthy. This keeps the
 * e-mail behaviour opt-in and leaves status selection in the module settings.
 */
final class ContractPdfService {

    public const MAX_SNAPSHOT_BYTES = 524288; // 512 KiB.
    public const MAX_PDF_BYTES      = 33554432; // 32 MiB.

    private const MANIFEST_VERSION = 1;
    private const PDF_LAYOUT_VERSION = 6;
    private const RENDERER_VERSION = '3.1.6';
    private const STORAGE_RELATIVE = 'codela-private/contract-pdfs';
    private const SECRET_OPTION    = 'codela_kvkk_pdf_storage_secret';

    /** @var callable|null */
    private $resolver;

    /** @var bool */
    private $email_filter_registered = false;

    /** @var string */
    private $storage_secret_cache = '';

    /**
     * @param callable|null $resolver Immutable document/e-mail selection resolver.
     */
    public function __construct( $resolver = null ) {
        if ( null !== $resolver && ! is_callable( $resolver ) ) {
            throw new \InvalidArgumentException( 'The contract PDF resolver must be callable.' );
        }

        $this->resolver = $resolver;
    }

    /**
     * Registers the WooCommerce e-mail attachment filter once.
     */
    public function register_email_attachments(): void {
        if ( $this->email_filter_registered || ! function_exists( 'add_filter' ) ) {
            return;
        }

        add_filter( 'woocommerce_email_attachments', [ $this, 'filter_email_attachments' ], 20, 4 );
        $this->email_filter_registered = true;
    }

    /**
     * Removes the WooCommerce e-mail attachment filter.
     */
    public function unregister_email_attachments(): void {
        if ( ! $this->email_filter_registered || ! function_exists( 'remove_filter' ) ) {
            return;
        }

        remove_filter( 'woocommerce_email_attachments', [ $this, 'filter_email_attachments' ], 20 );
        $this->email_filter_registered = false;
    }

    /**
     * Resolves a document record and ensures its PDF exists.
     *
     * @return array|\WP_Error
     */
    public function ensure_resolved( $order, string $document, array $context = [] ) {
        if ( ! is_callable( $this->resolver ) ) {
            return $this->error(
                'codela_kvkk_pdf_resolver_missing',
                'Contract PDF resolver is not configured.'
            );
        }

        try {
            $record = call_user_func( $this->resolver, $order, $document, $context, $this );
        } catch ( \Throwable $exception ) {
            $this->report_error( 'resolver_failed', $order, $document, $exception );
            return $this->error(
                'codela_kvkk_pdf_resolver_failed',
                'The archived contract could not be resolved.'
            );
        }

        if ( $this->is_error( $record ) ) {
            return $record;
        }

        if ( ! is_array( $record ) ) {
            return $this->error(
                'codela_kvkk_pdf_record_invalid',
                'The archived contract record is invalid.'
            );
        }

        return $this->ensure( $order, $record );
    }

    /**
     * Ensures a verified PDF exists for the immutable snapshot in $record.
     *
     * Supported record keys:
     *
     * - document/type/key: stable document identifier.
     * - title: presentation title.
     * - snapshot: archived HTML bytes.
     * - snapshot_meta: order meta containing the archived HTML (preferred).
     * - snapshot_sha256 or snapshot_hash: expected archived HTML hash.
     * - snapshot_hash_meta: order meta containing the expected hash.
     * - pdf_meta: manifest meta key, or an array of manifest/path/hash/size
     *   meta keys. When omitted, a document-specific manifest key is used.
     *
     * Adapter-shaped nested "document" arrays are also accepted.
     *
     * @return array|\WP_Error {
     *     @type array  $manifest Relative, portable artifact manifest.
     *     @type string $path     Runtime-only absolute path.
     *     @type bool   $created  Whether this call created a new artifact.
     *     @type bool   $repaired Whether an invalid old derived artifact existed.
     * }
     */
    public function ensure( $order, array $record ) {
        $order = $this->normalize_order( $order );
        if ( ! $order ) {
            return $this->error(
                'codela_kvkk_pdf_order_invalid',
                'A valid order is required to create a contract PDF.'
            );
        }

        $normalized = $this->normalize_record( $order, $record );
        if ( $this->is_error( $normalized ) ) {
            return $normalized;
        }

        $storage = $this->storage_context( $order );
        if ( $this->is_error( $storage ) ) {
            return $storage;
        }

        $meta_definition = $this->normalize_pdf_meta_definition(
            $normalized['pdf_meta'],
            $normalized['document']
        );

        $existing = $this->read_manifest( $order, $record, $meta_definition );
        if ( is_array( $existing ) && ! empty( $existing ) ) {
            if ( ! $this->is_managed_manifest( $existing ) ) {
                return $this->error(
                    'codela_kvkk_pdf_foreign_manifest',
                    'An existing legacy PDF record is not managed by this renderer and was not replaced.'
                );
            }

            $existing_snapshot_hash = strtolower( (string) ( $existing['snapshot_sha256'] ?? '' ) );
            if (
                '' !== $existing_snapshot_hash
                && ! hash_equals( $normalized['snapshot_sha256'], $existing_snapshot_hash )
            ) {
                return $this->error(
                    'codela_kvkk_pdf_snapshot_changed',
                    'The archived contract hash differs from the PDF manifest. The artifact was not replaced.'
                );
            }

            $validated = $this->validate_manifest(
                $existing,
                $storage,
                $normalized['document'],
                $normalized['snapshot_sha256']
            );
            if (
                ! $this->is_error( $validated )
                && $this->manifest_uses_current_layout( $existing )
            ) {
                return [
                    'manifest' => $existing,
                    'path'     => $validated,
                    'created'  => false,
                    'repaired' => false,
                ];
            }
        }

        $lock = $this->acquire_lock(
            $storage['order_dir'],
            $normalized['document'],
            $normalized['snapshot_sha256']
        );
        if ( $this->is_error( $lock ) ) {
            return $lock;
        }

        try {
            // A concurrent request may have completed while this request waited.
            $current = $this->read_manifest( $order, $record, $meta_definition );
            if ( is_array( $current ) && ! empty( $current ) ) {
                if ( ! $this->is_managed_manifest( $current ) ) {
                    return $this->error(
                        'codela_kvkk_pdf_foreign_manifest',
                        'An existing legacy PDF record is not managed by this renderer and was not replaced.'
                    );
                }

                $current_snapshot_hash = strtolower( (string) ( $current['snapshot_sha256'] ?? '' ) );
                if (
                    '' !== $current_snapshot_hash
                    && ! hash_equals( $normalized['snapshot_sha256'], $current_snapshot_hash )
                ) {
                    return $this->error(
                        'codela_kvkk_pdf_snapshot_changed',
                        'The archived contract hash differs from the PDF manifest. The artifact was not replaced.'
                    );
                }

                $current_path = $this->validate_manifest(
                    $current,
                    $storage,
                    $normalized['document'],
                    $normalized['snapshot_sha256']
                );
                if (
                    ! $this->is_error( $current_path )
                    && $this->manifest_uses_current_layout( $current )
                ) {
                    return [
                        'manifest' => $current,
                        'path'     => $current_path,
                        'created'  => false,
                        'repaired' => false,
                    ];
                }
            }

            $pdf = $this->render_pdf_bytes( $normalized, $storage );
            if ( $this->is_error( $pdf ) ) {
                return $pdf;
            }

            $pdf_hash = hash( 'sha256', $pdf );
            $filename = sprintf(
                '%s-%s-%s.pdf',
                $normalized['document'],
                substr( $normalized['snapshot_sha256'], 0, 16 ),
                substr( $pdf_hash, 0, 16 )
            );

            $stored_bytes = $this->encode_at_rest( $pdf );
            if ( $this->is_error( $stored_bytes ) ) {
                return $stored_bytes;
            }
            $cipher_hash = hash( 'sha256', $stored_bytes );

            $stored = $this->atomic_store(
                $storage['order_dir'],
                $filename,
                $stored_bytes,
                $cipher_hash
            );
            if ( $this->is_error( $stored ) ) {
                return $stored;
            }

            $manifest = [
                'version'         => self::MANIFEST_VERSION,
                'document'        => $normalized['document'],
                'relative_path'   => $storage['relative_order_dir'] . '/' . basename( $stored ),
                'sha256'          => $pdf_hash,
                'pdf_sha256'      => $pdf_hash,
                'bytes'           => strlen( $pdf ),
                'pdf_size'        => strlen( $pdf ),
                'at_rest'         => self::AT_REST_TAG,
                'cipher_sha256'   => $cipher_hash,
                'cipher_bytes'    => strlen( $stored_bytes ),
                'snapshot_sha256' => $normalized['snapshot_sha256'],
                'snapshot_state'  => 'verified',
                'generated_at'    => gmdate( 'c' ),
                'renderer'        => 'dompdf-prefixed',
                'renderer_version'=> $this->renderer_version(),
                'layout_version'  => self::PDF_LAYOUT_VERSION,
            ];

            $verified_path = $this->validate_manifest(
                $manifest,
                $storage,
                $normalized['document'],
                $normalized['snapshot_sha256']
            );
            if ( $this->is_error( $verified_path ) ) {
                return $this->error(
                    'codela_kvkk_pdf_write_verification_failed',
                    'The generated contract PDF failed its storage verification.'
                );
            }

            $persisted = $this->persist_manifest( $order, $meta_definition, $manifest );
            if ( $this->is_error( $persisted ) ) {
                return $persisted;
            }

            return [
                'manifest' => $manifest,
                'path'     => $verified_path,
                'created'  => true,
                'repaired' => is_array( $existing ) && ! empty( $existing ),
            ];
        } finally {
            $this->release_lock( $lock );
        }
    }

    /**
     * Returns an absolute path only after regenerating or fully validating it.
     *
     * @return string|\WP_Error
     */
    public function stream_path( $order, array $record ) {
        $order = $this->normalize_order( $order );
        if ( ! $order ) {
            return $this->error(
                'codela_kvkk_pdf_order_invalid',
                'A valid order is required to access a contract PDF.'
            );
        }

        $document = $this->record_document_id( $record );
        if ( '' !== $document ) {
            $meta_definition = $this->normalize_pdf_meta_definition(
                $this->record_pdf_meta_definition( $record ),
                $document
            );
            $manifest = $this->read_manifest( $order, $record, $meta_definition );

            if ( $this->is_managed_manifest( $manifest ) ) {
                $snapshot = $this->optional_snapshot_identity( $order, $record );
                if ( $this->is_error( $snapshot ) ) {
                    return $snapshot;
                }

                $legacy_pdf_only = 'legacy_pdf_only' === (string) ( $manifest['snapshot_state'] ?? '' );
                if ( ! $snapshot['present'] && ! $legacy_pdf_only ) {
                    return $this->error(
                        'codela_kvkk_pdf_snapshot_missing_for_manifest',
                        'The canonical archived snapshot required by this PDF is missing.'
                    );
                }

                $storage = $this->storage_context( $order, false );
                if ( $this->is_error( $storage ) ) {
                    return $storage;
                }

                $path = $this->validate_manifest(
                    $manifest,
                    $storage,
                    $document,
                    $snapshot['present'] ? $snapshot['sha256'] : ''
                );
                if (
                    ! $this->is_error( $path )
                    && $this->manifest_uses_current_layout( $manifest )
                ) {
                    return $path;
                }

                // A PDF-only legacy source cannot be reconstructed. Return the
                // integrity failure instead of inventing a current document.
                if ( $legacy_pdf_only ) {
                    return $path;
                }
            }
        }

        $result = $this->ensure( $order, $record );
        if ( $this->is_error( $result ) ) {
            return $result;
        }

        return (string) $result['path'];
    }

    /**
     * Returns the decrypted PDF bytes for a gated download.
     *
     * The download handler must stream THIS rather than readfile()'ing the raw
     * on-disk artifact: encrypted-at-rest artifacts hold authenticated
     * ciphertext on disk, so serving the file verbatim (or an nginx static hit
     * that bypasses PHP) yields an unreadable blob. Legacy plaintext artifacts
     * are returned as-is. stream_path() has already integrity-verified the
     * on-disk bytes against the manifest before we read them here.
     *
     * @return string|\WP_Error Ready-to-stream PDF bytes.
     */
    public function read_document_bytes( $order, array $record ) {
        $path = $this->stream_path( $order, $record );
        if ( $this->is_error( $path ) ) {
            return $path;
        }
        if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
            return $this->error( 'codela_kvkk_pdf_unreadable', 'The archived PDF could not be opened.' );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a manifest-verified local artifact after authorization.
        $raw = @file_get_contents( $path );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return $this->error( 'codela_kvkk_pdf_unreadable', 'The archived PDF could not be read.' );
        }

        if ( ! $this->is_at_rest_payload( $raw ) ) {
            // Legacy plaintext artifact (pre-migration); already signature- and
            // hash-verified by stream_path().
            return $raw;
        }

        $plaintext = $this->decode_at_rest( $raw );
        if ( $this->is_error( $plaintext ) ) {
            return $plaintext;
        }
        if ( '%PDF-' !== substr( (string) $plaintext, 0, 5 ) ) {
            return $this->error( 'codela_kvkk_pdf_decrypt_signature_invalid', 'The decrypted artifact is not a valid PDF.' );
        }

        return $plaintext;
    }

    /**
     * Returns a filesystem path a WooCommerce e-mail can attach.
     *
     * WooCommerce attaches by path, so an encrypted-at-rest artifact cannot be
     * attached verbatim (the customer would receive undecryptable bytes). We
     * decrypt into a copy in the SYSTEM temp dir — deliberately outside the
     * web-served uploads tree so nginx never serves it — and delete it on
     * shutdown, after the mail has been assembled. Legacy plaintext artifacts
     * are attached in place (no copy, no new exposure).
     *
     * @return string|\WP_Error Absolute path to attach.
     */
    private function materialize_email_attachment( $order, array $record ) {
        $path = $this->stream_path( $order, $record );
        if ( $this->is_error( $path ) ) {
            return $path;
        }
        if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
            return $this->error( 'codela_kvkk_pdf_unreadable', 'The archived PDF could not be opened.' );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a manifest-verified local artifact to build a mail attachment.
        $raw = @file_get_contents( $path );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return $this->error( 'codela_kvkk_pdf_unreadable', 'The archived PDF could not be read.' );
        }

        if ( ! $this->is_at_rest_payload( $raw ) ) {
            // Legacy plaintext artifact: already a readable PDF, attach in place.
            return $path;
        }

        $plaintext = $this->decode_at_rest( $raw );
        if ( $this->is_error( $plaintext ) ) {
            return $plaintext;
        }
        if ( '%PDF-' !== substr( (string) $plaintext, 0, 5 ) ) {
            return $this->error( 'codela_kvkk_pdf_decrypt_signature_invalid', 'The decrypted artifact is not a valid PDF.' );
        }

        $dir = rtrim( function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir(), '/\\' );
        try {
            $rand = bin2hex( random_bytes( 8 ) );
        } catch ( \Throwable $e ) {
            $rand = substr( hash( 'sha256', microtime( true ) . '|' . wp_rand() ), 0, 16 );
        }
        $safe_name = preg_replace( '/[^a-z0-9._-]/', '', strtolower( basename( $path ) ) );
        if ( '' === $safe_name || '.pdf' !== substr( $safe_name, -4 ) ) {
            $safe_name = 'contract.pdf';
        }
        $target = $dir . '/codela-kvkk-' . $rand . '-' . $safe_name;

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes a short-lived decrypted copy to the system temp dir for mail assembly.
        $written = @file_put_contents( $target, $plaintext, LOCK_EX );
        if ( false === $written || strlen( $plaintext ) !== $written ) {
            if ( is_file( $target ) ) {
                wp_delete_file( $target );
            }
            return $this->error( 'codela_kvkk_pdf_email_tmp_failed', 'The decrypted attachment could not be prepared.' );
        }
        @chmod( $target, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restricts the short-lived decrypted attachment copy.

        $this->register_email_temp_file( $target );

        return $target;
    }

    private function register_email_temp_file( string $path ): void {
        if ( empty( $this->email_temp_files ) && function_exists( 'add_action' ) ) {
            add_action( 'shutdown', [ $this, 'cleanup_email_temp_files' ], 999 );
        }
        $this->email_temp_files[] = $path;
    }

    /**
     * Removes decrypted mail-attachment copies once the request ends. WooCommerce
     * has already read the file into the outgoing message by shutdown.
     */
    public function cleanup_email_temp_files(): void {
        foreach ( $this->email_temp_files as $path ) {
            if ( is_string( $path ) && '' !== $path && is_file( $path ) ) {
                wp_delete_file( $path );
            }
        }
        $this->email_temp_files = [];
    }

    /**
     * Converts an order's plaintext contract PDFs to encrypted-at-rest.
     *
     * Crash-safe ordering: the encrypted copy is written to a NEW file and the
     * manifest is repointed + flagged BEFORE the plaintext original is removed.
     * A failure at any step leaves the original artifact + manifest intact, so
     * reads keep working and the migration can be retried. Idempotent: already
     * encrypted artifacts are counted and skipped.
     *
     * @return array{migrated:int,already:int,skipped:int,errors:string[]}
     */
    public function migrate_order_artifacts( $order ): array {
        $result = [ 'migrated' => 0, 'already' => 0, 'skipped' => 0, 'errors' => [] ];

        $order = $this->normalize_order( $order );
        if ( ! $order || ! method_exists( $order, 'get_meta_data' ) ) {
            $result['errors'][] = 'invalid_order';
            return $result;
        }

        foreach ( $this->discover_contract_manifests( $order ) as $meta_key => $manifest ) {
            if ( ! $this->is_managed_manifest( $manifest ) ) {
                $result['skipped']++;
                continue;
            }
            if ( ! empty( $manifest['at_rest'] ) ) {
                $result['already']++;
                continue;
            }

            $one = $this->migrate_single_manifest( $order, (string) $meta_key, $manifest );
            if ( $this->is_error( $one ) ) {
                $result['errors'][] = $one->get_error_code();
                continue;
            }
            $result['migrated']++;
        }

        return $result;
    }

    /**
     * @return array<string,array> meta_key => decoded manifest.
     */
    private function discover_contract_manifests( $order ): array {
        $found = [];
        foreach ( (array) $order->get_meta_data() as $meta ) {
            $key = is_object( $meta ) && isset( $meta->key ) ? (string) $meta->key : '';
            if ( '' === $key ) {
                continue;
            }
            $value = is_object( $meta ) ? $meta->value : null;
            if ( is_string( $value ) ) {
                $decoded = json_decode( $value, true );
                $value   = is_array( $decoded ) ? $decoded : null;
            }
            if ( ! is_array( $value ) || empty( $value ) ) {
                continue;
            }
            // Content-based match: only manifests whose artifact lives in the
            // contract-PDF store. This is robust to the document-abbreviation
            // meta-key naming (…_ms_pdf_record, …_ob_pdf_record) and naturally
            // excludes invoice records (a different store / already .cdlpdf).
            $rel = str_replace( '\\', '/', (string) ( $value['relative_path'] ?? '' ) );
            if ( false === strpos( $rel, self::STORAGE_RELATIVE . '/' ) ) {
                continue;
            }
            $found[ $key ] = $value;
        }
        return $found;
    }

    /**
     * @return true|\WP_Error
     */
    private function migrate_single_manifest( $order, string $meta_key, array $manifest ) {
        $document = $this->slug( (string) ( $manifest['document'] ?? '' ) );
        if ( '' === $document ) {
            return $this->error( 'codela_kvkk_pdf_migrate_document_invalid', 'The manifest document identifier is invalid.' );
        }

        $storage = $this->storage_context( $order, false );
        if ( $this->is_error( $storage ) ) {
            return $storage;
        }

        // Resolve + confine the current on-disk artifact from the manifest path.
        $relative = str_replace( '\\', '/', trim( (string) ( $manifest['relative_path'] ?? '' ) ) );
        $prefix   = rtrim( $storage['relative_order_dir'], '/' ) . '/';
        if (
            '' === $relative
            || 0 !== strpos( $relative, $prefix )
            || false !== strpos( $relative, '..' )
            || false !== strpos( $relative, "\0" )
            || ! preg_match( '#^[a-z0-9._/-]+\.pdf$#', $relative )
        ) {
            return $this->error( 'codela_kvkk_pdf_migrate_path_invalid', 'The manifest relative path is invalid.' );
        }

        $real = realpath( $storage['basedir'] . '/' . $relative );
        $real_order_dir = realpath( $storage['order_dir'] );
        if ( false === $real || false === $real_order_dir || ! is_file( $real ) ) {
            return $this->error( 'codela_kvkk_pdf_migrate_file_missing', 'The archived PDF file is missing.' );
        }
        $real           = $this->normalize_path( $real );
        $real_order_dir = rtrim( $this->normalize_path( $real_order_dir ), '/' ) . '/';
        if ( 0 !== strpos( $real, $real_order_dir ) ) {
            return $this->error( 'codela_kvkk_pdf_migrate_outside_storage', 'The archived PDF is outside protected storage.' );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a confined local artifact for at-rest migration.
        $raw = @file_get_contents( $real );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return $this->error( 'codela_kvkk_pdf_migrate_unreadable', 'The archived PDF could not be read.' );
        }

        $plain_hash = strtolower( (string) ( $manifest['sha256'] ?? $manifest['pdf_sha256'] ?? '' ) );

        // Already-encrypted on disk (a partially-applied migration): repair the
        // manifest flags in place, no rewrite.
        if ( $this->is_at_rest_payload( $raw ) ) {
            $back = $this->decode_at_rest( $raw );
            if ( $this->is_error( $back ) || '%PDF-' !== substr( (string) $back, 0, 5 ) ) {
                return $this->error( 'codela_kvkk_pdf_migrate_cipher_unverified', 'The on-disk ciphertext could not be verified.' );
            }
            if ( '' !== $plain_hash && ! hash_equals( $plain_hash, hash( 'sha256', (string) $back ) ) ) {
                return $this->error( 'codela_kvkk_pdf_migrate_hash_mismatch', 'The decrypted content does not match the manifest.' );
            }
            $manifest['at_rest']       = self::AT_REST_TAG;
            $manifest['cipher_sha256'] = hash( 'sha256', $raw );
            $manifest['cipher_bytes']  = strlen( $raw );
            return $this->persist_manifest( $order, [ 'manifest' => $meta_key ], $manifest );
        }

        // Plaintext original: verify it matches the manifest before touching it.
        if ( '%PDF-' !== substr( $raw, 0, 5 ) ) {
            return $this->error( 'codela_kvkk_pdf_migrate_not_pdf', 'The archived artifact is not a PDF.' );
        }
        $actual_hash = hash( 'sha256', $raw );
        if ( '' !== $plain_hash && ! hash_equals( $plain_hash, $actual_hash ) ) {
            return $this->error( 'codela_kvkk_pdf_migrate_hash_mismatch', 'The archived PDF does not match its manifest hash.' );
        }

        // Encrypt + prove it round-trips before it becomes the source of truth.
        $cipher = $this->encode_at_rest( $raw );
        if ( $this->is_error( $cipher ) ) {
            return $cipher;
        }
        $back = $this->decode_at_rest( $cipher );
        if ( $this->is_error( $back ) || ! hash_equals( $actual_hash, hash( 'sha256', (string) $back ) ) ) {
            return $this->error( 'codela_kvkk_pdf_migrate_roundtrip_failed', 'The encrypted copy failed its round-trip verification.' );
        }
        $cipher_hash = hash( 'sha256', $cipher );

        // Write the ciphertext as a NEW no-overwrite artifact (keeps the plaintext
        // original readable until the manifest has committed to the new file).
        $new = $this->atomic_store( $storage['order_dir'], basename( $real ), $cipher, $cipher_hash );
        if ( $this->is_error( $new ) ) {
            return $new;
        }
        $new = $this->normalize_path( $new );

        $manifest['relative_path'] = $storage['relative_order_dir'] . '/' . basename( $new );
        $manifest['at_rest']       = self::AT_REST_TAG;
        $manifest['cipher_sha256'] = $cipher_hash;
        $manifest['cipher_bytes']  = strlen( $cipher );

        $persisted = $this->persist_manifest( $order, [ 'manifest' => $meta_key ], $manifest );
        if ( $this->is_error( $persisted ) ) {
            // Roll back the new file; the original + old manifest still serve reads.
            if ( is_file( $new ) ) {
                wp_delete_file( $new );
            }
            return $persisted;
        }

        // Committed to the encrypted copy: remove the now-orphaned plaintext.
        if ( $new !== $real && is_file( $real ) ) {
            wp_delete_file( $real );
        }

        return true;
    }

    /**
     * Encrypts a single plaintext contract PDF in place.
     *
     * For UNREFERENCED superseded revisions (created by the no-overwrite repair
     * path) that no manifest points at: they still hold identity data and would
     * remain directly downloadable, so we convert them to inert ciphertext. The
     * path is confined to the contract-PDF store. Already-encrypted files are a
     * no-op; anything that is not a %PDF is refused (never touch non-artifacts).
     *
     * @return true|\WP_Error
     */
    public function encrypt_plaintext_file_in_place( string $abs_path ) {
        if ( '' === $abs_path || false !== strpos( $abs_path, "\0" ) || is_link( $abs_path ) ) {
            return $this->error( 'codela_kvkk_pdf_orphan_path_invalid', 'The artifact path is invalid.' );
        }

        $uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : null;
        if ( ! is_array( $uploads ) || empty( $uploads['basedir'] ) ) {
            return $this->error( 'codela_kvkk_pdf_uploads_unavailable', 'WordPress uploads storage is unavailable.' );
        }
        $store_root = rtrim( $this->normalize_path( (string) $uploads['basedir'] ), '/' ) . '/' . self::STORAGE_RELATIVE . '/';

        $real = realpath( $abs_path );
        if ( false === $real || ! is_file( $real ) ) {
            return $this->error( 'codela_kvkk_pdf_orphan_missing', 'The artifact file is missing.' );
        }
        $real = $this->normalize_path( $real );
        if ( 0 !== strpos( $real, $store_root ) || '.pdf' !== substr( strtolower( $real ), -4 ) ) {
            return $this->error( 'codela_kvkk_pdf_orphan_outside_store', 'The artifact is outside the contract-PDF store.' );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a confined store artifact for in-place encryption.
        $raw = @file_get_contents( $real );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return $this->error( 'codela_kvkk_pdf_orphan_unreadable', 'The artifact could not be read.' );
        }
        if ( $this->is_at_rest_payload( $raw ) ) {
            return true; // Already encrypted.
        }
        if ( '%PDF-' !== substr( $raw, 0, 5 ) ) {
            return $this->error( 'codela_kvkk_pdf_orphan_not_pdf', 'The artifact is not a PDF.' );
        }

        $plain_hash = hash( 'sha256', $raw );
        $cipher     = $this->encode_at_rest( $raw );
        if ( $this->is_error( $cipher ) ) {
            return $cipher;
        }
        $back = $this->decode_at_rest( $cipher );
        if ( $this->is_error( $back ) || ! hash_equals( $plain_hash, hash( 'sha256', (string) $back ) ) ) {
            return $this->error( 'codela_kvkk_pdf_orphan_roundtrip_failed', 'The encrypted copy failed its round-trip verification.' );
        }
        $cipher_hash = hash( 'sha256', $cipher );

        $dir = dirname( $real );
        $tmp = @tempnam( $dir, '.codela-pdf-orphan-' );
        if ( false === $tmp ) {
            return $this->error( 'codela_kvkk_pdf_orphan_tmp_failed', 'A temporary file could not be created.' );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes ciphertext to the module-owned store before an atomic in-place replace.
        $written = @file_put_contents( $tmp, $cipher, LOCK_EX );
        if ( false === $written || strlen( $cipher ) !== $written ) {
            if ( is_file( $tmp ) ) {
                wp_delete_file( $tmp );
            }
            return $this->error( 'codela_kvkk_pdf_orphan_write_failed', 'The ciphertext could not be written.' );
        }
        @chmod( $tmp, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restricts the artifact before commit.
        if ( ! @rename( $tmp, $real ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Same-directory atomic in-place replace.
            if ( is_file( $tmp ) ) {
                wp_delete_file( $tmp );
            }
            return $this->error( 'codela_kvkk_pdf_orphan_commit_failed', 'The ciphertext could not be committed.' );
        }
        @chmod( $real, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restricts the committed artifact.

        if ( ! hash_equals( $cipher_hash, (string) @hash_file( 'sha256', $real ) ) ) {
            return $this->error( 'codela_kvkk_pdf_orphan_verify_failed', 'The committed ciphertext failed verification.' );
        }

        return true;
    }

    /**
     * Encrypts every unreferenced plaintext revision left in the store.
     *
     * Files referenced by a manifest that is NOT yet at_rest (an un-migrated or
     * failed order) are protected so their manifest never desyncs; everything
     * else that is still plaintext is an orphan and gets encrypted in place.
     *
     * @param int[]|null $order_ids Optional pre-fetched order ids.
     * @return array{encrypted:int,errors:string[]}
     */
    public function sweep_unreferenced_plaintext( $order_ids = null ): array {
        $result  = [ 'encrypted' => 0, 'errors' => [] ];
        $uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : null;
        if ( ! is_array( $uploads ) || empty( $uploads['basedir'] ) ) {
            $result['errors'][] = 'uploads_unavailable';
            return $result;
        }
        $basedir = rtrim( str_replace( '\\', '/', (string) $uploads['basedir'] ), '/' );
        $root    = $basedir . '/' . self::STORAGE_RELATIVE;
        if ( ! is_dir( $root ) ) {
            return $result;
        }

        if ( null === $order_ids ) {
            $order_ids = function_exists( 'wc_get_orders' )
                ? wc_get_orders( [ 'limit' => -1, 'return' => 'ids', 'status' => 'any' ] )
                : [];
        }
        $protected = [];
        foreach ( (array) $order_ids as $oid ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
            if ( ! $order ) {
                continue;
            }
            foreach ( $this->discover_contract_manifests( $order ) as $m ) {
                if ( ! empty( $m['at_rest'] ) ) {
                    continue;
                }
                $abs = realpath( $basedir . '/' . str_replace( '\\', '/', (string) ( $m['relative_path'] ?? '' ) ) );
                if ( false !== $abs ) {
                    $protected[ str_replace( '\\', '/', $abs ) ] = true;
                }
            }
        }

        $rii = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
        foreach ( $rii as $f ) {
            if ( ! $f->isFile() || 'pdf' !== strtolower( $f->getExtension() ) ) {
                continue;
            }
            $head = (string) @file_get_contents( $f->getPathname(), false, null, 0, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads only the 5-byte signature to classify a store artifact.
            if ( '%PDF-' !== $head ) {
                continue;
            }
            $abs = str_replace( '\\', '/', (string) realpath( $f->getPathname() ) );
            if ( isset( $protected[ $abs ] ) ) {
                continue;
            }
            $one = $this->encrypt_plaintext_file_in_place( $f->getPathname() );
            if ( $this->is_error( $one ) ) {
                $result['errors'][] = $one->get_error_code();
            } else {
                $result['encrypted']++;
            }
        }

        return $result;
    }

    /**
     * Migrates every order's contract PDFs to encrypted-at-rest, then sweeps
     * unreferenced plaintext revisions. Idempotent and crash-safe.
     *
     * @return array{orders:int,migrated:int,already:int,skipped:int,orphans_encrypted:int,errors:string[]}
     */
    public function migrate_all_orders(): array {
        $totals    = [ 'orders' => 0, 'migrated' => 0, 'already' => 0, 'skipped' => 0, 'orphans_encrypted' => 0, 'errors' => [] ];
        $order_ids = function_exists( 'wc_get_orders' )
            ? wc_get_orders( [ 'limit' => -1, 'return' => 'ids', 'status' => 'any' ] )
            : [];
        foreach ( (array) $order_ids as $oid ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
            if ( ! $order ) {
                continue;
            }
            $totals['orders']++;
            $r = $this->migrate_order_artifacts( $order );
            $totals['migrated'] += $r['migrated'];
            $totals['already']  += $r['already'];
            $totals['skipped']  += $r['skipped'];
            foreach ( $r['errors'] as $e ) {
                $totals['errors'][] = 'order ' . (int) $oid . ': ' . $e;
            }
        }
        $sweep = $this->sweep_unreferenced_plaintext( $order_ids );
        $totals['orphans_encrypted'] = $sweep['encrypted'];
        foreach ( $sweep['errors'] as $e ) {
            $totals['errors'][] = 'orphan: ' . $e;
        }
        return $totals;
    }

    /**
     * Read-only snapshot of the at-rest state, for dry-run + post-migration
     * verification: how many on-disk artifacts are ciphertext vs plaintext, and
     * how many manifests are flagged at_rest vs legacy.
     *
     * @return array{disk:array{cipher:int,plaintext:int,other:int},manifests:array{at_rest:int,legacy:int}}
     */
    public function audit_at_rest_state(): array {
        $out     = [ 'disk' => [ 'cipher' => 0, 'plaintext' => 0, 'other' => 0 ], 'manifests' => [ 'at_rest' => 0, 'legacy' => 0 ] ];
        $uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : null;
        if ( is_array( $uploads ) && ! empty( $uploads['basedir'] ) ) {
            $root = rtrim( str_replace( '\\', '/', (string) $uploads['basedir'] ), '/' ) . '/' . self::STORAGE_RELATIVE;
            if ( is_dir( $root ) ) {
                $rii = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
                foreach ( $rii as $f ) {
                    if ( ! $f->isFile() || 'pdf' !== strtolower( $f->getExtension() ) ) {
                        continue;
                    }
                    $head = (string) @file_get_contents( $f->getPathname(), false, null, 0, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads only the 8-byte signature to classify a store artifact.
                    if ( $this->is_at_rest_payload( $head ) ) {
                        $out['disk']['cipher']++;
                    } elseif ( '%PDF-' === substr( $head, 0, 5 ) ) {
                        $out['disk']['plaintext']++;
                    } else {
                        $out['disk']['other']++;
                    }
                }
            }
        }
        $order_ids = function_exists( 'wc_get_orders' )
            ? wc_get_orders( [ 'limit' => -1, 'return' => 'ids', 'status' => 'any' ] )
            : [];
        foreach ( (array) $order_ids as $oid ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( $oid ) : null;
            if ( ! $order ) {
                continue;
            }
            foreach ( $this->discover_contract_manifests( $order ) as $m ) {
                if ( ! empty( $m['at_rest'] ) ) {
                    $out['manifests']['at_rest']++;
                } else {
                    $out['manifests']['legacy']++;
                }
            }
        }
        return $out;
    }

    /**
     * Registers `wp codela kvkk migrate-contract-pdfs [--dry-run]`. No-op off CLI.
     */
    public static function register_cli(): void {
        if ( ! ( defined( 'WP_CLI' ) && \WP_CLI && class_exists( '\WP_CLI' ) ) ) {
            return;
        }
        \WP_CLI::add_command(
            'codela kvkk migrate-contract-pdfs',
            function ( $args, $assoc ) {
                $svc    = new self();
                $before = $svc->audit_at_rest_state();
                \WP_CLI::log( sprintf(
                    'Before  | on-disk: cipher=%d plaintext=%d other=%d | manifests: at_rest=%d legacy=%d',
                    $before['disk']['cipher'], $before['disk']['plaintext'], $before['disk']['other'],
                    $before['manifests']['at_rest'], $before['manifests']['legacy']
                ) );

                if ( isset( $assoc['dry-run'] ) ) {
                    \WP_CLI::success( 'Dry run only — nothing was changed.' );
                    return;
                }

                $r = $svc->migrate_all_orders();
                \WP_CLI::log( sprintf(
                    'Run     | orders=%d migrated=%d already=%d skipped=%d orphans_encrypted=%d errors=%d',
                    $r['orders'], $r['migrated'], $r['already'], $r['skipped'], $r['orphans_encrypted'], count( $r['errors'] )
                ) );
                foreach ( array_slice( $r['errors'], 0, 25 ) as $e ) {
                    \WP_CLI::warning( $e );
                }

                $after = $svc->audit_at_rest_state();
                \WP_CLI::log( sprintf(
                    'After   | on-disk: cipher=%d plaintext=%d other=%d',
                    $after['disk']['cipher'], $after['disk']['plaintext'], $after['disk']['other']
                ) );

                if ( 0 === $after['disk']['plaintext'] && empty( $r['errors'] ) ) {
                    \WP_CLI::success( 'Contract PDFs are encrypted at rest — zero plaintext remains.' );
                } else {
                    \WP_CLI::error( 'Completed with remaining plaintext or errors — review the log above.', false );
                }
            }
        );
    }

    /**
     * Copies a validated legacy PDF into Codela's protected artifact store.
     *
     * The source is opened read-only and must be inside the exact,
     * uploads-relative directory resolved by the adapter. Its absolute path
     * is never persisted. Existing managed artifacts are write-once unless
     * the same PDF hash is being repaired.
     *
     * @return array|\WP_Error
     */
    public function import_legacy_pdf(
        $order,
        array $record,
        string $source_path,
        string $source = 'legacy-contract-adapter',
        string $source_relative_directory = ''
    ) {
        $order = $this->normalize_order( $order );
        if ( ! $order ) {
            return $this->error(
                'codela_kvkk_pdf_import_order_invalid',
                'A valid order is required to import a legacy contract PDF.'
            );
        }

        $document = $this->record_document_id( $record );
        if ( '' === $document || strlen( $document ) > 80 ) {
            return $this->error(
                'codela_kvkk_pdf_import_document_invalid',
                'The legacy contract document identifier is invalid.'
            );
        }

        $source     = $this->slug( $source );
        $source_pdf = $this->read_legacy_pdf_source(
            $source_path,
            $source_relative_directory
        );
        if ( $this->is_error( $source_pdf ) ) {
            return $source_pdf;
        }

        $expected_pdf_hash = strtolower( trim( (string) ( $record['expected_pdf_sha256'] ?? '' ) ) );
        if (
            ! preg_match( '/^[a-f0-9]{64}$/', $expected_pdf_hash )
            || ! hash_equals( $expected_pdf_hash, $source_pdf['sha256'] )
        ) {
            return $this->error(
                'codela_kvkk_pdf_import_source_changed',
                'The legacy PDF changed after discovery and was not imported.'
            );
        }

        $snapshot = $this->optional_snapshot_identity( $order, $record );
        if ( $this->is_error( $snapshot ) ) {
            return $snapshot;
        }

        $storage = $this->storage_context( $order );
        if ( $this->is_error( $storage ) ) {
            return $storage;
        }

        $meta_definition = $this->normalize_pdf_meta_definition(
            $this->record_pdf_meta_definition( $record ),
            $document
        );
        $existing = $this->read_manifest( $order, $record, $meta_definition );
        if ( $this->is_managed_manifest( $existing ) ) {
            $existing_hash = strtolower( (string) ( $existing['sha256'] ?? $existing['pdf_sha256'] ?? '' ) );
            if ( '' !== $existing_hash && ! hash_equals( $existing_hash, $source_pdf['sha256'] ) ) {
                return $this->error(
                    'codela_kvkk_pdf_import_archive_exists',
                    'A different managed PDF artifact already exists and was not overwritten.'
                );
            }

            $validated = $this->validate_manifest(
                $existing,
                $storage,
                $document,
                $snapshot['present'] ? $snapshot['sha256'] : ''
            );
            if ( ! $this->is_error( $validated ) ) {
                return [
                    'manifest' => $existing,
                    'path'     => $validated,
                    'created'  => false,
                    'repaired' => false,
                    'imported' => true,
                ];
            }
        }

        $lock_hash = $snapshot['present'] ? $snapshot['sha256'] : $source_pdf['sha256'];
        $lock = $this->acquire_lock( $storage['order_dir'], $document, $lock_hash );
        if ( $this->is_error( $lock ) ) {
            return $lock;
        }

        try {
            $snapshot_filename_hash = $snapshot['present']
                ? $snapshot['sha256']
                : hash( 'sha256', 'legacy-pdf-only' );
            $filename = sprintf(
                '%s-%s-%s.pdf',
                $document,
                substr( $snapshot_filename_hash, 0, 16 ),
                substr( $source_pdf['sha256'], 0, 16 )
            );

            $stored_bytes = $this->encode_at_rest( $source_pdf['bytes'] );
            if ( $this->is_error( $stored_bytes ) ) {
                return $stored_bytes;
            }
            $cipher_hash = hash( 'sha256', $stored_bytes );

            $stored = $this->atomic_store(
                $storage['order_dir'],
                $filename,
                $stored_bytes,
                $cipher_hash
            );
            if ( $this->is_error( $stored ) ) {
                return $stored;
            }

            $manifest = [
                'version'          => self::MANIFEST_VERSION,
                'document'         => $document,
                'relative_path'    => $storage['relative_order_dir'] . '/' . basename( $stored ),
                'sha256'           => $source_pdf['sha256'],
                'pdf_sha256'       => $source_pdf['sha256'],
                'bytes'            => $source_pdf['size'],
                'pdf_size'         => $source_pdf['size'],
                'at_rest'          => self::AT_REST_TAG,
                'cipher_sha256'    => $cipher_hash,
                'cipher_bytes'     => strlen( $stored_bytes ),
                'snapshot_sha256'  => $snapshot['present'] ? $snapshot['sha256'] : '',
                'snapshot_state'   => $snapshot['present'] ? 'legacy_pair_unverified' : 'legacy_pdf_only',
                'generated_at'     => gmdate( 'c' ),
                'renderer'         => 'legacy-import',
                'renderer_version' => 'preserved',
                'source'           => '' !== $source ? $source : 'legacy-import',
            ];

            $verified_path = $this->validate_manifest(
                $manifest,
                $storage,
                $document,
                $snapshot['present'] ? $snapshot['sha256'] : ''
            );
            if ( $this->is_error( $verified_path ) ) {
                return $verified_path;
            }

            $persisted = $this->persist_manifest( $order, $meta_definition, $manifest );
            if ( $this->is_error( $persisted ) ) {
                return $persisted;
            }

            return [
                'manifest' => $manifest,
                'path'     => $verified_path,
                'created'  => true,
                'repaired' => $this->is_managed_manifest( $existing ),
                'imported' => true,
            ];
        } finally {
            $this->release_lock( $lock );
        }
    }

    /**
     * Deletes only artifacts created inside this order's opaque HMAC folder.
     *
     * Intended for WooCommerce's permanent-delete lifecycle, never trashing.
     * Unknown files, nested directories and path escapes make the operation
     * fail closed instead of broadening the deletion scope.
     *
     * @return true|\WP_Error
     */
    public function delete_order_artifacts( $order ) {
        $order = $this->normalize_order( $order );
        if ( ! $order ) {
            return $this->error(
                'codela_kvkk_pdf_delete_order_invalid',
                'A valid order is required to delete contract PDF artifacts.'
            );
        }

        $storage = $this->storage_context( $order, false );
        if ( $this->is_error( $storage ) ) {
            return $storage;
        }

        $directory = $storage['order_dir'];
        if ( ! file_exists( $directory ) ) {
            return true;
        }
        if ( is_link( $directory ) || ! is_dir( $directory ) ) {
            return $this->error(
                'codela_kvkk_pdf_delete_directory_invalid',
                'The order artifact directory is not a safe directory.'
            );
        }

        $real_root      = realpath( $storage['root_dir'] );
        $real_directory = realpath( $directory );
        if ( false === $real_root || false === $real_directory ) {
            return $this->error(
                'codela_kvkk_pdf_delete_path_unresolved',
                'The order artifact directory could not be resolved safely.'
            );
        }

        $real_root      = rtrim( $this->normalize_path( $real_root ), '/' ) . '/';
        $real_directory = rtrim( $this->normalize_path( $real_directory ), '/' );
        if (
            0 !== strpos( $real_directory . '/', $real_root )
            || basename( $real_directory ) !== $storage['expected_folder']
        ) {
            return $this->error(
                'codela_kvkk_pdf_delete_path_outside_storage',
                'The order artifact directory is outside protected storage.'
            );
        }

        $entries = @scandir( $real_directory );
        if ( false === $entries ) {
            return $this->error(
                'codela_kvkk_pdf_delete_scan_failed',
                'The order artifact directory could not be inspected.'
            );
        }

        foreach ( $entries as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }
            if ( ! $this->is_owned_artifact_filename( $entry ) ) {
                return $this->error(
                    'codela_kvkk_pdf_delete_unknown_entry',
                    'The order artifact directory contains an unknown entry and was not deleted.'
                );
            }

            $path = $real_directory . '/' . $entry;
            if ( is_dir( $path ) && ! is_link( $path ) ) {
                return $this->error(
                    'codela_kvkk_pdf_delete_nested_directory',
                    'The order artifact directory contains an unexpected nested directory.'
                );
            }

            wp_delete_file( $path );
            if ( file_exists( $path ) || is_link( $path ) ) {
                return $this->error(
                    'codela_kvkk_pdf_delete_file_failed',
                    'A contract PDF artifact could not be deleted.'
                );
            }
        }

        // The directory is the verified, symlink-free order artifact directory
        // and contains no nested directories.
        if ( ! @rmdir( $real_directory ) && is_dir( $real_directory ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- WP_Filesystem may require credentials and has no safer empty-directory primitive.
            return $this->error(
                'codela_kvkk_pdf_delete_directory_failed',
                'The empty order artifact directory could not be deleted.'
            );
        }

        return true;
    }

    /**
     * WooCommerce e-mail attachment filter. The resolver is the policy boundary.
     *
     * @param array  $attachments Existing absolute attachment paths.
     * @param string $email_id    WooCommerce e-mail identifier.
     * @param mixed  $object      Usually WC_Order or WC_Order_Refund.
     * @param mixed  $email       WC_Email instance.
     * @return array
     */
    public function filter_email_attachments( $attachments, $email_id, $object, $email = null ): array {
        $attachments = is_array( $attachments ) ? $attachments : [];
        if ( ! is_callable( $this->resolver ) ) {
            return $attachments;
        }

        $order = $this->normalize_email_order( $object );
        if ( ! $order ) {
            return $attachments;
        }

        try {
            $selection = call_user_func(
                $this->resolver,
                $order,
                '__email__',
                [
                    'purpose'  => 'email_attachment',
                    'email_id' => (string) $email_id,
                    'email'    => $email,
                ],
                $this
            );
        } catch ( \Throwable $exception ) {
            $this->report_error( 'email_resolver_failed', $order, '__email__', $exception );
            return $attachments;
        }

        if ( $this->is_error( $selection ) || ! is_array( $selection ) ) {
            return $attachments;
        }

        if ( ! $this->truthy( $selection['enabled'] ?? false ) ) {
            return $attachments;
        }

        $allowed_email_ids = $this->string_list( $selection['email_ids'] ?? [] );
        if ( empty( $allowed_email_ids ) || ! in_array( (string) $email_id, $allowed_email_ids, true ) ) {
            return $attachments;
        }

        $records = $selection['records'] ?? [];
        if ( ! is_array( $records ) ) {
            return $attachments;
        }

        foreach ( $records as $record ) {
            if ( ! is_array( $record ) ) {
                continue;
            }

            if ( array_key_exists( 'attach', $record ) && ! $this->truthy( $record['attach'] ) ) {
                continue;
            }

            $record_email_ids = $this->string_list( $record['email_ids'] ?? [] );
            if ( ! empty( $record_email_ids ) && ! in_array( (string) $email_id, $record_email_ids, true ) ) {
                continue;
            }

            $path = $this->materialize_email_attachment( $order, $record );
            if ( $this->is_error( $path ) ) {
                $document = $this->record_document_id( $record );
                $this->report_error( 'email_attachment_failed', $order, $document );
                continue;
            }

            $attachments[] = $path;
        }

        $unique = [];
        foreach ( $attachments as $attachment ) {
            $path = (string) $attachment;
            $key  = function_exists( 'wp_normalize_path' )
                ? wp_normalize_path( $path )
                : str_replace( '\\', '/', $path );
            $unique[ strtolower( $key ) ] = $path;
        }

        return array_values( $unique );
    }

    /**
     * @return array|\WP_Error
     */
    private function normalize_record( $order, array $record ) {
        $document_block = isset( $record['document'] ) && is_array( $record['document'] )
            ? $record['document']
            : [];
        $definition_block = isset( $record['definition'] ) && is_array( $record['definition'] )
            ? $record['definition']
            : [];

        $document = $this->record_document_id( $record );
        if ( '' === $document || strlen( $document ) > 80 ) {
            return $this->error(
                'codela_kvkk_pdf_document_invalid',
                'The archived contract document identifier is missing.'
            );
        }

        $snapshot_meta = $this->meta_key(
            $record['snapshot_meta']
                ?? $record['html_snapshot_meta']
                ?? $document_block['snapshot_meta']
                ?? $definition_block['snapshot_meta']
                ?? ''
        );

        if ( '' !== $snapshot_meta ) {
            $snapshot = $this->read_order_meta( $order, $snapshot_meta );
            if ( ! is_string( $snapshot ) && ! is_numeric( $snapshot ) ) {
                $snapshot = '';
            }
            $snapshot = (string) $snapshot;
        } else {
            $snapshot = (string) (
                $record['snapshot']
                ?? $record['html_snapshot']
                ?? $document_block['html_snapshot']
                ?? $document_block['snapshot']
                ?? ''
            );
        }

        if ( '' === trim( $snapshot ) ) {
            return $this->error(
                'codela_kvkk_pdf_snapshot_missing',
                'No archived contract snapshot was found. A live template was not used.'
            );
        }

        if ( strlen( $snapshot ) > self::MAX_SNAPSHOT_BYTES ) {
            return $this->error(
                'codela_kvkk_pdf_snapshot_too_large',
                'The archived contract exceeds the 512 KiB PDF rendering limit.',
                [ 'limit' => self::MAX_SNAPSHOT_BYTES ]
            );
        }

        if ( substr_count( $snapshot, '<' ) > 20000 ) {
            return $this->error(
                'codela_kvkk_pdf_snapshot_too_complex',
                'The archived contract contains too many HTML elements to render safely.'
            );
        }

        $snapshot_hash_meta = $this->meta_key(
            $record['snapshot_hash_meta']
                ?? $record['snapshot_sha256_meta']
                ?? $document_block['snapshot_hash_meta']
                ?? $definition_block['hash_meta']
                ?? ''
        );
        $expected_hash = '';
        if ( '' !== $snapshot_hash_meta ) {
            $expected_hash = strtolower( trim( (string) $this->read_order_meta( $order, $snapshot_hash_meta ) ) );
        }
        if ( '' === $expected_hash ) {
            $expected_hash = strtolower(
                trim(
                    (string) (
                        $record['snapshot_sha256']
                        ?? $record['snapshot_hash']
                        ?? $record['html_sha256']
                        ?? $document_block['html_sha256']
                        ?? $document_block['snapshot_sha256']
                        ?? ''
                    )
                )
            );
        }

        $actual_hash = hash( 'sha256', $snapshot );
        if ( '' !== $expected_hash ) {
            if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected_hash ) ) {
                return $this->error(
                    'codela_kvkk_pdf_snapshot_hash_invalid',
                    'The archived contract hash is invalid.'
                );
            }
            if ( ! hash_equals( $expected_hash, $actual_hash ) ) {
                return $this->error(
                    'codela_kvkk_pdf_snapshot_hash_mismatch',
                    'The archived contract failed its SHA-256 verification.'
                );
            }
        } elseif ( '' === $snapshot_meta ) {
            // Direct HTML must carry its archive hash. This prevents callers
            // from accidentally passing the current editable template.
            return $this->error(
                'codela_kvkk_pdf_snapshot_hash_missing',
                'A direct contract snapshot requires its archived SHA-256 hash.'
            );
        }

        $title = (string) (
            $record['title']
            ?? $document_block['title']
            ?? $this->default_document_title( $document )
        );

        return [
            'document'       => $document,
            'title'          => $this->plain_text( $title ),
            'snapshot'       => $snapshot,
            'snapshot_sha256'=> $actual_hash,
            'pdf_meta'       => $record['pdf_meta']
                ?? $document_block['pdf_meta']
                ?? $definition_block['pdf_meta']
                ?? null,
        ];
    }

    /**
     * Returns the optional canonical snapshot identity without creating one.
     *
     * @return array|\WP_Error
     */
    private function optional_snapshot_identity( $order, array $record ) {
        $document_block = isset( $record['document'] ) && is_array( $record['document'] )
            ? $record['document']
            : [];
        $definition_block = isset( $record['definition'] ) && is_array( $record['definition'] )
            ? $record['definition']
            : [];

        $snapshot_meta = $this->meta_key(
            $record['snapshot_meta']
                ?? $record['html_snapshot_meta']
                ?? $document_block['snapshot_meta']
                ?? $definition_block['snapshot_meta']
                ?? ''
        );
        if ( '' !== $snapshot_meta ) {
            $snapshot = (string) $this->read_order_meta( $order, $snapshot_meta );
        } else {
            $snapshot = (string) (
                $record['snapshot']
                ?? $record['html_snapshot']
                ?? $document_block['html_snapshot']
                ?? $document_block['snapshot']
                ?? ''
            );
        }

        if ( '' === trim( $snapshot ) ) {
            return [
                'present' => false,
                'sha256'  => '',
            ];
        }

        $normalized = $this->normalize_record( $order, $record );
        if ( $this->is_error( $normalized ) ) {
            return $normalized;
        }

        return [
            'present' => true,
            'sha256'  => $normalized['snapshot_sha256'],
        ];
    }

    private function record_pdf_meta_definition( array $record ) {
        $document_block = isset( $record['document'] ) && is_array( $record['document'] )
            ? $record['document']
            : [];
        $definition_block = isset( $record['definition'] ) && is_array( $record['definition'] )
            ? $record['definition']
            : [];

        return $record['pdf_meta']
            ?? $document_block['pdf_meta']
            ?? $definition_block['pdf_meta']
            ?? null;
    }

    private function record_document_id( array $record ): string {
        $document_block = isset( $record['document'] ) && is_array( $record['document'] )
            ? $record['document']
            : [];

        $raw = is_string( $record['document'] ?? null )
            ? $record['document']
            : (
                $record['type']
                ?? $record['key']
                ?? $record['id']
                ?? $document_block['type']
                ?? $document_block['key']
                ?? ''
            );

        return $this->slug( (string) $raw );
    }

    private function default_document_title( string $document ): string {
        $titles = [
            'mesafeli_satis'   => 'Distance Sales Agreement',
            'on_bilgilendirme' => 'Pre-Information Form',
        ];

        return $titles[ $document ] ?? ucwords( str_replace( [ '-', '_' ], ' ', $document ) );
    }

    /**
     * Reads and validates a legacy PDF without modifying the source.
     *
     * @return array|\WP_Error
     */
    private function read_legacy_pdf_source(
        string $source_path,
        string $source_relative_directory
    ) {
        if (
            '' === trim( $source_path )
            || false !== strpos( $source_path, "\0" )
            || ! function_exists( 'wp_upload_dir' )
        ) {
            return $this->error(
                'codela_kvkk_pdf_import_source_invalid',
                'The legacy PDF source path is invalid.'
            );
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return $this->error(
                'codela_kvkk_pdf_import_uploads_unavailable',
                'WordPress uploads storage is unavailable for the legacy PDF import.'
            );
        }

        $uploads_root = realpath( (string) $uploads['basedir'] );
        if ( false === $uploads_root ) {
            return $this->error(
                'codela_kvkk_pdf_import_root_unresolved',
                'The legacy PDF source root could not be resolved.'
            );
        }

        if (
            false !== strpos( $source_relative_directory, "\0" )
            || preg_match( '/[\x00-\x1F\x7F]/u', $source_relative_directory )
        ) {
            return $this->error(
                'codela_kvkk_pdf_import_profile_root_invalid',
                'The legacy contract source directory is invalid.'
            );
        }

        $relative_directory = str_replace( '\\', '/', trim( $source_relative_directory, " \t\n\r/\\\\" ) );
        $directory_segments = '' !== $relative_directory ? explode( '/', $relative_directory ) : [];
        foreach ( $directory_segments as $segment ) {
            if (
                '' === $segment
                || '.' === $segment
                || '..' === $segment
                || sanitize_file_name( $segment ) !== $segment
            ) {
                return $this->error(
                    'codela_kvkk_pdf_import_profile_root_invalid',
                    'The legacy contract source directory is invalid.'
                );
            }
        }
        if (
            ! empty( $directory_segments )
            && 'codela-private' === strtolower( (string) reset( $directory_segments ) )
        ) {
            return $this->error(
                'codela_kvkk_pdf_import_profile_root_invalid',
                'The protected Codela storage directory cannot be used as an import source.'
            );
        }

        $candidate_root = $uploads_root;
        foreach ( $directory_segments as $segment ) {
            $candidate_root .= DIRECTORY_SEPARATOR . $segment;
            if ( is_link( $candidate_root ) ) {
                return $this->error(
                    'codela_kvkk_pdf_import_symlink_rejected',
                    'Symbolic-link PDF source directories are not accepted.'
                );
            }
        }

        $allowed_root = realpath( $candidate_root );
        if (
            false === $allowed_root
            || ! is_dir( $allowed_root )
            || (
                ! $this->paths_equal( $allowed_root, $uploads_root )
                && ! $this->path_is_within( $allowed_root, $uploads_root )
            )
        ) {
            return $this->error(
                'codela_kvkk_pdf_import_profile_root_missing',
                'The legacy contract directory could not be resolved safely inside WordPress uploads.'
            );
        }

        if ( is_link( $source_path ) ) {
            return $this->error(
                'codela_kvkk_pdf_import_symlink_rejected',
                'Symbolic-link PDF sources are not accepted.'
            );
        }

        $source_filename = basename( $source_path );
        $real_parent     = realpath( dirname( $source_path ) );
        $real_source     = realpath( $source_path );
        if (
            false === $real_source
            || false === $real_parent
            || ! is_file( $real_source )
            || ! is_readable( $real_source )
            || sanitize_file_name( $source_filename ) !== $source_filename
            || 'pdf' !== strtolower( (string) pathinfo( $real_source, PATHINFO_EXTENSION ) )
            || ! $this->path_is_within( $real_source, $allowed_root )
            || ! $this->paths_equal( $real_parent, $allowed_root )
        ) {
            return $this->error(
                'codela_kvkk_pdf_import_source_outside_root',
                'The legacy PDF source is outside its permitted uploads directory.'
            );
        }

        // Native streams let the importer bound and verify the validated local
        // source before copying any bytes into protected storage.
        $handle = @fopen( $real_source, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        if ( false === $handle ) {
            return $this->error(
                'codela_kvkk_pdf_import_source_unreadable',
                'The legacy PDF source could not be opened read-only.'
            );
        }

        try {
            $stat = @fstat( $handle );
            $size = is_array( $stat ) ? (int) ( $stat['size'] ?? 0 ) : 0;
            if ( $size < 256 || $size > self::MAX_PDF_BYTES ) {
                return $this->error(
                    'codela_kvkk_pdf_import_source_size_invalid',
                    'The legacy PDF source size is outside the permitted range.',
                    [ 'bytes' => $size ]
                );
            }

            $bytes = (string) stream_get_contents( $handle );
        } finally {
            @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the bounded read-only import stream.
        }

        if ( strlen( $bytes ) !== $size ) {
            return $this->error(
                'codela_kvkk_pdf_import_source_read_incomplete',
                'The legacy PDF source changed or could not be read completely.'
            );
        }

        $valid = $this->validate_pdf_bytes( $bytes );
        if ( $this->is_error( $valid ) ) {
            return $valid;
        }

        clearstatcache( true, $source_path );
        $real_after_read   = realpath( $source_path );
        $root_after_read   = realpath( $candidate_root );
        $parent_after_read = realpath( dirname( $source_path ) );
        if (
            false === $real_after_read
            || false === $root_after_read
            || false === $parent_after_read
            || ! $this->paths_equal( $real_source, $real_after_read )
            || ! $this->paths_equal( $allowed_root, $root_after_read )
            || ! $this->paths_equal( $parent_after_read, $root_after_read )
            || (
                ! $this->paths_equal( $root_after_read, $uploads_root )
                && ! $this->path_is_within( $root_after_read, $uploads_root )
            )
            || @filesize( $real_after_read ) !== $size
        ) {
            return $this->error(
                'codela_kvkk_pdf_import_source_changed',
                'The legacy PDF source changed while it was being verified.'
            );
        }

        return [
            'bytes'  => $bytes,
            'size'   => $size,
            'sha256' => hash( 'sha256', $bytes ),
        ];
    }

    /**
     * @return array|\WP_Error
     */
    private function storage_context( $order, bool $create = true ) {
        if ( ! function_exists( 'wp_upload_dir' ) ) {
            return $this->error(
                'codela_kvkk_pdf_uploads_unavailable',
                'WordPress uploads storage is unavailable.'
            );
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return $this->error(
                'codela_kvkk_pdf_uploads_error',
                'The private contract storage directory is unavailable.'
            );
        }

        $order_id = $this->order_id( $order );
        $secret   = $this->storage_secret();
        if ( '' === $secret ) {
            return $this->error(
                'codela_kvkk_pdf_secret_unavailable',
                'The private contract storage key is unavailable.'
            );
        }

        $site_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
        $folder  = substr(
            hash_hmac( 'sha256', 'site:' . $site_id . '|order:' . $order_id, $secret ),
            0,
            40
        );

        $basedir   = rtrim( $this->normalize_path( (string) $uploads['basedir'] ), '/' );
        $root_dir  = $basedir . '/' . self::STORAGE_RELATIVE;
        $order_dir = $root_dir . '/' . $folder;

        if ( $create && ( ! $this->ensure_directory( $root_dir ) || ! $this->ensure_directory( $order_dir ) ) ) {
            return $this->error(
                'codela_kvkk_pdf_directory_failed',
                'The private contract storage directory could not be created.'
            );
        }

        if ( $create ) {
            $this->protect_storage_root( $root_dir );
        }

        $temp_dir = $root_dir . '/.runtime';
        if ( $create && ! $this->ensure_directory( $temp_dir ) ) {
            return $this->error(
                'codela_kvkk_pdf_runtime_directory_failed',
                'The protected PDF runtime directory could not be created.'
            );
        }

        return [
            'basedir'             => $basedir,
            'root_dir'            => $root_dir,
            'order_dir'           => $order_dir,
            'relative_order_dir'  => self::STORAGE_RELATIVE . '/' . $folder,
            'expected_folder'     => $folder,
            'temp_dir'            => $temp_dir,
        ];
    }

    private function is_owned_artifact_filename( string $filename ): bool {
        return 1 === preg_match(
            '/^(?:'
                . '[a-z0-9_-]+-[a-f0-9]{16}-[a-f0-9]{16}(?:-[a-f0-9]{12})?\.pdf'
                . '|\.generate-[a-z0-9_-]+-[a-f0-9]{16}\.lock'
                . '|\.codela-pdf-[A-Za-z0-9._-]+'
                . ')$/',
            $filename
        );
    }

    private function storage_secret(): string {
        if ( '' !== $this->storage_secret_cache ) {
            return $this->storage_secret_cache;
        }

        $secret = function_exists( 'get_option' )
            ? (string) get_option( self::SECRET_OPTION, '' )
            : '';

        if ( preg_match( '/^[a-f0-9]{64}$/', $secret ) ) {
            $this->storage_secret_cache = $secret;
            return $this->storage_secret_cache;
        }

        try {
            $candidate = bin2hex( random_bytes( 32 ) );
        } catch ( \Throwable $exception ) {
            $candidate = function_exists( 'wp_generate_password' )
                ? hash( 'sha256', wp_generate_password( 64, true, true ) )
                : '';
        }

        if ( '' !== $candidate && function_exists( 'add_option' ) ) {
            add_option( self::SECRET_OPTION, $candidate, '', false );
            $stored = function_exists( 'get_option' )
                ? (string) get_option( self::SECRET_OPTION, '' )
                : '';
            if ( preg_match( '/^[a-f0-9]{64}$/', $stored ) ) {
                $this->storage_secret_cache = $stored;
                return $this->storage_secret_cache;
            }
        }

        if ( function_exists( 'wp_salt' ) ) {
            $salt = (string) wp_salt( 'auth' );
            if ( '' !== $salt ) {
                $this->storage_secret_cache = hash( 'sha256', 'codela-kvkk-pdf|' . $salt );
                return $this->storage_secret_cache;
            }
        }

        $this->storage_secret_cache = $candidate;
        return $this->storage_secret_cache;
    }

    private function ensure_directory( string $directory ): bool {
        if ( is_dir( $directory ) ) {
            return true;
        }

        $created = wp_mkdir_p( $directory );

        if ( $created || is_dir( $directory ) ) {
            @chmod( $directory, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Restricts private legal-document storage after WordPress creates it.
            return true;
        }

        return false;
    }

    private function protect_storage_root( string $root_dir ): void {
        $guards = [
            'index.php' => "<?php\nhttp_response_code( 404 );\nexit;\n",
            '.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
            'web.config'=> "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\"/><add accessType=\"Deny\" users=\"*\"/></authorization></security></system.webServer></configuration>\n",
        ];

        foreach ( $guards as $filename => $contents ) {
            $path = $root_dir . '/' . $filename;
            if ( file_exists( $path ) ) {
                continue;
            }

            // Exclusive creation prevents concurrent requests from partially
            // writing a storage guard file.
            $handle = @fopen( $path, 'x+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
            if ( false === $handle ) {
                continue;
            }
            @fwrite( $handle, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Writes a fixed local guard after exclusive creation.
            @fflush( $handle );
            @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the exclusive guard-file stream.
            @chmod( $path, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Restricts the fixed local guard file.
        }
    }

    /**
     * @return resource|\WP_Error
     */
    private function acquire_lock( string $directory, string $document, string $snapshot_hash ) {
        $path   = $directory . '/.generate-' . $document . '-' . substr( $snapshot_hash, 0, 16 ) . '.lock';
        // Native flock semantics are required to serialize PDF generation.
        $handle = @fopen( $path, 'c+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        if ( false === $handle ) {
            return $this->error(
                'codela_kvkk_pdf_lock_failed',
                'The contract PDF could not obtain a generation lock.'
            );
        }

        $locked = false;
        for ( $attempt = 0; $attempt < 20; $attempt++ ) {
            if ( @flock( $handle, LOCK_EX | LOCK_NB ) ) {
                $locked = true;
                break;
            }
            usleep( 50000 );
        }

        if ( ! $locked ) {
            if ( is_resource( $handle ) ) {
                @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the failed lock stream.
            }
            return $this->error(
                'codela_kvkk_pdf_lock_failed',
                'The contract PDF could not obtain a generation lock.'
            );
        }

        return $handle;
    }

    /**
     * @param resource|\WP_Error $lock
     */
    private function release_lock( $lock ): void {
        if ( is_resource( $lock ) ) {
            @flock( $lock, LOCK_UN );
            @fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the released native lock stream.
        }
    }

    /**
     * @return string|\WP_Error
     */
    private function render_pdf_bytes( array $record, array $storage ) {
        $runtime = __DIR__ . '/vendor-prefixed/autoload.php';
        if ( ! class_exists( Options::class, false ) || ! class_exists( Dompdf::class, false ) ) {
            if ( ! is_readable( $runtime ) ) {
                return $this->error(
                    'codela_kvkk_pdf_runtime_missing',
                    'The isolated PDF runtime is missing.'
                );
            }
            require_once $runtime;
        }

        if ( ! class_exists( Options::class ) || ! class_exists( Dompdf::class ) ) {
            return $this->error(
                'codela_kvkk_pdf_runtime_invalid',
                'The isolated PDF runtime could not be loaded.'
            );
        }

        $body = $this->format_snapshot_for_display(
            (string) $record['snapshot'],
            (string) $record['document']
        );
        if ( '' === trim( $body ) ) {
            return $this->error(
                'codela_kvkk_pdf_snapshot_empty_after_sanitizing',
                'The archived contract contains no renderable content.'
            );
        }

        $title = $this->escape_html( $record['title'] );
        $html  = '<!doctype html><html lang="tr"><head><meta charset="UTF-8">'
            . '<title>' . $title . '</title>'
            // Only this fixed local stylesheet is allowed. All archived/user
            // style elements and attributes are removed before rendering.
            . '<style>'
            . '@page{margin:20mm 17mm 20mm 17mm;}'
            . 'html,body{font-family:"DejaVu Sans",sans-serif;font-size:10.5pt;line-height:1.55;color:#111827;}'
            . 'body{margin:0;padding:0;overflow-wrap:break-word;word-wrap:break-word;}'
            . 'h1{font-size:18pt;line-height:1.25;margin:0 0 16pt;padding:0 0 8pt;border-bottom:1px solid #d1d5db;}'
            . 'main{line-height:1.6;}'
            . 'h2{font-size:12pt;line-height:1.35;margin:15pt 0 7pt;padding:0 0 4pt;border-bottom:.6pt solid #e5e7eb;color:#1f2937;page-break-after:avoid;}'
            . 'h3{font-size:10.8pt;line-height:1.35;margin:11pt 0 6pt;padding:5pt 7pt;background:#f3f6fb;border-left:3pt solid #2563eb;color:#1e3a5f;page-break-after:avoid;}'
            . 'h4,h5,h6{font-size:10.5pt;margin:11pt 0 5pt;}'
            . 'p{margin:0 0 9pt;}br{line-height:1.7;}ul,ol{margin:0 0 9pt 18pt;padding:0;}li{margin:0 0 3pt;}'
            . 'table{width:100%;border-collapse:collapse;margin:8pt 0 12pt;table-layout:fixed;}'
            . 'th,td{border:1px solid #d1d5db;padding:5pt;vertical-align:top;overflow-wrap:break-word;}'
            . 'th{background:#f3f4f6;font-weight:bold;}blockquote{margin:8pt 0;padding:7pt 10pt;border-left:3px solid #9ca3af;}'
            . 'hr{border:0;border-top:1px solid #d1d5db;margin:12pt 0;}'
            . '</style></head><body><h1>' . $title . '</h1><main>' . $body . '</main></body></html>';

        try {
            $options = new Options();
            $options->setIsRemoteEnabled( false );
            $options->setAllowedRemoteHosts( [] );
            $options->setIsPhpEnabled( false );
            $options->setIsJavascriptEnabled( false );
            $options->setAllowedProtocols( [] );
            $options->setChroot( [ $storage['order_dir'] ] );
            $options->setTempDir( $storage['temp_dir'] );
            $options->setFontCache( $storage['temp_dir'] );
            $options->setDefaultFont( 'DejaVu Sans' );
            // Strauss cannot safely rewrite php-font-lib's dynamically built
            // class-name strings. Full embedding avoids that dynamic loader
            // while retaining the isolated, prefixed runtime.
            $options->setIsFontSubsettingEnabled( false );
            $options->setImageByteSizeLimit( 1024 );
            $options->setPdfBackend( 'CPDF' );

            $dompdf = new Dompdf( $options );
            $dompdf->setPaper( 'A4', 'portrait' );
            $dompdf->loadHtml( $html, 'UTF-8' );
            $dompdf->render();
            $pdf = (string) $dompdf->output();
            unset( $dompdf );
        } catch ( \Throwable $exception ) {
            $this->report_error( 'render_failed', null, $record['document'], $exception );
            return $this->error(
                'codela_kvkk_pdf_render_failed',
                'The archived contract could not be rendered as PDF.'
            );
        }

        $validation = $this->validate_pdf_bytes( $pdf );
        if ( $this->is_error( $validation ) ) {
            return $validation;
        }

        return $pdf;
    }

    public function format_snapshot_for_display( string $snapshot, string $document ): string {
        $body = $this->sanitize_snapshot_html( $snapshot );
        if ( '' === trim( $body ) ) {
            return '';
        }

        $body = function_exists( 'wpautop' )
            ? (string) wpautop( $body )
            : (string) nl2br( $body, true );

        $body = (string) preg_replace(
            '#^\s*<p>\s*(?:MESAFELİ SATIŞ SÖZLEŞMESİ|DISTANCE SALES AGREEMENT|ÖN BİLGİLENDİRME FORMU|PRE-INFORMATION FORM)\s*</p>\s*#iu',
            '',
            $body,
            1
        );

        $body = (string) preg_replace_callback(
            '#<p>\s*((?:Madde|Article)\s+\d+\s*[-–—]\s*[^<\r\n]+)(?:<br\s*/?>\s*)?(.*?)</p>#isu',
            static function ( array $matches ): string {
                $heading = trim( (string) $matches[1] );
                $content = trim( (string) $matches[2] );

                return '<h2>' . $heading . '</h2>'
                    . ( '' !== $content ? '<p>' . $content . '</p>' : '' );
            },
            $body
        );

        // Older plain-text snapshots may keep the buyer line inside the same
        // paragraph as the seller block. Split only the recognized party
        // labels at presentation time; the immutable snapshot stays untouched.
        $body = (string) preg_replace(
            '#(<p>\s*(?:Satıcı(?: Bilgileri)?|Seller(?: Information)?)\s*:\s*<br\s*/?>\s*(?:(?!</p>).)*?)<br\s*/?>\s*((?:Alıcı(?: Bilgileri)?|Buyer(?: Information)?)\s*:.*?</p>)#isu',
            '$1</p><p>$2',
            $body
        );

        $is_pre_information = in_array( $document, [ 'on_bilgilendirme', 'pre_information' ], true );
        $party_heading_tag  = 'h3';

        $body = (string) preg_replace_callback(
            '#<p>\s*((?:Satıcı(?: Bilgileri)?|Seller(?: Information)?|Alıcı Bilgileri|Buyer Information)\s*:)\s*<br\s*/?>\s*(.*?)</p>#isu',
            static function ( array $matches ) use ( $party_heading_tag ): string {
                $source  = trim( (string) $matches[1] );
                $english = 1 === preg_match( '/^(?:Seller|Buyer)/i', $source );
                $buyer   = 1 === preg_match( '/^(?:Alıcı|Buyer)/iu', $source );
                $heading = $buyer
                    ? ( $english ? 'Buyer Information:' : 'Alıcı Bilgileri:' )
                    : ( $english ? 'Seller Information:' : 'Satıcı Bilgileri:' );

                return '<' . $party_heading_tag . '>' . $heading . '</' . $party_heading_tag . '><p>'
                    . trim( (string) $matches[2] )
                    . '</p>';
            },
            $body
        );

        $body = (string) preg_replace_callback(
            '#<p>\s*((?:Alıcı|Buyer)\s*:\s*[^<]*)(?:<br\s*/?>\s*(.*?))?</p>#isu',
            static function ( array $matches ) use ( $party_heading_tag ): string {
                $first_line = trim( (string) $matches[1] );
                $content    = trim( (string) ( $matches[2] ?? '' ) );
                $heading    = 0 === stripos( $first_line, 'Buyer:' )
                    ? 'Buyer Information:'
                    : 'Alıcı Bilgileri:';

                return '<' . $party_heading_tag . '>' . $heading . '</' . $party_heading_tag . '><p>'
                    . $first_line
                    . ( '' !== $content ? '<br>' . $content : '' )
                    . '</p>';
            },
            $body
        );

        if ( $is_pre_information ) {
            $body = (string) preg_replace_callback(
                '#<p>\s*((?:Sipariş Özeti|Order Summary)\s*:)\s*<br\s*/?>\s*(.*?)</p>#isu',
                static function ( array $matches ): string {
                    return '<h2>' . trim( (string) $matches[1] ) . '</h2><p>'
                        . trim( (string) $matches[2] )
                        . '</p>';
                },
                $body
            );
        }

        return $this->sanitize_snapshot_html( $body );
    }

    private function sanitize_snapshot_html( string $html ): string {
        if ( function_exists( 'wp_check_invalid_utf8' ) ) {
            $html = wp_check_invalid_utf8( $html, true );
        }

        // Remove executable/non-document containers together with their
        // contents before the allow-list pass. Shortcodes are never expanded.
        $html = (string) preg_replace( '/<\?(?:php|=)?.*?\?>/is', '', $html );
        $html = (string) preg_replace(
            '#<(script|style|noscript|template|iframe|object|embed|svg|math|canvas|video|audio|picture)\b[^>]*>.*?</\1\s*>#is',
            '',
            $html
        );
        $html = (string) preg_replace(
            '#<(script|style|link|meta|base|iframe|object|embed|img|source|track|svg|math|canvas|video|audio|picture)\b[^>]*?/?>#is',
            '',
            $html
        );

        // No archived attributes are accepted. In particular this removes
        // style, URL-bearing and event-handler attributes without exceptions.
        $allowed = [
            'p'          => [],
            'br'         => [],
            'strong'     => [],
            'b'          => [],
            'em'         => [],
            'i'          => [],
            'u'          => [],
            's'          => [],
            'del'        => [],
            'ins'        => [],
            'small'      => [],
            'sub'        => [],
            'sup'        => [],
            'h1'         => [],
            'h2'         => [],
            'h3'         => [],
            'h4'         => [],
            'h5'         => [],
            'h6'         => [],
            'blockquote' => [],
            'ul'         => [],
            'ol'         => [],
            'li'         => [],
            'dl'         => [],
            'dt'         => [],
            'dd'         => [],
            'table'      => [],
            'thead'      => [],
            'tbody'      => [],
            'tfoot'      => [],
            'tr'         => [],
            'th'         => [],
            'td'         => [],
            'caption'    => [],
            'hr'         => [],
            'div'        => [],
            'span'       => [],
        ];

        return (string) wp_kses( $html, $allowed );
    }

    /**
     * @return true|\WP_Error
     */
    private function validate_pdf_bytes( string $pdf ) {
        $bytes = strlen( $pdf );
        if ( $bytes < 256 || $bytes > self::MAX_PDF_BYTES ) {
            return $this->error(
                'codela_kvkk_pdf_size_invalid',
                'The generated PDF size is outside the permitted range.',
                [ 'bytes' => $bytes ]
            );
        }

        if ( 0 !== strncmp( $pdf, '%PDF-', 5 ) ) {
            return $this->error(
                'codela_kvkk_pdf_signature_invalid',
                'The generated artifact does not have a valid PDF signature.'
            );
        }

        if ( false === strpos( substr( $pdf, -2048 ), '%%EOF' ) ) {
            return $this->error(
                'codela_kvkk_pdf_eof_invalid',
                'The generated PDF is incomplete.'
            );
        }

        return true;
    }

    /**
     * @return string|\WP_Error
     */
    /**
     * Application-level encryption tag for at-rest contract PDFs.
     *
     * The stored byte stream is authenticated ciphertext, so a file fetched
     * directly from disk — e.g. an nginx static hit that bypasses the PHP
     * download gate and ignores .htaccess/web.config — is unreadable without
     * the site key. The gated download handler decrypts before streaming.
     * Mirrors the EFT receipt scheme (CDLEFT1S/1G) for codebase consistency.
     */
    private const AT_REST_TAG = 'cdlpdf1';

    /**
     * Decrypted attachment temp files awaiting shutdown cleanup.
     *
     * @var string[]
     */
    private $email_temp_files = [];

    private function at_rest_encryption_key(): string {
        // Constant/filter-first (mirrors CODELA_IDENTITY_KEYRING): letting the key
        // live OUTSIDE the database supports the two-person offline-custody model,
        // so a DB-only backup can never orphan the ciphertext and the key can be
        // rotated/injected from a secret manager. Base64 of 32 raw bytes. Falls
        // back to a DB-managed option for zero-config installs.
        $external = ( defined( 'CODELA_PRIVATE_PDF_AT_REST_KEY' ) && is_string( CODELA_PRIVATE_PDF_AT_REST_KEY ) )
            ? CODELA_PRIVATE_PDF_AT_REST_KEY
            : '';
        if ( function_exists( 'apply_filters' ) ) {
            $external = (string) apply_filters( 'codela_private_pdf_at_rest_key', $external );
        }
        if ( '' !== $external ) {
            $decoded = base64_decode( $external, true );
            if ( is_string( $decoded ) && 32 === strlen( $decoded ) ) {
                return $decoded;
            }
        }

        $stored = get_option( 'codela_private_pdf_at_rest_key', null );
        if ( is_string( $stored ) && '' !== $stored ) {
            $decoded = base64_decode( $stored, true );
            return is_string( $decoded ) && 32 === strlen( $decoded ) ? $decoded : '';
        }

        try {
            $key = random_bytes( 32 );
        } catch ( \Throwable $e ) {
            $key = hash( 'sha256', wp_generate_password( 64, true, true ) . microtime( true ), true );
        }

        if ( ! add_option( 'codela_private_pdf_at_rest_key', base64_encode( $key ), '', false ) ) {
            // Lost a race: another request created it. Read the winner.
            $stored  = get_option( 'codela_private_pdf_at_rest_key', '' );
            $decoded = is_string( $stored ) ? base64_decode( $stored, true ) : false;
            return is_string( $decoded ) && 32 === strlen( $decoded ) ? $decoded : '';
        }

        return $key;
    }

    private function is_at_rest_payload( string $head ): bool {
        $magic = substr( $head, 0, 8 );
        return 'CDLPDF1S' === $magic || 'CDLPDF1G' === $magic;
    }

    /**
     * @return string|\WP_Error Authenticated ciphertext for on-disk storage.
     */
    private function encode_at_rest( string $plaintext ) {
        $key = $this->at_rest_encryption_key();
        if ( '' === $key ) {
            return $this->error( 'codela_kvkk_pdf_at_rest_key_unavailable', 'The private PDF encryption key is unavailable.' );
        }

        $payload = '';
        try {
            if ( function_exists( 'sodium_crypto_secretbox' ) ) {
                $nonce   = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
                $payload = 'CDLPDF1S' . $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $key );
            } elseif ( function_exists( 'openssl_encrypt' ) ) {
                $nonce      = random_bytes( 12 );
                $tag        = '';
                $ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'CDLPDF1G', 16 );
                if ( false !== $ciphertext && 16 === strlen( $tag ) ) {
                    $payload = 'CDLPDF1G' . $nonce . $tag . $ciphertext;
                }
            }
        } catch ( \Throwable $e ) {
            $payload = '';
        }

        if ( '' === $payload ) {
            return $this->error( 'codela_kvkk_pdf_at_rest_encrypt_failed', 'The private PDF could not be encrypted at rest.' );
        }

        return $payload;
    }

    /**
     * @return string|\WP_Error Decrypted PDF bytes.
     */
    private function decode_at_rest( string $payload ) {
        $key = $this->at_rest_encryption_key();
        if ( '' === $key || strlen( $payload ) < 36 ) {
            return $this->error( 'codela_kvkk_pdf_at_rest_decrypt_failed', 'The private PDF could not be decrypted.' );
        }

        $format = substr( $payload, 0, 8 );
        if ( 'CDLPDF1S' === $format && function_exists( 'sodium_crypto_secretbox_open' ) ) {
            $nonce_size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            $nonce      = substr( $payload, 8, $nonce_size );
            $ciphertext = substr( $payload, 8 + $nonce_size );
            $plaintext  = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
            if ( false !== $plaintext ) {
                return $plaintext;
            }
        } elseif ( 'CDLPDF1G' === $format && function_exists( 'openssl_decrypt' ) ) {
            $nonce      = substr( $payload, 8, 12 );
            $tag        = substr( $payload, 20, 16 );
            $ciphertext = substr( $payload, 36 );
            $plaintext  = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'CDLPDF1G' );
            if ( false !== $plaintext ) {
                return $plaintext;
            }
        }

        return $this->error( 'codela_kvkk_pdf_at_rest_decrypt_failed', 'The private PDF could not be decrypted.' );
    }

    private function atomic_store( string $directory, string $filename, string $bytes, string $expected_hash ) {
        $filename = basename( $filename );
        if ( ! preg_match( '/^[a-z0-9._-]+\.pdf$/', $filename ) ) {
            return $this->error(
                'codela_kvkk_pdf_filename_invalid',
                'The generated PDF filename is invalid.'
            );
        }

        $temporary = @tempnam( $directory, '.codela-pdf-' );
        if ( false === $temporary ) {
            return $this->error(
                'codela_kvkk_pdf_tempfile_failed',
                'A temporary PDF file could not be created.'
            );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Short-lived private PDF written with LOCK_EX and verified by length; WP_Filesystem cannot guarantee an exclusive lock and may need credentials during customer requests.
        $written = @file_put_contents( $temporary, $bytes, LOCK_EX );
        if ( strlen( $bytes ) !== $written ) {
            $this->remove_temporary_file( $temporary, $directory );
            return $this->error(
                'codela_kvkk_pdf_write_failed',
                'The generated PDF could not be written completely.'
            );
        }

        @chmod( $temporary, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Restricts the temporary legal document before commit.
        if ( ! hash_equals( $expected_hash, (string) @hash_file( 'sha256', $temporary ) ) ) {
            $this->remove_temporary_file( $temporary, $directory );
            return $this->error(
                'codela_kvkk_pdf_tempfile_hash_failed',
                'The temporary PDF failed its SHA-256 verification.'
            );
        }

        $target = $directory . '/' . $filename;
        if ( file_exists( $target ) ) {
            $same = is_file( $target )
                && strlen( $bytes ) === @filesize( $target )
                && hash_equals( $expected_hash, (string) @hash_file( 'sha256', $target ) );
            if ( $same ) {
                $this->remove_temporary_file( $temporary, $directory );
                return $target;
            }

            // Never overwrite an existing artifact. A repair gets a distinct
            // unpredictable filename and the manifest points to that revision.
            try {
                $suffix = substr( bin2hex( random_bytes( 8 ) ), 0, 12 );
            } catch ( \Throwable $exception ) {
                $suffix = substr( hash( 'sha256', microtime( true ) . '|' . wp_rand() ), 0, 12 );
            }
            $target = $directory . '/' . substr( $filename, 0, -4 ) . '-' . $suffix . '.pdf';
        }

        if ( ! @rename( $temporary, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Same-directory rename is required for an atomic, no-overwrite PDF commit.
            $this->remove_temporary_file( $temporary, $directory );
            return $this->error(
                'codela_kvkk_pdf_atomic_rename_failed',
                'The generated PDF could not be committed atomically.'
            );
        }

        @chmod( $target, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Restricts the committed legal document.
        if (
            ! is_file( $target )
            || strlen( $bytes ) !== @filesize( $target )
            || ! hash_equals( $expected_hash, (string) @hash_file( 'sha256', $target ) )
        ) {
            return $this->error(
                'codela_kvkk_pdf_committed_file_invalid',
                'The committed PDF failed its integrity verification.'
            );
        }

        return $target;
    }

    private function remove_temporary_file( string $path, string $expected_directory ): void {
        $normalized_path = $this->normalize_path( $path );
        $directory       = rtrim( $this->normalize_path( $expected_directory ), '/' ) . '/';
        if (
            0 === strpos( $normalized_path, $directory )
            && 0 === strpos( basename( $normalized_path ), '.codela-pdf-' )
            && is_file( $normalized_path )
        ) {
            wp_delete_file( $normalized_path );
        }
    }

    /**
     * @return string|\WP_Error Absolute verified path.
     */
    private function validate_manifest(
        array $manifest,
        array $storage,
        string $document,
        string $snapshot_hash
    ) {
        if ( self::MANIFEST_VERSION !== (int) ( $manifest['version'] ?? 0 ) ) {
            return $this->error( 'codela_kvkk_pdf_manifest_version_invalid', 'The PDF manifest version is invalid.' );
        }

        if ( $document !== $this->slug( (string) ( $manifest['document'] ?? '' ) ) ) {
            return $this->error( 'codela_kvkk_pdf_manifest_document_invalid', 'The PDF manifest document does not match.' );
        }

        $manifest_snapshot_hash = strtolower( (string) ( $manifest['snapshot_sha256'] ?? '' ) );
        if ( '' === $snapshot_hash ) {
            if (
                '' !== $manifest_snapshot_hash
                || 'legacy_pdf_only' !== (string) ( $manifest['snapshot_state'] ?? '' )
            ) {
                return $this->error( 'codela_kvkk_pdf_manifest_snapshot_invalid', 'The PDF manifest snapshot marker does not match.' );
            }
        } elseif (
            ! preg_match( '/^[a-f0-9]{64}$/', $manifest_snapshot_hash )
            || ! hash_equals( $snapshot_hash, $manifest_snapshot_hash )
            || ! in_array(
                (string) ( $manifest['snapshot_state'] ?? '' ),
                [ 'verified', 'legacy_pair_unverified' ],
                true
            )
        ) {
            return $this->error( 'codela_kvkk_pdf_manifest_snapshot_invalid', 'The PDF manifest snapshot hash does not match.' );
        }

        $pdf_hash = strtolower( (string) ( $manifest['sha256'] ?? $manifest['pdf_sha256'] ?? '' ) );
        $bytes    = (int) ( $manifest['bytes'] ?? $manifest['pdf_size'] ?? 0 );
        if ( ! preg_match( '/^[a-f0-9]{64}$/', $pdf_hash ) || $bytes < 256 || $bytes > self::MAX_PDF_BYTES ) {
            return $this->error( 'codela_kvkk_pdf_manifest_integrity_invalid', 'The PDF manifest integrity fields are invalid.' );
        }

        $relative = str_replace( '\\', '/', trim( (string) ( $manifest['relative_path'] ?? '' ) ) );
        $prefix   = rtrim( $storage['relative_order_dir'], '/' ) . '/';
        if (
            '' === $relative
            || 0 !== strpos( $relative, $prefix )
            || false !== strpos( $relative, "\0" )
            || false !== strpos( $relative, '../' )
            || false !== strpos( $relative, '/..' )
            || ! preg_match( '#^[a-z0-9._/-]+\.pdf$#', $relative )
        ) {
            return $this->error( 'codela_kvkk_pdf_manifest_path_invalid', 'The PDF manifest path is invalid.' );
        }

        $filename = substr( $relative, strlen( $prefix ) );
        if ( '' === $filename || basename( $filename ) !== $filename ) {
            return $this->error( 'codela_kvkk_pdf_manifest_filename_invalid', 'The PDF manifest filename is invalid.' );
        }

        $path          = $storage['basedir'] . '/' . $relative;
        $real_path     = realpath( $path );
        $real_order_dir= realpath( $storage['order_dir'] );
        if ( false === $real_path || false === $real_order_dir || ! is_file( $real_path ) ) {
            return $this->error( 'codela_kvkk_pdf_file_missing', 'The archived PDF file is missing.' );
        }

        $real_path      = $this->normalize_path( $real_path );
        $real_order_dir = rtrim( $this->normalize_path( $real_order_dir ), '/' ) . '/';
        if ( 0 !== strpos( $real_path, $real_order_dir ) ) {
            return $this->error( 'codela_kvkk_pdf_file_outside_storage', 'The archived PDF path is outside protected storage.' );
        }

        // Encrypted-at-rest artifacts store authenticated ciphertext on disk, so
        // the on-disk size/signature/hash are the CIPHER's, not the plaintext
        // PDF's. Legacy (pre-migration) artifacts remain plaintext and keep the
        // original %PDF checks so both coexist during migration (dual-read).
        $at_rest = ! empty( $manifest['at_rest'] );
        if ( $at_rest ) {
            $disk_size = (int) ( $manifest['cipher_bytes'] ?? 0 );
            $disk_hash = strtolower( (string) ( $manifest['cipher_sha256'] ?? '' ) );
            if ( ! preg_match( '/^[a-f0-9]{64}$/', $disk_hash ) || $disk_size < 48 || $disk_size > self::MAX_PDF_BYTES + 4096 ) {
                return $this->error( 'codela_kvkk_pdf_manifest_cipher_invalid', 'The PDF manifest at-rest integrity fields are invalid.' );
            }
        } else {
            $disk_size = $bytes;
            $disk_hash = $pdf_hash;
        }

        if ( $disk_size !== @filesize( $real_path ) ) {
            return $this->error( 'codela_kvkk_pdf_file_size_mismatch', 'The archived PDF size does not match its manifest.' );
        }

        $handle = @fopen( $real_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Opens a verified local artifact for a bounded signature check.
        if ( false === $handle ) {
            return $this->error( 'codela_kvkk_pdf_file_unreadable', 'The archived PDF file is unreadable.' );
        }
        $signature = (string) @fread( $handle, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Reads only the bounded artifact signature.
        @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the bounded signature-check stream.
        $signature_ok = $at_rest ? $this->is_at_rest_payload( $signature ) : ( '%PDF-' === substr( $signature, 0, 5 ) );
        if ( ! $signature_ok ) {
            return $this->error( 'codela_kvkk_pdf_file_signature_invalid', 'The archived artifact signature is invalid.' );
        }

        $actual_hash = (string) @hash_file( 'sha256', $real_path );
        if ( ! hash_equals( $disk_hash, $actual_hash ) ) {
            return $this->error( 'codela_kvkk_pdf_file_hash_mismatch', 'The archived PDF failed its SHA-256 verification.' );
        }

        return $real_path;
    }

    private function is_managed_manifest( array $manifest ): bool {
        return self::MANIFEST_VERSION === (int) ( $manifest['version'] ?? 0 )
            && '' !== $this->slug( (string) ( $manifest['document'] ?? '' ) )
            && ! empty( $manifest['relative_path'] )
            && (
                ! empty( $manifest['sha256'] )
                || ! empty( $manifest['pdf_sha256'] )
            );
    }

    private function manifest_uses_current_layout( array $manifest ): bool {
        if ( 'dompdf-prefixed' !== (string) ( $manifest['renderer'] ?? '' ) ) {
            return true;
        }

        return self::PDF_LAYOUT_VERSION === (int) ( $manifest['layout_version'] ?? 0 );
    }

    private function normalize_pdf_meta_definition( $definition, string $document ): array {
        $default = '_codela_kvkk_' . $document . '_pdf_manifest';

        if ( is_string( $definition ) ) {
            $manifest_key = $this->meta_key( $definition );
            return [ 'manifest' => '' !== $manifest_key ? $manifest_key : $default ];
        }

        if ( ! is_array( $definition ) ) {
            return [ 'manifest' => $default ];
        }

        $aliases = [
            'manifest'         => [ 'manifest', 'manifest_meta', 'manifest_meta_key' ],
            'path'             => [ 'path', 'path_meta', 'path_meta_key' ],
            'sha256'           => [ 'sha256', 'hash', 'sha256_meta', 'hash_meta' ],
            'bytes'            => [ 'bytes', 'size', 'bytes_meta', 'size_meta' ],
            'snapshot_sha256'  => [ 'snapshot_sha256', 'snapshot_hash', 'snapshot_sha256_meta', 'snapshot_hash_meta' ],
            'snapshot_state'   => [ 'snapshot_state', 'snapshot_state_meta' ],
            'generated_at'     => [ 'generated_at', 'generated_at_meta' ],
            'renderer'         => [ 'renderer', 'renderer_meta' ],
            'renderer_version' => [ 'renderer_version', 'renderer_version_meta' ],
            'layout_version'   => [ 'layout_version', 'layout_version_meta' ],
            'source'           => [ 'source', 'source_meta' ],
        ];

        $normalized = [];
        foreach ( $aliases as $canonical => $keys ) {
            foreach ( $keys as $key ) {
                if ( ! empty( $definition[ $key ] ) ) {
                    $meta_key = $this->meta_key( $definition[ $key ] );
                    if ( '' !== $meta_key ) {
                        $normalized[ $canonical ] = $meta_key;
                    }
                    break;
                }
            }
        }

        if ( empty( $normalized ) ) {
            $normalized['manifest'] = $default;
        }

        return $normalized;
    }

    private function read_manifest( $order, array $record, array $definition ): array {
        if ( ! empty( $definition['manifest'] ) ) {
            $stored = $this->read_order_meta( $order, $definition['manifest'] );
            if ( is_string( $stored ) ) {
                $decoded = json_decode( $stored, true );
                $stored  = is_array( $decoded ) ? $decoded : null;
            }
            if ( is_array( $stored ) && ! empty( $stored ) ) {
                return $stored;
            }
        }

        // A caller-provided manifest is a migration/bootstrap input only.
        // Once Codela has persisted one, the order record always wins.
        $direct = $record['pdf_manifest'] ?? null;
        if ( is_string( $direct ) ) {
            $decoded = json_decode( $direct, true );
            $direct  = is_array( $decoded ) ? $decoded : null;
        }
        if ( is_array( $direct ) && ! empty( $direct ) ) {
            return $direct;
        }

        $manifest = [ 'version' => self::MANIFEST_VERSION ];
        $found    = false;
        foreach ( [ 'path' => 'relative_path', 'sha256' => 'sha256', 'bytes' => 'bytes', 'snapshot_sha256' => 'snapshot_sha256', 'snapshot_state' => 'snapshot_state', 'generated_at' => 'generated_at', 'renderer' => 'renderer', 'renderer_version' => 'renderer_version', 'layout_version' => 'layout_version', 'source' => 'source' ] as $definition_key => $manifest_key ) {
            if ( empty( $definition[ $definition_key ] ) ) {
                continue;
            }
            $value = $this->read_order_meta( $order, $definition[ $definition_key ] );
            if ( '' !== (string) $value ) {
                $manifest[ $manifest_key ] = $value;
                $found = true;
            }
        }

        if ( $found ) {
            $manifest['document'] = $this->record_document_id( $record );
        }

        return $found ? $manifest : [];
    }

    /**
     * @return true|\WP_Error
     */
    private function persist_manifest( $order, array $definition, array $manifest ) {
        if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
            return $this->error(
                'codela_kvkk_pdf_meta_unavailable',
                'The PDF manifest could not be stored on the order.'
            );
        }

        try {
            if ( ! empty( $definition['manifest'] ) ) {
                $order->update_meta_data( $definition['manifest'], $manifest );
            }

            foreach ( [ 'path' => 'relative_path', 'sha256' => 'sha256', 'bytes' => 'bytes', 'snapshot_sha256' => 'snapshot_sha256', 'snapshot_state' => 'snapshot_state', 'generated_at' => 'generated_at', 'renderer' => 'renderer', 'renderer_version' => 'renderer_version', 'layout_version' => 'layout_version', 'source' => 'source' ] as $definition_key => $manifest_key ) {
                if ( ! empty( $definition[ $definition_key ] ) ) {
                    $order->update_meta_data( $definition[ $definition_key ], $manifest[ $manifest_key ] );
                }
            }

            if ( method_exists( $order, 'save_meta_data' ) ) {
                $order->save_meta_data();
            } elseif ( method_exists( $order, 'save' ) ) {
                $order->save();
            } else {
                return $this->error(
                    'codela_kvkk_pdf_meta_save_unavailable',
                    'The order cannot persist the PDF manifest.'
                );
            }
        } catch ( \Throwable $exception ) {
            $this->report_error( 'manifest_save_failed', $order, (string) $manifest['document'], $exception );
            return $this->error(
                'codela_kvkk_pdf_meta_save_failed',
                'The PDF manifest could not be saved on the order.'
            );
        }

        return true;
    }

    private function normalize_email_order( $object ) {
        if ( is_object( $object ) && method_exists( $object, 'get_parent_id' ) ) {
            $parent_id = (int) $object->get_parent_id();
            if ( $parent_id > 0 && function_exists( 'wc_get_order' ) ) {
                $parent = wc_get_order( $parent_id );
                if ( $parent ) {
                    return $parent;
                }
            }
        }

        return $this->normalize_order( $object );
    }

    private function normalize_order( $order ) {
        if ( is_object( $order ) && method_exists( $order, 'get_id' ) && (int) $order->get_id() > 0 ) {
            return $order;
        }

        if ( is_numeric( $order ) && (int) $order > 0 && function_exists( 'wc_get_order' ) ) {
            $resolved = wc_get_order( (int) $order );
            return $resolved ?: null;
        }

        return null;
    }

    private function order_id( $order ): int {
        return is_object( $order ) && method_exists( $order, 'get_id' )
            ? max( 0, (int) $order->get_id() )
            : 0;
    }

    private function read_order_meta( $order, string $key ) {
        if ( is_object( $order ) && method_exists( $order, 'get_meta' ) ) {
            return $order->get_meta( $key, true );
        }

        return '';
    }

    private function renderer_version(): string {
        return self::RENDERER_VERSION;
    }

    private function string_list( $value ): array {
        if ( is_string( $value ) ) {
            $value = preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
        }
        if ( ! is_array( $value ) ) {
            return [];
        }

        $result = [];
        foreach ( $value as $item ) {
            $item = $this->slug( (string) $item );
            if ( '' !== $item ) {
                $result[] = $item;
            }
        }

        return array_values( array_unique( $result ) );
    }

    private function truthy( $value ): bool {
        if ( is_bool( $value ) ) {
            return $value;
        }

        return in_array( strtolower( trim( (string) $value ) ), [ '1', 'yes', 'true', 'on', 'enabled' ], true );
    }

    private function meta_key( $key ): string {
        $key = trim( (string) $key );
        if ( '' === $key || strlen( $key ) > 191 || ! preg_match( '/^[A-Za-z0-9_.:-]+$/', $key ) ) {
            return '';
        }

        return $key;
    }

    private function slug( string $value ): string {
        if ( function_exists( 'sanitize_key' ) ) {
            return sanitize_key( $value );
        }

        return trim( (string) preg_replace( '/[^a-z0-9_-]+/', '', strtolower( $value ) ), '-_' );
    }

    private function plain_text( string $value ): string {
        $value = sanitize_text_field( $value );

        return '' !== $value ? $value : 'Contract';
    }

    private function escape_html( string $value ): string {
        return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
    }

    private function normalize_path( string $path ): string {
        return function_exists( 'wp_normalize_path' )
            ? wp_normalize_path( $path )
            : str_replace( '\\', '/', $path );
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
        $first  = $this->normalize_path( $first );
        $second = $this->normalize_path( $second );
        if ( '\\' === DIRECTORY_SEPARATOR ) {
            return 0 === strcasecmp( $first, $second );
        }

        return hash_equals( $first, $second );
    }

    /**
     * @return \WP_Error
     */
    private function error( string $code, string $message, array $data = [] ) {
        return new \WP_Error( $code, $message, $data );
    }

    private function is_error( $value ): bool {
        return function_exists( 'is_wp_error' )
            ? is_wp_error( $value )
            : $value instanceof \WP_Error;
    }

    private function report_error(
        string $event,
        $order = null,
        string $document = '',
        ?\Throwable $exception = null
    ): void {
        if ( ! function_exists( 'do_action' ) ) {
            return;
        }

        do_action(
            'codela_kvkk_pdf_error',
            [
                'event'     => $this->slug( $event ),
                'order_id'  => $this->order_id( $order ),
                'document'  => $this->slug( $document ),
                'exception' => $exception ? get_class( $exception ) : '',
            ],
            $exception
        );
    }
}
