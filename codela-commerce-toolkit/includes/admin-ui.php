<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin UI helpers (Cards / Layout)
 */


if ( ! function_exists( 'codela_suite_admin_url' ) ) {
    function codela_suite_admin_url( $view = 'brain', array $args = [] ) {
        $allowed = [ 'brain', 'modules', 'settings' ];
        $view    = sanitize_key( (string) $view );
        if ( ! in_array( $view, $allowed, true ) ) {
            $view = 'brain';
        }

        $query = array_merge(
            [
                'page' => 'codela-commerce-toolkit',
                'view' => $view,
            ],
            $args
        );

        $url = add_query_arg( $query, admin_url( 'admin.php' ) );
        return function_exists( 'codela_brain_shell_rendering' ) && codela_brain_shell_rendering()
            ? codela_brain_shell_map_url( $url )
            : $url;
    }
}

if ( ! function_exists( 'codela_get_primary_admin_nav_items' ) ) {
    function codela_get_primary_admin_nav_items() {
        $items = [
            'brain' => [
                'label' => __( 'Brain', 'codela-commerce-toolkit' ),
                'icon'  => 'inbox',
            ],
            'modules' => [
                'label' => __( 'Modules', 'codela-commerce-toolkit' ),
                'icon'  => 'package',
            ],
            'settings' => [
                'label' => __( 'Settings', 'codela-commerce-toolkit' ),
                'icon'  => 'settings',
            ],
        ];

        if ( function_exists( 'codela_fix_mojibake_deep' ) ) {
            $items = codela_fix_mojibake_deep( $items );
        }

        if ( function_exists( 'codela_brain_shell_rendering' ) && codela_brain_shell_rendering() ) {
            $items = array_intersect_key( $items, [ 'brain' => true ] );
        }
        return $items;
    }
}

if ( ! function_exists( 'codela_render_admin_brand_logo' ) ) {
    function codela_render_admin_brand_logo() {
        $logo_url = defined( 'CODELA_PLUGIN_URL' )
            ? CODELA_PLUGIN_URL . 'admin/assets/images/codela-logo-header.png'
            : '';
        $logo_dark_url = defined( 'CODELA_PLUGIN_URL' )
            ? CODELA_PLUGIN_URL . 'admin/assets/images/codela-logo-header-dark.png'
            : '';
        $mark_url = defined( 'CODELA_PLUGIN_URL' )
            ? CODELA_PLUGIN_URL . 'admin/assets/images/codela-logo-mark.png'
            : '';

        echo '<a href="' . esc_url( codela_suite_admin_url( 'brain' ) ) . '" class="cdl-admin-brand" aria-label="' . esc_attr__( 'Codela Commerce Toolkit', 'codela-commerce-toolkit' ) . '">';
        if ( '' !== $logo_url ) {
            echo '<img class="cdl-admin-brand__logo" src="' . esc_url( $logo_url ) . '" alt="' . esc_attr__( 'Codela', 'codela-commerce-toolkit' ) . '" loading="eager" decoding="async">';
        }
        if ( '' !== $logo_dark_url ) {
            echo '<img class="cdl-admin-brand__logo cdl-admin-brand__logo--dark" src="' . esc_url( $logo_dark_url ) . '" alt="" aria-hidden="true" loading="eager" decoding="async">';
        }
        if ( '' !== $mark_url ) {
            echo '<img class="cdl-admin-brand__mark" src="' . esc_url( $mark_url ) . '" alt="" aria-hidden="true" loading="eager" decoding="async">';
        }
        echo '</a>';
    }
}

if ( ! function_exists( 'codela_render_primary_admin_nav' ) ) {
    function codela_render_primary_admin_nav( $active_view = 'brain' ) {
        $active_view = sanitize_key( (string) $active_view );
        $items       = codela_get_primary_admin_nav_items();

        echo '<nav class="codela-primary-nav" aria-label="' . esc_attr__( 'Primary navigation', 'codela-commerce-toolkit' ) . '">';
        foreach ( $items as $view => $item ) {
            $is_active = $view === $active_view;
            $classes   = 'codela-primary-nav__link' . ( $is_active ? ' is-active' : '' );
            echo '<a href="' . esc_url( codela_suite_admin_url( $view ) ) . '" class="' . esc_attr( $classes ) . '"' . ( $is_active ? ' aria-current="page"' : '' ) . '>';
            echo '<span class="codela-primary-nav__icon">' . ( function_exists( 'codela_render_icon' ) ? wp_kses_post( codela_render_icon( $item['icon'] ) ) : '' ) . '</span>';
            echo '<span class="codela-primary-nav__label">' . esc_html( $item['label'] ) . '</span>';
            echo '</a>';
        }
        echo '</nav>';
    }
}

