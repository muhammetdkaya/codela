<?php
namespace Codela\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * ModuleRegistry
 *
 * Single source of truth for all module metadata, state and access control.
 * Replaces the scattered codela_scan_local_modules / codela_get_module_registry
 * / codela_is_module_active / codela_can_activate_module helpers.
 *
 * Usage:
 *   $registry = ModuleRegistry::instance();
 *   $registry->all();              // all known modules
 *   $registry->get( 'cargo-tracking' );
 *   $registry->is_active( 'cargo-tracking' );
 *   $registry->can_activate( 'cargo-tracking' );
 *   $registry->active_slugs();
 *   $registry->activate( 'cargo-tracking' );
 *   $registry->deactivate( 'cargo-tracking' );
 *
 * Backward-compatible global helpers in helpers.php delegate here,
 * so existing code continues to work without changes.
 */
class ModuleRegistry {

    /** @var self|null */
    private static $instance = null;

    /** @var array<string, array> Parsed module metadata keyed by slug */
    private array $modules = [];

    /** @var bool */
    private bool $scanned = false;

    // ── Singleton ──────────────────────────────────────────────────────────

    public static function instance(): self {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    // ── Public API ─────────────────────────────────────────────────────────

    /**
     * Return all modules (keyed by slug).
     */
    public function all(): array {
        $this->maybe_scan();
        return $this->modules;
    }

    /**
     * Return a single module's metadata array, or null if not found.
     */
    public function get( string $slug ): ?array {
        $this->maybe_scan();
        return $this->modules[ sanitize_key( $slug ) ] ?? null;
    }

    /**
     * Is the module currently active?
     */
    public function is_active( string $slug ): bool {
        $slug = sanitize_key( $slug );

        // Failsafe: auto-disabled modules are never active.
        if ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $slug ) ) {
            return false;
        }

        // License gate.
        if ( function_exists( 'codela_license' ) ) {
            $lic = codela_license();
            if ( $lic && method_exists( $lic, 'can' ) && ! $lic->can( $slug ) ) {
                return false;
            }
        } elseif ( function_exists( 'codela_is_pro' ) ) {
            // Freemius path: Pro olmayan kullanıcı Pro/Business modülü aktive edemez.
            $mod  = $this->get( $slug );
            $type = sanitize_key( (string) ( $mod['type'] ?? 'starter' ) );
            if ( in_array( $type, [ 'pro', 'business' ], true ) && ! codela_is_pro() ) {
                return false;
            }
        }

