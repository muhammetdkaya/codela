<?php
namespace Codela\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Loader {

    private $actions = [];
    private $filters = [];

    /**
     * Register an action.
     *
     * Supports 2 signatures for backward-compat:
     *   1) add_action( $hook, $component, $callback, $priority = 10, $accepted_args = 1 )
     *   2) add_action( $hook, $callable, $priority = 10, $accepted_args = 1 )
     */
    public function add_action( $hook, $component, $callback = null, $priority = 10, $accepted_args = 1 ) {
        // Signature (2): $component is actually a callable.
        if ( $callback === null ) {
            $this->actions[] = [
                'hook'          => $hook,
                'component'     => null,
                'callback'      => $component,
                'priority'      => $priority,
                'accepted_args' => $accepted_args,
            ];
            return;
        }

        $this->actions[] = compact( 'hook', 'component', 'callback', 'priority', 'accepted_args' );
    }

    /**
     * Register a filter.
     *
     * Supports 2 signatures for backward-compat:
     *   1) add_filter( $hook, $component, $callback, $priority = 10, $accepted_args = 1 )
     *   2) add_filter( $hook, $callable, $priority = 10, $accepted_args = 1 )
     */
    public function add_filter( $hook, $component, $callback = null, $priority = 10, $accepted_args = 1 ) {
        // Signature (2): $component is actually a callable.
        if ( $callback === null ) {
            $this->filters[] = [
                'hook'          => $hook,
                'component'     => null,
                'callback'      => $component,
                'priority'      => $priority,
                'accepted_args' => $accepted_args,
            ];
            return;
        }

        $this->filters[] = compact( 'hook', 'component', 'callback', 'priority', 'accepted_args' );
    }

    public function run() {
        foreach ( $this->actions as $action ) {
            $callable = ( isset( $action['component'] ) && $action['component'] !== null )
                ? [ $action['component'], $action['callback'] ]
                : $action['callback'];
            add_action(
                $action['hook'],
                $callable,
                $action['priority'],
                $action['accepted_args']
            );
        }

        foreach ( $this->filters as $filter ) {
            $callable = ( isset( $filter['component'] ) && $filter['component'] !== null )
                ? [ $filter['component'], $filter['callback'] ]
                : $filter['callback'];
            add_filter(
                $filter['hook'],
                $callable,
                $filter['priority'],
                $filter['accepted_args']
            );
        }
    }
}