if ( ! function_exists( 'codela_render_admin_toast' ) ) {
    function codela_render_admin_toast( $title, $subtitle = '', array $args = [] ) {
        $title    = (string) $title;
        $subtitle = (string) $subtitle;

        if ( '' === trim( $title ) ) {
            return;
        }

        $clean_params = [];
        if ( ! empty( $args['clean_params'] ) && is_array( $args['clean_params'] ) ) {
            $clean_params = array_values( array_filter( array_map( 'sanitize_key', $args['clean_params'] ) ) );
        }

        $class = 'cdl-toast cdl-toast--global cdl-toast--admin';
        if ( ! empty( $args['class'] ) ) {
            $class .= ' ' . sanitize_html_class( (string) $args['class'] );
        }

        echo '<div class="' . esc_attr( $class ) . '" role="status" aria-live="polite" data-codela-auto-toast="1" data-clean-params="' . esc_attr( wp_json_encode( $clean_params ) ) . '">';
        echo '<div class="cdl-toast__icon"><svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg></div>';
        echo '<div class="cdl-toast__body">';
        echo '<div class="cdl-toast__title">' . esc_html( $title ) . '</div>';
        if ( '' !== trim( $subtitle ) ) {
            echo '<div class="cdl-toast__sub">' . esc_html( $subtitle ) . '</div>';
        }
        echo '<div class="cdl-toast__progress"><div class="cdl-toast__progress-bar"></div></div>';
        echo '</div>';
        echo '<button type="button" class="cdl-toast__close" aria-label="' . esc_attr__( 'Close', 'codela-commerce-toolkit' ) . '">';
        echo '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';
        echo '</button>';
        echo '</div>';

        static $script_printed = false;
        if ( $script_printed ) {
            return;
        }
        $script_printed = true;
        ?>
        <?php codela_enqueue_inline_script( 'codela-inline-script-00ee74557d', codela_capture_output( static function() { ?>document.addEventListener('DOMContentLoaded', function() {
                document.querySelectorAll('.cdl-toast[data-codela-auto-toast]').forEach(function(toast) {
                    var closeToast = function() {
                        toast.classList.add('cdl-toast-hide');
                        setTimeout(function() {
                            if (toast && toast.parentNode) {
                                toast.parentNode.removeChild(toast);
                            }
                        }, 450);
                    };

                    var closeButton = toast.querySelector('.cdl-toast__close');
                    if (closeButton) {
                        closeButton.addEventListener('click', closeToast);
                    }

                    setTimeout(closeToast, 3000);

                    if (window.history && window.history.replaceState) {
                        try {
                            var params = JSON.parse(toast.getAttribute('data-clean-params') || '[]');
                            if (params.length) {
                                var cleanUrl = new URL(window.location.href);
                                params.forEach(function(param) {
                                    cleanUrl.searchParams.delete(param);
                                });
                                window.history.replaceState({}, document.title, cleanUrl.toString());
                            }
                        } catch (error) {}
                    }
                });
            });<?php } )  ); ?>
        <?php
    }
}