        return in_array( $slug, $this->active_slugs(), true );
    }

    /**
     * Can this module be activated (license + type check)?
     */
    public function can_activate( string $slug ): bool {
        $slug = sanitize_key( $slug );
        $mod  = $this->get( $slug );
        if ( ! $mod ) {
            return false;
        }

        $type = sanitize_key( (string) ( $mod['type'] ?? 'starter' ) );

        // Pro modüller Freemius lisansı gerektirir.
        if ( $type === 'pro' ) {
            return function_exists( 'codela_is_pro' ) && codela_is_pro();
        }

        // Legacy license manager desteği.
        if ( function_exists( 'codela_license' ) ) {
            $lic = codela_license();
            if ( $lic && method_exists( $lic, 'can' ) ) {
                return (bool) $lic->can( $slug );
            }
        }

        // Free / starter modüller her zaman aktifleştirilebilir.
        return in_array( $type, [ 'starter', 'free', 'dev' ], true );
    }

    /**
     * List of active module slugs (raw, from DB).
     */
    public function active_slugs(): array {
        $active = get_option( 'codela_active_modules', [] );
        if ( ! is_array( $active ) ) {
            $active = [];
        }
        return array_values( array_unique( array_map( 'sanitize_key', $active ) ) );
    }

    /**
     * Activate a module (persists to DB).
     */
    public function activate( string $slug ): bool {
        $slug = sanitize_key( $slug );
        $mod  = $this->get( $slug );
        if ( ! $mod ) {
            return false;
        }
        $active = $this->active_slugs();
        if ( ! in_array( $slug, $active, true ) ) {
            $active[] = $slug;
        }
        // Disabled: do NOT automatically activate children when a parent is activated.
        // The user specifically requested that sub-modules remain disabled by default.
        update_option( 'codela_active_modules', array_values( array_unique( $active ) ) );
        return true;
    }

    /**
     * Deactivate a module (persists to DB).
     */
    public function deactivate( string $slug ): bool {
        $slug   = sanitize_key( $slug );
        $mod    = $this->get( $slug );
        $remove = [ $slug ];
        // Group: deactivate children too
        if ( $mod && ! empty( $mod['group'] ) && ! empty( $mod['children'] ) ) {
            foreach ( (array) $mod['children'] as $child ) {
                $remove[] = sanitize_key( $child );
            }
        }
        $active = array_values( array_filter(
            $this->active_slugs(),
            fn( $s ) => ! in_array( $s, $remove, true )
        ) );
        update_option( 'codela_active_modules', $active );
        return true;
    }

    /**
     * Set the full active modules list (replaces existing).
     */
    public function set_active( array $slugs ): void {
        $slugs = array_values( array_unique( array_map( 'sanitize_key', $slugs ) ) );
        update_option( 'codela_active_modules', $slugs );
    }

    /**
     * Flush the in-memory module cache (useful after plugin updates).
     */
    public function flush(): void {
        $this->modules = [];
        $this->scanned = false;
    }

    // ── Internal scanning ─────────────────────────────────────────────────

    private function maybe_scan(): void {
        if ( $this->scanned ) {
            return;
        }
        $this->scanned = true;
        $this->modules = $this->scan_filesystem();
    }

    private function scan_filesystem(): array {
        $result      = [];

        foreach ( $this->module_roots() as $root ) {
            $modules_dir = trailingslashit( (string) ( $root['dir'] ?? '' ) );
            $modules_url = trailingslashit( (string) ( $root['url'] ?? '' ) );

            if ( ! $modules_dir || ! is_dir( $modules_dir ) ) {
                continue;
            }

            foreach ( scandir( $modules_dir ) as $slug ) {
                if ( $slug === '.' || $slug === '..' ) {
                    continue;
                }
                $path = $modules_dir . $slug;
                if ( ! is_dir( $path ) ) {
                    continue;
                }
                $meta_file = trailingslashit( $path ) . 'module.php';
                if ( ! file_exists( $meta_file ) ) {
                    continue;
                }
                $meta = include $meta_file;
                if ( ! is_array( $meta ) ) {
                    continue;
                }
                if ( ! $this->module_entry_is_loadable( $path, $meta ) ) {
                    continue;
                }
                $slug = sanitize_key( $slug );
                // Module roots are ordered by ownership priority. Keep the first
                // loadable slug so an older companion package cannot shadow the
                // shared runtime supplied by the current free package.
                if ( ! isset( $result[ $slug ] ) ) {
                    $meta['base_dir'] = trailingslashit( $path );
                    $meta['base_url'] = $modules_url !== '' ? trailingslashit( $modules_url . $slug ) : null;
                    $result[ $slug ]  = $this->normalize_meta( $slug, $meta );
                } elseif ( ! empty( $meta['group'] ) && ! empty( $result[ $slug ]['group'] ) ) {
                    $result[ $slug ]['children'] = array_values(
                        array_unique(
                            array_merge(
                                (array) ( $result[ $slug ]['children'] ?? [] ),
                                (array) ( $meta['children'] ?? [] )
                            )
                        )
                    );
                }

                if ( ! empty( $meta['group'] ) ) {
                    foreach ( scandir( $path ) as $child_slug ) {
                        if ( $child_slug === '.' || $child_slug === '..' || $child_slug === 'views' ) {
                            continue;
                        }
                        $child_path = trailingslashit( $path ) . $child_slug;
                        if ( ! is_dir( $child_path ) ) {
                            continue;
                        }
                        $child_meta_file = trailingslashit( $child_path ) . 'module.php';
                        if ( ! file_exists( $child_meta_file ) ) {
                            continue;
                        }
                        $child_meta = include $child_meta_file;
                        if ( ! is_array( $child_meta ) ) {
                            continue;
                        }
                        if ( ! $this->module_entry_is_loadable( $child_path, $child_meta ) ) {
                            continue;
                        }
                        $child_slug = sanitize_key( $child_slug );
                        if ( isset( $result[ $child_slug ] ) ) {
                            continue;
                        }
                        $child_meta['base_dir'] = trailingslashit( $child_path );
                        $child_meta['base_url'] = $modules_url !== '' ? trailingslashit( $modules_url . $slug . '/' . $child_slug ) : null;
                        $result[ $child_slug ] = $this->normalize_meta( $child_slug, $child_meta );
                    }
                }
            }

            $dev_dir = trailingslashit( $modules_dir ) . '_dev_disabled';
            if ( is_dir( $dev_dir ) ) {
                foreach ( scandir( $dev_dir ) as $dev_slug ) {
                    if ( $dev_slug === '.' || $dev_slug === '..' ) {
                        continue;
                    }
                    $dev_path = trailingslashit( $dev_dir ) . $dev_slug;
                    if ( ! is_dir( $dev_path ) ) {
                        continue;
                    }
                    $dev_meta_file = trailingslashit( $dev_path ) . 'module.php';
                    if ( ! file_exists( $dev_meta_file ) ) {
                        continue;
                    }
                    $dev_meta = include $dev_meta_file;
                    if ( ! is_array( $dev_meta ) ) {
                        continue;
                    }
                    $dev_slug = sanitize_key( $dev_slug );
                    if ( isset( $result[ $dev_slug ] ) ) {
                        continue;
                    }
                    $dev_meta['dev_disabled'] = true;
                    $dev_meta['type']         = 'dev';
                    $dev_meta['base_url']     = $modules_url !== '' ? trailingslashit( $modules_url . '_dev_disabled/' . $dev_slug ) : null;
                    $result[ $dev_slug ]      = $this->normalize_meta( $dev_slug, $dev_meta );
                }
            }
        }

        return $this->prune_unavailable_groups( $result );
    }

    private function module_entry_is_loadable( string $path, array $meta ): bool {
        $class = trim( (string) ( $meta['class'] ?? '' ) );
        if ( '' === $class ) {
            return true;
        }

        return file_exists( trailingslashit( $path ) . 'class-module.php' );
    }

    private function prune_unavailable_groups( array $modules ): array {
        foreach ( $modules as $slug => $meta ) {
            if ( empty( $meta['group'] ) ) {
                continue;
            }

            $children = [];
            foreach ( (array) ( $meta['children'] ?? [] ) as $child_slug ) {
                $child_slug = sanitize_key( (string) $child_slug );
                if ( isset( $modules[ $child_slug ] ) ) {
                    $children[] = $child_slug;
                }
            }

            $modules[ $slug ]['children'] = $children;

            if ( empty( $children ) && empty( $meta['class'] ) && empty( $meta['page'] ) ) {
                unset( $modules[ $slug ] );
            }
        }

        return $modules;
    }

    private function module_roots(): array {
        $roots = [
            [
                'dir' => CODELA_PLUGIN_DIR . 'modules/',
                'url' => CODELA_PLUGIN_URL . 'modules/',
            ],
        ];

        $filtered = apply_filters( 'codela_module_roots', $roots );
        if ( ! is_array( $filtered ) ) {
            return $roots;
        }

        $normalized = [];
        foreach ( $filtered as $root ) {
            if ( ! is_array( $root ) || empty( $root['dir'] ) ) {
                continue;
            }
            $normalized[] = [
                'dir' => trailingslashit( (string) $root['dir'] ),
                'url' => empty( $root['url'] ) ? '' : trailingslashit( (string) $root['url'] ),
            ];
        }

        return ! empty( $normalized ) ? $normalized : $roots;
    }

    /**
     * Merge module.php meta with safe defaults.
     * 'region' field is intentionally absent — locale data packs handle
     * locale-specific data; modules are region-agnostic.
     */
    private function normalize_meta( string $slug, array $meta ): array {
        // Back-compat: 'description' alias for 'desc'.
        if ( empty( $meta['desc'] ) && ! empty( $meta['description'] ) ) {
            $meta['desc'] = $meta['description'];
        }

        $meta = array_merge(
            [
                'name'         => ucfirst( $slug ),
                'desc'         => '',
                'icon'         => 'shield',
                'type'         => 'starter',
                'price_url'    => null,
                'class'        => null,
                'page'         => null,
                'category'     => 'genel',
                'woocommerce'  => false,
                'version'      => null,
                'dev_disabled' => false,
                'parent'       => null,
                'group'        => false,
                'children'     => [],
                'base_dir'     => null,
                'base_url'     => null,
            ],
            $meta
        );

        return $meta;
    }
}
