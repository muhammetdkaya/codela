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
        if ( $slug === '' ) return false;
        $selected = $this->selected_slugs();
        $seen = [];
        while ( $slug !== '' ) {
            if ( isset( $seen[ $slug ] ) || ! in_array( $slug, $selected, true ) || ! $this->can_activate( $slug ) ) return false;
            $seen[ $slug ] = true;
            if ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $slug ) ) return false;
            $mod = $this->get( $slug );
 
            $slug = sanitize_key( (string) ( $mod['parent'] ?? '' ) );
        }
        return true;
    }

    public function parent_is_active( string $slug ): bool {
        $mod = $this->get( $slug );
        $parent = sanitize_key( (string) ( $mod['parent'] ?? '' ) );
        return $parent === '' || $this->is_active( $parent );
    }

    public function is_selected( string $slug ): bool {
        return in_array( sanitize_key( $slug ), $this->selected_slugs(), true );
    }

    /** Dependency availability is independent of saved switches and failsafe state.
     * A child's dependencies include its entire parent chain. Missing/cyclic
     * metadata fails closed. This check never mutates stored preferences.
     */
    public function dependencies_available( string $slug ): bool {
        $slug = sanitize_key( $slug );
        if ( '' === $slug ) return false;
        $seen = [];
        while ( '' !== $slug ) {
            if ( isset( $seen[ $slug ] ) ) return false;
            $seen[ $slug ] = true;
            $mod = $this->get( $slug );
            if ( ! $mod ) return false;
            if ( ! empty( $mod['woocommerce'] ) && ! class_exists( 'WooCommerce' ) ) return false;
            $slug = sanitize_key( (string) ( $mod['parent'] ?? '' ) );
        }
        return true;
    }

    /**
     * Can this shipped module be activated?
     */
    public function can_activate( string $slug ): bool {
        $slug = sanitize_key( $slug );
        $mod  = $this->get( $slug );
        if ( ! $mod ) {
            return false;
        }

        return empty( $mod['dev_disabled'] ) && ( $mod['type'] ?? '' ) !== 'dev' && $this->dependencies_available( $slug );
    }

    /**
     * Effective runtime state. Selected children pause while their parent is off.
     */
    public function active_slugs(): array {
        return array_values( array_filter( $this->selected_slugs(), [ $this, 'is_active' ] ) );
    }

    /** Saved switch preferences, including paused children. */
    public function selected_slugs(): array {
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
        if ( ! $this->can_activate( $slug ) ) {
            return false;
        }
        $active = $this->selected_slugs();
        if ( ! in_array( $slug, $active, true ) ) {
            $active[] = $slug;
        }
        // Disabled: do NOT automatically activate children when a parent is activated.
        // The user specifically requested that sub-modules remain disabled by default.
        update_option( 'codela_active_modules', array_values( array_unique( $active ) ) );
        return $this->is_selected( $slug );
    }

    /**
     * Deactivate a module (persists to DB).
     */
    public function deactivate( string $slug ): bool {
        $slug   = sanitize_key( $slug );
        $remove = [ $slug ];
        // A master switch pauses children; it never erases their preferences.
        $active = array_values( array_filter(
            $this->selected_slugs(),
            fn( $s ) => ! in_array( $s, $remove, true )
        ) );
        update_option( 'codela_active_modules', $active );
        return ! $this->is_selected( $slug );
    }

    /**
     * Set the full active modules list (replaces existing).
     */
    public function set_active( array $slugs ): bool {
        $slugs = array_values( array_unique( array_map( 'sanitize_key', $slugs ) ) );
        update_option( 'codela_active_modules', $slugs );
        return $this->selected_slugs() === $slugs;
    }

    /**
     * Replace only available user selections. Missing dependencies pause
     * selected modules, and cannot be selected through a submitted form.
     * Internal schema migrations may still use set_active() directly.
     */
    public function replace_available_selections( array $slugs ): bool {
        $eligible = array_filter( array_map( 'sanitize_key', $slugs ), [ $this, 'can_activate' ] );
        $preserved = array_filter( $this->selected_slugs(), function( $slug ) {
            return ! $this->dependencies_available( $slug );
        } );
        return $this->set_active( array_values( array_unique( array_merge( $eligible, $preserved ) ) ) );
    }

    /** Preserve previously running orphan children when introducing master switches. */
    public function migrate_group_selections(): void {
        if ( get_option( 'codela_module_switch_schema', 0 ) ) return;
        $selected = $this->selected_slugs();
        foreach ( $selected as $slug ) {
            $seen = [];
            while ( $slug !== '' && ! isset( $seen[ $slug ] ) ) {
                $seen[ $slug ] = true;
                $mod = $this->get( $slug );
                $slug = sanitize_key( (string) ( $mod['parent'] ?? '' ) );
                if ( $slug !== '' && $this->get( $slug ) && ! in_array( $slug, $selected, true ) ) $selected[] = $slug;
            }
        }
        if ( $this->set_active( $selected ) ) update_option( 'codela_module_switch_schema', 1, false );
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

        // A site can leave out modules that make no sense on it; they are then unknown, not merely off.
        $hidden = array_flip( array_map( 'sanitize_key', (array) apply_filters( 'codela_hidden_modules', [] ) ) );

        return $this->prune_unavailable_groups( array_diff_key( $result, $hidden ) );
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

        if ( in_array( sanitize_key( (string) $meta['type'] ), [ 'pro', 'business' ], true ) ) {
            $meta['type'] = 'starter';
        }
        $meta['price_url'] = null;
        return $meta;
    }
}