if ( ! function_exists( 'codela_collect_header_notifications' ) ) {
    /**
     * Aggregate notifications for the header bell.
     *
     * Returns: [ ['id'=>str, 'type'=>'info|warn|alert|pro', 'title'=>str, 'message'=>str, 'url'=>str, 'time'=>int(unix)] ]
     */
    function codela_collect_header_notifications() {
        $items = [];

        // 1) Pending Brain tasks. Keep the header panel granular instead of one aggregate row.
        if ( function_exists( 'codela_get_brain_tasks' ) ) {
            $brain_tasks = codela_get_brain_tasks( 20 );

            $brain_task_url = static function( array $task ): string {
                foreach ( (array) ( $task['actions'] ?? [] ) as $action ) {
                    if ( ! is_array( $action ) ) {
                        continue;
                    }

                    if ( 'open_url' !== (string) ( $action['action'] ?? '' ) ) {
                        continue;
                    }

                    $payload = is_array( $action['payload'] ?? null ) ? $action['payload'] : [];
                    $url     = (string) ( $payload['url'] ?? '' );
                    if ( '' !== $url ) {
                        return $url;
                    }
                }

                $module = sanitize_key( (string) ( $task['module'] ?? '' ) );
                if ( '' !== $module && function_exists( 'codela_get_brain_tab_url' ) ) {
                    return codela_get_brain_tab_url( $module );
                }

                return function_exists( 'codela_get_brain_tab_url' )
                    ? codela_get_brain_tab_url( 'inbox' )
                    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' );
            };

            $brain_task_type = static function( array $task ): string {
                $severity = sanitize_key( (string) ( $task['severity'] ?? '' ) );
                if ( in_array( $severity, [ 'critical', 'high', 'alert' ], true ) ) {
                    return 'alert';
                }

                if ( in_array( $severity, [ 'warning', 'warn' ], true ) ) {
                    return 'warn';
                }

                return 'info';
            };

            foreach ( (array) $brain_tasks as $task ) {
                if ( ! is_array( $task ) ) {
                    continue;
                }

                $child_tasks = is_array( $task['children'] ?? null ) ? $task['children'] : [];
                $task_rows   = ! empty( $child_tasks ) ? $child_tasks : [ $task ];

                foreach ( $task_rows as $task_row ) {
                    if ( ! is_array( $task_row ) ) {
                        continue;
                    }

                    foreach ( [ 'module', 'severity', 'actions' ] as $fallback_key ) {
                        if ( empty( $task_row[ $fallback_key ] ) && ! empty( $task[ $fallback_key ] ) ) {
                            $task_row[ $fallback_key ] = $task[ $fallback_key ];
                        }
                    }

                    $title = trim( (string) ( $task_row['title'] ?? '' ) );
                    if ( '' === $title ) {
                        continue;
                    }

                    $message = trim( (string) ( $task_row['desc'] ?? '' ) );
                    if ( '' === $message ) {
                        $message = trim( (string) ( $task_row['reason'] ?? '' ) );
                    }

                    $task_id = sanitize_key( (string) ( $task_row['id'] ?? '' ) );
                    if ( '' === $task_id ) {
                        $task_id = md5( $title . $message );
                    }

                    $items[] = [
                        'id'      => 'brain-' . $task_id,
                        'type'    => $brain_task_type( $task_row ),
                        'title'   => $title,
                        'message' => $message,
                        'url'     => $brain_task_url( $task_row ),
                        'time'    => absint( $task_row['last_seen_ts'] ?? 0 ) ?: time(),
                    ];
                }
            }
        } elseif ( function_exists( 'codela_get_brain_total_urgent_count' ) ) {
            $urgent = (int) codela_get_brain_total_urgent_count();
            if ( $urgent > 0 ) {
                $items[] = [
                    'id'      => 'brain-tasks',
                    'type'    => 'alert',
                    /* translators: %d: number of pending Codela Brain tasks. */
                    'title'   => sprintf( _n( '%d pending task', '%d pending tasks', $urgent, 'codela-commerce-toolkit' ), $urgent ),
                    'message' => __( 'Codela Brain has items waiting for your attention.', 'codela-commerce-toolkit' ),
                    'url'     => function_exists( 'codela_suite_admin_url' ) ? codela_suite_admin_url( 'brain' ) : admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' ),
                    'time'    => time(),
                ];
            }
        }

        // 3) Disabled modules (errors)
        if ( function_exists( 'codela_get_module_registry' ) && function_exists( 'codela_is_module_disabled' ) ) {
            $disabled = [];
            foreach ( codela_get_module_registry() as $slug => $mod ) {
                $slug = sanitize_key( (string) $slug );
                if ( $slug === '' || ! empty( $mod['parent'] ) ) continue;
                if ( codela_is_module_disabled( $slug ) ) $disabled[] = $slug;
            }
            if ( ! empty( $disabled ) ) {
                $registry = codela_get_module_registry();
                foreach ( $disabled as $disabled_slug ) {
                    $module = is_array( $registry[ $disabled_slug ] ?? null ) ? $registry[ $disabled_slug ] : [];
                    $title  = function_exists( 'codela_get_module_manage_label' )
                        ? codela_get_module_manage_label( $disabled_slug, $module )
                        : (string) ( $module['name'] ?? ucwords( str_replace( '-', ' ', $disabled_slug ) ) );

                    $items[] = [
                        'id'      => 'module-disabled-' . $disabled_slug,
                        'type'    => 'warn',
                        'title'   => $title,
                        'message' => __( 'Module disabled', 'codela-commerce-toolkit' ),
                        'url'     => function_exists( 'codela_suite_admin_url' ) ? codela_suite_admin_url( 'modules', [ 'module' => $disabled_slug ] ) : admin_url( 'admin.php?page=codela-commerce-toolkit&view=modules&module=' . rawurlencode( $disabled_slug ) ),
                        'time'    => time() - 1800,
                    ];
                }
            }
        }

        /**
         * Filter: allow modules to push their own header notifications.
         */
        $items = apply_filters( 'codela_header_notifications', $items );

        // Normalize
        $clean = [];
        foreach ( (array) $items as $row ) {
            if ( empty( $row['title'] ) ) continue;
            $clean[] = [
                'id'      => isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : md5( (string) $row['title'] ),
                'type'    => in_array( ( $row['type'] ?? 'info' ), [ 'info', 'warn', 'alert', 'pro' ], true ) ? $row['type'] : 'info',
                'title'   => (string) $row['title'],
                'message' => (string) ( $row['message'] ?? '' ),
                'url'     => isset( $row['url'] ) ? esc_url_raw( (string) $row['url'] ) : '',
                'time'    => isset( $row['time'] ) ? (int) $row['time'] : time(),
            ];
        }
        return $clean;
    }
}

if ( ! function_exists( 'codela_collect_header_search_index' ) ) {
    /**
     * Build a flat searchable index of plugin pages, modules, and categories.
     *
     * Returns: [ ['label'=>str, 'sub'=>str, 'url'=>str, 'icon'=>str, 'group'=>str] ]
     */
    function codela_collect_header_search_index() {
        $index = [];

        // Standalone search covers the same operational destinations as the sidebar.
        if ( function_exists( 'codela_brain_shell_rendering' ) && codela_brain_shell_rendering() ) {
            $group = __( 'Brain', 'codela-commerce-toolkit' );
            $index[] = [
                'label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
                'sub'   => '',
                'url'   => codela_get_brain_tab_url( 'inbox' ),
                'icon'  => 'inbox',
                'group' => $group,
            ];
            if ( function_exists( '\Codela\ClientPortal\admin_home' ) ) {
                $index[] = [
                    'label' => __( 'Projects', 'codela-commerce-toolkit' ),
                    'sub'   => '',
                    'url'   => codela_get_brain_tab_url( 'client-portal' ),
                    'icon'  => 'inbox',
                    'group' => $group,
                ];
            }
            foreach ( function_exists( 'codela_get_manage_modules' ) ? codela_get_manage_modules() : [] as $slug => $module ) {
                $index[] = [
                    'label' => function_exists( 'codela_get_module_manage_label' ) ? codela_get_module_manage_label( $slug, $module ) : ( $module['name'] ?? $slug ),
                    'sub'   => '',
                    'url'   => codela_get_brain_tab_url( $slug ),
                    'icon'  => $module['icon'] ?? 'box',
                    'group' => $group,
                ];
            }
            return $index;
        }

        // Main views
        $views = [
            'brain'    => [ __( 'Brain',    'codela-commerce-toolkit' ), __( 'Codela Brain dashboard', 'codela-commerce-toolkit' ), 'inbox' ],
            'modules'  => [ __( 'Modules',  'codela-commerce-toolkit' ), __( 'Activate and manage modules', 'codela-commerce-toolkit' ), 'package' ],
            'settings' => [ __( 'Settings', 'codela-commerce-toolkit' ), __( 'General settings, region, templates', 'codela-commerce-toolkit' ), 'settings' ],
        ];
        foreach ( $views as $view => $meta ) {
            $index[] = [
                'label' => $meta[0],
                'sub'   => $meta[1],
                'url'   => function_exists( 'codela_suite_admin_url' ) ? codela_suite_admin_url( $view ) : admin_url( 'admin.php?page=codela-commerce-toolkit&view=' . $view ),
                'icon'  => $meta[2],
                'group' => __( 'Pages', 'codela-commerce-toolkit' ),
            ];
        }

        // Modules
        if ( function_exists( 'codela_get_module_registry' ) ) {
            foreach ( codela_get_module_registry() as $slug => $mod ) {
                $slug = sanitize_key( (string) $slug );
                if ( $slug === '' || ! empty( $mod['parent'] ) ) continue;

                $display = function_exists( 'codela_get_module_display_meta' ) ? codela_get_module_display_meta( $slug ) : [];
                $title   = (string) ( $display['title'] ?? ( $mod['name'] ?? $slug ) );
                $desc    = (string) ( $display['subtitle'] ?? ( $mod['desc'] ?? '' ) );
                $icon    = (string) ( $display['icon'] ?? ( $mod['icon'] ?? 'box' ) );

                $index[] = [
                    'label' => $title,
                    'sub'   => $desc,
                    'url'   => function_exists( 'codela_suite_admin_url' ) ? codela_suite_admin_url( 'modules', [ 'module' => $slug ] ) : admin_url( 'admin.php?page=codela-commerce-toolkit&view=modules&module=' . $slug ),
                    'icon'  => $icon,
                    'group' => __( 'Modules', 'codela-commerce-toolkit' ),
                ];
            }
        }

        /**
         * Filter: allow modules to push extra items (settings sub-pages, etc.) into the search index.
         */
        return apply_filters( 'codela_header_search_index', $index );
    }
}

