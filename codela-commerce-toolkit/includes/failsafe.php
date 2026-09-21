<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Minimal "Snippets-style" failsafe:
 * - Tracks fatal errors that happen while a module file is being loaded
 * - Disables the offending module for subsequent requests
 *
 * Storage:
 *  - option: codela_disabled_modules (array)
 *  - option: codela_failsafe_last_notice (array) one-shot admin notice payload
 */

function codela_get_disabled_modules() {
    $disabled = get_option( 'codela_disabled_modules', [] );
    if ( ! is_array( $disabled ) ) {
        $disabled = [];
    }
    return $disabled;
}

function codela_is_module_disabled( $module_slug ) {
    $disabled = codela_get_disabled_modules();
    return isset( $disabled[ sanitize_key( $module_slug ) ] );
}

function codela_disable_module( $module_slug, array $payload = [] ) {
    $slug = sanitize_key( $module_slug );
    if ( empty( $slug ) ) {
        return false;
    }

    $disabled = codela_get_disabled_modules();

    $data = array_merge(
        [
            'time'   => time(),
            'reason' => 'fatal',
            'error'  => '',
            'file'   => '',
            'line'   => 0,
        ],
        $payload
    );

    $disabled[ $slug ] = $data;
    update_option( 'codela_disabled_modules', $disabled, false );

    // One-shot notice for admins
    update_option(
        'codela_failsafe_last_notice',
        [
            'module' => $slug,
            'time'   => $data['time'],
            'reason' => $data['reason'],
            'error'  => $data['error'],
        ],
        false
    );

    return true;
}

function codela_enable_module( $module_slug ) {
    $slug = sanitize_key( $module_slug );
    if ( empty( $slug ) ) {
        return false;
    }

    $disabled = codela_get_disabled_modules();
    if ( ! isset( $disabled[ $slug ] ) ) {
        return true;
    }

    unset( $disabled[ $slug ] );
    update_option( 'codela_disabled_modules', $disabled, false );
    return true;
}

/**
 * Guarded module include: marks the module currently being loaded.
 */
function codela_guarded_require_module( $module_slug, $file ): bool {
    $slug = sanitize_key( $module_slug );
    if ( '' === $slug ) {
        return false;
    }

    $previous = $GLOBALS['codela_loading_module'] ?? null;
    $GLOBALS['codela_loading_module'] = $slug;

    try {
        require_once $file;
    } catch ( \Throwable $error ) {
        $reason = $error instanceof \CompileError ? 'compile_error' : 'load_error';

        codela_disable_module(
            $slug,
            [
                'reason' => $reason,
                'error'  => $error->getMessage(),
                'file'   => $error->getFile(),
                'line'   => $error->getLine(),
            ]
        );

        return false;
    } finally {
        $GLOBALS['codela_loading_module'] = $previous;
    }

    return true;
}

/**
 * Registers a shutdown handler that disables the module that caused a fatal error during module loading.
 * Should be called once per request (safe to call multiple times).
 */
function codela_failsafe_bootstrap() {
    static $booted = false;
    if ( $booted ) return;
    $booted = true;

    if ( ! isset( $GLOBALS['codela_loading_module'] ) ) {
        $GLOBALS['codela_loading_module'] = null;
    }

    register_shutdown_function( function () {
        $error = error_get_last();
        if ( ! $error || empty( $error['type'] ) ) {
            return;
        }

        $fatal_types = [ E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ];
        if ( ! in_array( (int) $error['type'], $fatal_types, true ) ) {
            return;
        }

        $slug = $GLOBALS['codela_loading_module'] ?? null;
        $slug = is_string( $slug ) ? sanitize_key( $slug ) : '';

        if ( empty( $slug ) ) {
            // Fatal happened outside module-loading context; do nothing (minimal mode).
            return;
        }

        // Disable module for next requests.
        codela_disable_module( $slug, [
            'reason' => 'fatal',
            'error'  => (string) ( $error['message'] ?? '' ),
            'file'   => (string) ( $error['file'] ?? '' ),
            'line'   => (int) ( $error['line'] ?? 0 ),
        ] );
    } );
}

/**
 * Verify that a module file can be read before loading it.
 *
 * OPcache is deliberately not used as a syntax validator. Its compile helper
 * also returns false when OPcache is disabled or has not started, which is an
 * infrastructure state rather than a module error. Actual PHP load errors are
 * caught by codela_guarded_require_module().
 */
function codela_failsafe_can_load_file( string $slug, string $file ): bool {
    if ( ! is_readable( $file ) ) {
        codela_disable_module( $slug, [
            'reason' => 'unreadable',
            'error'  => 'Module file is not readable.',
        ] );
        return false;
    }

    return true;
}

/**
 * Check whether a stored compile error is the old OPcache false positive.
 *
 * The optional function prefix is present in some PHP versions/SAPIs. Keep
 * this match intentionally narrow so genuine compile failures are preserved.
 */
function codela_failsafe_is_opcache_startup_error( $payload ): bool {
    if ( ! is_array( $payload ) || 'compile_error' !== ( $payload['reason'] ?? '' ) ) {
        return false;
    }

    $message = trim( (string) ( $payload['error'] ?? '' ) );

    return 1 === preg_match(
        "/^(?:opcache_compile_file\\(\\):\\s*)?Zend OPcache has not been properly started, can't compile file$/",
        $message
    );
}

/**
 * Restore modules disabled by the OPcache false positive in older releases.
 *
 * Only the exact known error is removed. Genuine fatal, load, unreadable and
 * compile failures stay disabled. A one-time backup is retained for recovery.
 */
function codela_failsafe_recover_opcache_false_positives(): int {
    $disabled  = codela_get_disabled_modules();
    $recovered = [];

    foreach ( $disabled as $slug => $payload ) {
        if ( ! codela_failsafe_is_opcache_startup_error( $payload ) ) {
            continue;
        }

        $recovered[ $slug ] = $payload;
        unset( $disabled[ $slug ] );
    }

    if ( empty( $recovered ) ) {
        return 0;
    }

    add_option(
        'codela_failsafe_opcache_recovery_backup',
        [
            'time'    => time(),
            'modules' => $recovered,
        ],
        '',
        false
    );

    if ( ! update_option( 'codela_disabled_modules', $disabled, false ) ) {
        return 0;
    }

    $notice        = get_option( 'codela_failsafe_last_notice', [] );
    $notice_module = is_array( $notice ) ? sanitize_key( $notice['module'] ?? '' ) : '';
    $notice_error  = is_array( $notice ) ? (string) ( $notice['error'] ?? '' ) : '';

    if (
        isset( $recovered[ $notice_module ] )
        && codela_failsafe_is_opcache_startup_error(
            [
                'reason' => 'compile_error',
                'error'  => $notice_error,
            ]
        )
    ) {
        delete_option( 'codela_failsafe_last_notice' );
    }

    return count( $recovered );
}