if ( ! function_exists( 'codela_render_header_actions' ) ) {
    /**
     * Render the right-side header actions: expandable search + Brain notification shortcut.
     */
    function codela_render_header_actions() {
        $search_index  = codela_collect_header_search_index();
        $badge_count   = function_exists( 'codela_get_brain_total_urgent_count' ) ? (int) codela_get_brain_total_urgent_count() : count( codela_collect_header_notifications() );
        $badge_label   = (string) $badge_count;
        $badge_class   = 'cdl-iconbtn__badge';
        if ( $badge_count >= 100 ) {
            $badge_class .= ' cdl-iconbtn__badge--large';
        } elseif ( $badge_count >= 10 ) {
            $badge_class .= ' cdl-iconbtn__badge--medium';
        }
        $brain_url      = function_exists( 'codela_suite_admin_url' ) ? codela_suite_admin_url( 'brain' ) : admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' );
        $notif_label    = $badge_count > 0
            /* translators: %d: number of unread notifications. */
            ? sprintf( _n( '%d unread notification', '%d unread notifications', $badge_count, 'codela-commerce-toolkit' ), $badge_count )
            : __( 'Notifications', 'codela-commerce-toolkit' );
        ?>
        <div class="cdl-header-actions"
             data-cdl-header-actions
             data-search-index="<?php echo esc_attr( wp_json_encode( $search_index ) ); ?>">

            <div class="cdl-header-search" data-cdl-search>
                <button type="button" class="cdl-iconbtn cdl-header-search__btn" data-cdl-search-toggle aria-label="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>" aria-haspopup="dialog" aria-expanded="false">
                    <?php if ( function_exists( 'codela_brain_shell_rendering' ) && codela_brain_shell_rendering() ) : ?><img class="cdl-agency-icon" src="<?php echo esc_url( codela_agency_icon_url( 'agency-search' ) ); ?>" alt="" width="24" height="24"><?php else : ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg><?php endif; ?>
                </button>
            </div>

            <!-- Search command-palette modal — reuses the .cdl-modal-overlay pattern -->
            <div id="cdl-search-modal" class="cdl-modal-overlay" data-cdl-search-modal>
                <div class="cdl-modal-card cdl-search-modal__card" style="max-width: 600px;" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
                    <div class="cdl-search-modal__head">
                        <svg class="cdl-search-modal__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        <input type="search" class="cdl-search-modal__input" placeholder="<?php esc_attr_e( 'Search modules, pages…', 'codela-commerce-toolkit' ); ?>" data-cdl-search-input autocomplete="off" spellcheck="false" />
                        <button type="button" class="cdl-modal-close cdl-search-modal__close" data-cdl-search-close aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        </button>
                    </div>
                    <div class="cdl-search-modal__results" data-cdl-search-results role="listbox" aria-label="<?php esc_attr_e( 'Search results', 'codela-commerce-toolkit' ); ?>"></div>
                </div>
            </div>

            <div class="cdl-header-notif">
                <a href="<?php echo esc_url( $brain_url ); ?>" class="cdl-iconbtn cdl-header-notif__btn" aria-label="<?php echo esc_attr( $notif_label ); ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    <?php if ( $badge_count > 0 ) : ?>
                        <span class="<?php echo esc_attr( $badge_class ); ?>" aria-hidden="true"><?php echo esc_html( $badge_label ); ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </div>
        <?php
    }
}

if ( ! function_exists( 'codela_render_sidebar_license_footer' ) ) {
    function codela_render_sidebar_license_footer() { ?>
        <?php
        $cdl_version = defined( 'CODELA_VERSION' ) ? CODELA_VERSION : '';
        $cdl_build   = defined( 'CODELA_BUILD' ) ? CODELA_BUILD : '';
        ?>
        <div class="cdl-sb-license cdl-sb-license--free" data-cdl-sb-license>
            <span class="cdl-sb-license__dot" aria-hidden="true"></span>
            <span class="cdl-sb-license__body">
                <span class="cdl-sb-license__title">Codela Commerce Toolkit</span>
                <span class="cdl-sb-license__meta">
                    <?php
                    /* translators: %s: plugin version. */
                    echo esc_html( sprintf( __( 'Version %s', 'codela-commerce-toolkit' ), $cdl_version ) );
                    if ( '' !== $cdl_build && $cdl_build !== 'v' . $cdl_version ) {
                        echo ' · ' . esc_html( $cdl_build );
                    }
                    ?>
                </span>
            </span>
        </div>
    <?php }
}

if ( ! function_exists( 'codela_get_module_meta' ) ) {
    function codela_get_module_meta( $slug ) {
        $slug = sanitize_key( (string) $slug );
        if ( $slug === '' || ! function_exists( 'codela_get_module_registry' ) ) {
            return [];
        }

        $modules = codela_get_module_registry();
        $module  = isset( $modules[ $slug ] ) && is_array( $modules[ $slug ] ) ? $modules[ $slug ] : [];

        if ( function_exists( 'codela_fix_mojibake_deep' ) ) {
            $module = codela_fix_mojibake_deep( $module );
        }

        return $module;
    }
}


if ( ! function_exists( 'codela_get_module_display_meta' ) ) {
    function codela_get_module_display_meta( $slug ) {
        $slug     = sanitize_key( (string) $slug );
        $module   = codela_get_module_meta( $slug );
        $fallback_title = ! empty( $module['name'] ) ? (string) $module['name'] : ucwords( str_replace( '-', ' ', $slug ) );
        $fallback_desc  = ! empty( $module['desc'] ) ? (string) $module['desc'] : '';

        $i18n = function_exists( 'codela_get_module_i18n' ) ? codela_get_module_i18n( $slug ) : [ 'name' => '', 'desc' => '' ];
        $title    = $i18n['name'] !== '' ? $i18n['name'] : $fallback_title;
        $subtitle = $i18n['desc'] !== '' ? $i18n['desc'] : $fallback_desc;
        $icon     = ! empty( $module['icon'] ) ? (string) $module['icon'] : 'box';

        if ( function_exists( 'codela_fix_mojibake_string' ) ) {
            $title    = codela_fix_mojibake_string( (string) $title );
            $subtitle = codela_fix_mojibake_string( (string) $subtitle );
        }

        return [
            'title'    => (string) $title,
            'subtitle' => (string) $subtitle,
            'icon'     => (string) $icon,
        ];
    }
}

if ( ! function_exists( 'codela_render_module_header' ) ) {
    function codela_render_module_header( $slug, array $args = [] ) {
        $display_meta = codela_get_module_display_meta( $slug );

        $title = isset( $args['title'] ) && $args['title'] !== ''
            ? (string) $args['title']
            : (string) $display_meta['title'];

        $subtitle = array_key_exists( 'subtitle', $args )
            ? (string) $args['subtitle']
            : (string) $display_meta['subtitle'];

        $icon = isset( $args['icon'] ) && $args['icon'] !== ''
            ? (string) $args['icon']
            : (string) $display_meta['icon'];

        $head_class      = trim( 'codela-mod-page-head ' . ( $args['head_class'] ?? '' ) );
        $head_style      = isset( $args['head_style'] ) ? (string) $args['head_style'] : '';
        $left_wrap_style = isset( $args['left_wrap_style'] ) ? (string) $args['left_wrap_style'] : '';
        $icon_class      = trim( 'codela-mod-page-icon ' . ( $args['icon_class'] ?? '' ) );
        $icon_style      = isset( $args['icon_style'] ) ? (string) $args['icon_style'] : '';
        $title_style     = isset( $args['title_style'] ) ? (string) $args['title_style'] : '';
        $sub_class       = trim( 'sub ' . ( $args['sub_class'] ?? '' ) );
        $sub_style       = isset( $args['sub_style'] ) ? (string) $args['sub_style'] : '';
        $actions_html    = isset( $args['actions_html'] ) ? (string) $args['actions_html'] : '';

        echo '<div class="' . esc_attr( trim( $head_class ) ) . '"';
        if ( $head_style !== '' ) {
            echo ' style="' . esc_attr( $head_style ) . '"';
        }
        echo '>';

        $left_wrap_style = trim( 'display:flex;align-items:center;gap:16px;min-width:0;' . ( $left_wrap_style !== '' ? ' ' . $left_wrap_style : '' ) );
        echo '<div class="codela-mod-page-main"';
        if ( $left_wrap_style !== '' ) {
            echo ' style="' . esc_attr( $left_wrap_style ) . '"';
        }
        echo '>';

        echo '<div class="' . esc_attr( trim( $icon_class ) ) . '"';
        if ( $icon_style !== '' ) {
            echo ' style="' . esc_attr( $icon_style ) . '"';
        }
        echo '>' . wp_kses_post( codela_render_icon( $icon ) ) . '</div>';

        echo '<div class="codela-mod-page-copy">';
        echo '<h1';
        if ( $title_style !== '' ) {
            echo ' style="' . esc_attr( $title_style ) . '"';
        }
        echo '>' . esc_html( $title ) . '</h1>';

        if ( $subtitle !== '' ) {
            echo '<span class="' . esc_attr( trim( $sub_class ) ) . '"';
            if ( $sub_style !== '' ) {
                echo ' style="' . esc_attr( $sub_style ) . '"';
            }
            echo '>' . esc_html( $subtitle ) . '</span>';
        }

        echo '</div>';
        echo '</div>';

        if ( $actions_html !== '' ) {
            echo wp_kses_post( $actions_html );
        }

        echo '</div>';
    }
}

if ( ! function_exists( 'codela_admin_card_open' ) ) {
    function codela_admin_card_open( $title, $icon = '', $sub = '', array $args = [] ) {
        $class = isset( $args['class'] ) ? (string) $args['class'] : '';
        $id    = isset( $args['id'] ) ? (string) $args['id'] : '';
        $style = isset( $args['style'] ) ? (string) $args['style'] : '';

        $attrs = '';
        if ( $id !== '' ) {
            $attrs .= ' id="' . esc_attr( $id ) . '"';
        }
        $classes = trim( 'codela-card cdl-card ' . $class );
        $attrs  .= ' class="' . esc_attr( $classes ) . '"';
        if ( $style !== '' ) {
            $attrs .= ' style="' . esc_attr( $style ) . '"';
        }

        echo '<div ' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe attribute string assembled from escaped fragments above.
        echo '  <div class="codela-card-head cdl-card-head">';
        echo '    <div class="cdl-card-head-row">';
        if ( $icon ) {
            echo '      <span class="cdl-card-icon">' . wp_kses_post( codela_render_icon( $icon ) ) . '</span>';
        }
        echo '      <h3>' . esc_html( $title ) . '</h3>';
        echo '    </div>';
        if ( $sub !== '' ) {
            echo '    <span class="sub">' . esc_html( $sub ) . '</span>';
        }
        echo '  </div>';
        echo '  <div class="codela-card-body cdl-card-body">';
    }
}

if ( ! function_exists( 'codela_admin_card_close' ) ) {
    function codela_admin_card_close() {
        echo '  </div>';
        echo '</div>';
    }
}

if ( ! function_exists( 'codela_admin_grid_open' ) ) {
    function codela_admin_grid_open( array $args = [] ) {
        $cols = $args['cols'] ?? 'minmax(0,1fr) minmax(0,1fr)';
        $gap  = $args['gap'] ?? '18px';
        $style = 'display:grid;grid-template-columns:' . $cols . ';gap:' . $gap . ';';
        if ( ! empty( $args['style'] ) ) {
            $style .= $args['style'];
        }
        echo '<div class="codela-admin-grid cdl-cols-2" style="' . esc_attr( $style ) . '">';
    }
}

if ( ! function_exists( 'codela_admin_grid_close' ) ) {
    function codela_admin_grid_close() {
        echo '</div>';
    }
}


/**
 * Form fields (field helpers) - normalized structure
 */
if ( ! function_exists( 'codela_admin_field_wrap_open' ) ) {
    function codela_admin_field_wrap_open( $name, $label = '', array $args = [] ) {
        $id    = $args['id'] ?? $name;
        $class = trim( 'codela-field cdl-field ' . ( $args['class'] ?? '' ) );
        $req   = ! empty( $args['required'] );

        echo '<div class="' . esc_attr( $class ) . '">';
        if ( $label !== '' ) {
            $label = (string) $label;
            echo '<label class="codela-field-label" for="' . esc_attr( $id ) . '">';
            echo esc_html( $label );
            if ( $req ) echo ' <span class="codela-field-required">*</span>';
            echo '</label>';
        }
    }
}

if ( ! function_exists( 'codela_admin_field_wrap_close' ) ) {
    function codela_admin_field_wrap_close( $args = [] ) {
        $help = $args['help'] ?? '';
        if ( $help !== '' ) {
            echo '<div class="codela-field-help cdl-hint">' . wp_kses_post( $help ) . '</div>';
        }
        echo '</div>';
    }
}

if ( ! function_exists( 'codela_admin_field_text' ) ) {
    function codela_admin_field_text( $name, $label, $value = '', array $args = [] ) {
        $id          = $args['id'] ?? $name;
        $placeholder = (string) ( $args['placeholder'] ?? '' );
        $type        = $args['type'] ?? 'text';
        $class       = trim( $args['input_class'] ?? '' ); 

        codela_admin_field_wrap_open( $name, $label, $args );
        echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="' . esc_attr( $class ) . '" value="' . esc_attr( (string) $value ) . '"';
        if ( $placeholder !== '' ) echo ' placeholder="' . esc_attr( $placeholder ) . '"';
        if ( ! empty( $args['min'] ) ) echo ' min="' . esc_attr( $args['min'] ) . '"';
        if ( ! empty( $args['max'] ) ) echo ' max="' . esc_attr( $args['max'] ) . '"';
        if ( ! empty( $args['step'] ) ) echo ' step="' . esc_attr( $args['step'] ) . '"';
        if ( ! empty( $args['required'] ) ) echo ' required';
        echo ' />';
        codela_admin_field_wrap_close( $args );
    }
}

if ( ! function_exists( 'codela_admin_field_textarea' ) ) {
    function codela_admin_field_textarea( $name, $label, $value = '', array $args = [] ) {
        $id          = $args['id'] ?? $name;
        $rows        = (int) ( $args['rows'] ?? 5 );
        $placeholder = (string) ( $args['placeholder'] ?? '' );
        $class       = trim( $args['input_class'] ?? 'cdl-textarea' );

        codela_admin_field_wrap_open( $name, $label, $args );
        echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="' . esc_attr( $class ) . '" rows="' . esc_attr( $rows ) . '"';
        if ( $placeholder !== '' ) echo ' placeholder="' . esc_attr( $placeholder ) . '"';
        if ( ! empty( $args['required'] ) ) echo ' required';
        echo '>' . esc_textarea( (string) $value ) . '</textarea>';
        codela_admin_field_wrap_close( $args );
    }
}

if ( ! function_exists( 'codela_admin_field_checkbox' ) ) {
    function codela_admin_field_checkbox( $name, $label, $checked = false, array $args = [] ) {
        $id    = $args['id'] ?? $name;
        $value = $args['value'] ?? '1';
        $class = trim( 'codela-field cdl-field ' . ( $args['class'] ?? '' ) );

        echo '<div class="' . esc_attr( $class ) . '">';
        echo '  <label class="codela-field-checkbox" for="' . esc_attr( $id ) . '">';
        echo '    <input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" ' . checked( (bool) $checked, true, false ) . ' />';
        echo '    <span>' . esc_html( $label ) . '</span>';
        echo '  </label>';
        $help = $args['help'] ?? '';
        if ( $help !== '' ) {
            echo '<div class="codela-field-help cdl-hint">' . wp_kses_post( $help ) . '</div>';
        }
        echo '</div>';
    }
}

if ( ! function_exists( 'codela_admin_field_toggle' ) ) {
    function codela_admin_field_toggle( $name, $label, $checked = false, array $args = [] ) {
        $id      = $args['id'] ?? $name;
        $is_on   = (bool) $checked ? ' is-on' : '';

        echo '<label class="cdl-event-row' . esc_attr( $is_on ) . '">';
        echo '<span style="font-weight:600;font-size:13px;">' . esc_html( $label ) . '</span>';
        echo '<div class="codela-switch">';
        echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $checked, true, false ) . ' />';
        echo '<span class="codela-slider"></span>';
        echo '</div>';
        echo '</label>';
        $help = $args['desc'] ?? ( $args['help'] ?? '' );
        if ( $help !== '' ) {
            echo '<div class="cdl-hint" style="padding:0 4px;">' . wp_kses_post( $help ) . '</div>';
        }
    }
}

if ( ! function_exists( 'codela_admin_field_select' ) ) {
    function codela_admin_field_select( $name, $label, $value, array $options, array $args = [] ) {
        $id    = $args['id'] ?? $name;
        $class = trim( 'codela-select ' . ( $args['input_class'] ?? '' ) );

        codela_admin_field_wrap_open( $name, $label, $args );
        echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="' . esc_attr( $class ) . '">';
        foreach ( $options as $k => $v ) {
            echo '<option value="' . esc_attr( (string) $k ) . '" ' . selected( (string) $value, (string) $k, false ) . '>' . esc_html( (string) $v ) . '</option>';
        }
        echo '</select>';
        codela_admin_field_wrap_close( $args );
    }
}

if ( ! function_exists( 'codela_admin_field_hidden' ) ) {
    function codela_admin_field_hidden( $name, $value ) {
        echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" />';
    }
}

// Settings Form Helpers

if ( ! function_exists( 'codela_settings_form_open' ) ) {
    /**
     * Open a standardized module settings form.
     * Works with the centralized save dispatcher.
     */
    function codela_settings_form_open( string $slug ): void {
        $slug = sanitize_key( $slug );
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="codela-settings-form">';
        echo '<input type="hidden" name="action" value="codela_save_module_settings">';
        echo '<input type="hidden" name="codela_module_slug" value="' . esc_attr( $slug ) . '">';
        wp_nonce_field( 'codela_save_module_settings' );
    }
}

if ( ! function_exists( 'codela_settings_form_close' ) ) {
    /**
     * Close a module settings form with a submit button.
     */
    function codela_settings_form_close( string $button_text = '' ): void {
        if ( $button_text === '' ) {
            $button_text = __( 'Save Settings', 'codela-commerce-toolkit' );
        }
        echo '<div class="cdl-form-actions">';
        echo '<button type="submit" class="cdl-btn cdl-btn-primary">' . esc_html( $button_text ) . '</button>';
        echo '</div>';
        echo '</form>';
    }
}

if ( ! function_exists( 'codela_admin_divider' ) ) {
    function codela_admin_divider(): void {
        echo '<div class="cdl-divider"></div>';
    }
}

if ( ! function_exists( 'codela_admin_alert' ) ) {
    /**
     * Render an inline alert/notice.
     * @param string $message
     * @param string $type info|success|warning|danger
     */
    function codela_admin_alert( string $message, string $type = 'info' ): void {
        $type = in_array( $type, [ 'info', 'success', 'warning', 'danger' ], true ) ? $type : 'info';
        echo '<div class="cdl-alert cdl-alert-' . esc_attr( $type ) . '">' . wp_kses_post( $message ) . '</div>';
    }
}

if ( ! function_exists( 'codela_render_pagination' ) ) {
    /**
     * Shared pagination block for Brain management views.
     * CSS is printed once with a static flag.
     *
     * @param int    $current_page Current page, one-based.
     * @param int    $total_pages  Total page count.
     * @param string $base_url     Filtreler dahil, 'paged' parametresi olmayan temel URL
     */
    function codela_render_pagination( int $current_page, int $total_pages, string $base_url ): void {
        if ( $total_pages <= 1 ) {
            return;
        }

        static $style_printed = false;
        if ( ! $style_printed ) {
            $style_printed = true;
            // cdl-pagination styles are loaded via admin.css
        }

        $prev = $current_page - 1;
        $next = $current_page + 1;

        echo '<div class="cdl-pagination">';

        if ( $prev >= 1 ) {
            echo '<a class="cdl-pager" href="' . esc_url( add_query_arg( 'paged', $prev, $base_url ) ) . '">&#8249;</a>';
        } else {
            echo '<span class="cdl-pager cdl-pager--disabled">&#8249;</span>';
        }

        $dots_printed = false;
        for ( $p = 1; $p <= $total_pages; $p++ ) {
            if ( $p === 1 || $p === $total_pages || abs( $p - $current_page ) <= 1 ) {
                $dots_printed = false;
                if ( $p === $current_page ) {
                    echo '<span class="cdl-pager cdl-pager--active">' . esc_html( $p ) . '</span>';
                } else {
                    echo '<a class="cdl-pager" href="' . esc_url( add_query_arg( 'paged', $p, $base_url ) ) . '">' . esc_html( $p ) . '</a>';
                }
            } elseif ( ! $dots_printed ) {
                echo '<span class="cdl-pager-dots">...</span>';
                $dots_printed = true;
            }
        }

        if ( $next <= $total_pages ) {
            echo '<a class="cdl-pager" href="' . esc_url( add_query_arg( 'paged', $next, $base_url ) ) . '">&#8250;</a>';
        } else {
            echo '<span class="cdl-pager cdl-pager--disabled">&#8250;</span>';
        }

        echo '<span class="cdl-pagination-info">' . esc_html( $current_page . ' / ' . $total_pages ) . '</span>';
        echo '</div>';
    }
}

if ( ! function_exists( 'codela_redirect_to_group_child' ) ) {
    /**
     * Group modules without shared settings open the settings of their first
     * active sub-module (the first sub-module when none is active yet), instead
     * of always the first one — which showed "Module disabled" when it was off.
     *
     * @param string   $parent   Parent module slug (reads its registered children).
     * @param string[] $fallback Child order used when the registry has none.
     */
    function codela_redirect_to_group_child( string $parent, array $fallback = [] ): void {
        $children = $fallback;
        if ( class_exists( '\Codela\Core\ModuleRegistry' ) ) {
            $config = \Codela\Core\ModuleRegistry::instance()->get( $parent );
            if ( ! empty( $config['children'] ) && is_array( $config['children'] ) ) {
                $children = array_values( $config['children'] );
            }
        }
        $target = (string) ( $children[0] ?? '' );
        foreach ( $children as $child ) {
            if ( function_exists( 'codela_is_module_active' ) && codela_is_module_active( (string) $child ) ) {
                $target = (string) $child;
                break;
            }
        }
        if ( '' === $target ) {
            return;
        }
        $url = function_exists( 'codela_suite_admin_url' )
            ? codela_suite_admin_url( 'settings', [ 'tab' => $target ] )
            : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $target );
        if ( wp_safe_redirect( $url ) ) {
            exit;
        }
    }
}


/** One management header, with navigation appropriate to its host. */
function codela_render_management_header( string $view = 'brain' ): void {
    $standalone = function_exists( 'codela_brain_shell_rendering' ) && codela_brain_shell_rendering();
    ?>
    <header class="cdl-compact-header<?php echo $standalone ? ' cdl-compact-header--standalone' : ''; ?>">
        <div class="cdl-compact-header__left">
            <?php if ( $standalone ) : ?>
                <a class="cdl-admin-brand cdl-workspace-brand cdl-agency-glass" href="<?php echo esc_url( codela_suite_admin_url( 'brain' ) ); ?>" aria-label="<?php esc_attr_e( 'Codela Brain', 'codela-commerce-toolkit' ); ?>">
                    <img src="<?php echo esc_url( codela_agency_icon_url( 'codela-brand-mark' ) ); ?>" width="28" height="28" alt="" decoding="async">
                </a>
            <?php else : codela_render_admin_brand_logo(); endif; ?>
        </div>
        <?php if ( ! $standalone ) : ?>
        <div class="cdl-compact-header__center"><div class="codela-primary-nav-wrap"><?php codela_render_primary_admin_nav( $view ); ?></div></div>
        <?php endif; ?>
        <div class="cdl-compact-header__right<?php echo $standalone ? ' cdl-agency-glass' : ''; ?>">
            <?php codela_render_header_actions(); ?>
            <?php if ( $standalone ) : ?>
            <details class="cdl-account-menu">
                <summary class="cdl-iconbtn" aria-label="Hesap menüsü"><?php echo codela_agency_account_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bundled static SVG. ?></summary>
                <div class="cdl-account-menu__panel">
                    <button type="button" data-cdl-appearance-toggle><?php esc_html_e( 'Light / dark appearance', 'codela-commerce-toolkit' ); ?></button>
                    <?php foreach ( codela_workspace_links( 'brain' ) as $destination ) : ?>
                        <a href="<?php echo esc_url( $destination['url'] ); ?>"><?php echo esc_html( $destination['label'] ); ?></a>
                    <?php endforeach; ?>
                    <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Çıkış yap</a>
                    <span data-cdl-appearance-status role="status"></span>
                </div>
            </details>
            <button type="button" class="cdl-sidebar-toggle" aria-label="<?php esc_attr_e( 'Menu', 'codela-commerce-toolkit' ); ?>"><img class="cdl-agency-icon" src="<?php echo esc_url( codela_agency_icon_url( 'agency-menu' ) ); ?>" alt="" width="24" height="24"></button>
            <?php endif; ?>
        </div>
    </header>
    <?php
}
