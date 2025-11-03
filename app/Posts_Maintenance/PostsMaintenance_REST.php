<?php
namespace WPMUDEV\PluginTest\App\Posts_Maintenance;

use WP_REST_Response;
use WP_REST_Request;
use WPMUDEV\PluginTest\Base;

class PostsMaintenance_REST extends Base {
    public function init() {
        add_action('rest_api_init', [ $this, 'register_routes' ]);
    }

    public function register_routes() {
        // Manuel Scan triggered by Scan posts button
        register_rest_route('wpmudev/v1', '/posts-maintenance/scan', [
            'methods' => 'POST',
            'callback' => [$this, 'handle_scan'],
            'permission_callback' => function() { return current_user_can('manage_options'); },
            'args' => [
                'post_types' => [
                    'required' => false,
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
            ],
        ]);

        // Endpoint for progression bar
        register_rest_route('wpmudev/v1', '/posts-maintenance/progress', [
            'methods' => 'GET',
            'callback' => [$this, 'get_scan_progress'],
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * Manuel scan event
     */
    public function handle_scan(WP_REST_Request $request) {
        $post_types = $request->get_param('post_types') ?: ['post', 'page'];

        update_option('wpmudev_scan_post_types', $post_types);
        update_option('wpmudev_scan_pending', 1);

        $updated_count = 0;
        foreach ($post_types as $type) {
            $posts = get_posts([
                'post_type' => $type,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'fields' => 'ids',
            ]);

            $timestamp = current_time('mysql');

            foreach ($posts as $post_id) {
                update_post_meta($post_id, '_wpmudev_scanned', 1);
                update_post_meta($post_id, 'wpmudev_test_last_scan', $timestamp);
                $updated_count++;
            }
        }

        // Save scan data
        $scan_data = [
            'time' => current_time('mysql'),
            'count' => $updated_count,
            'types' => $post_types,
        ];
        update_option('wpmudev_last_manual_scan', $scan_data);

        return new WP_REST_Response([
            'success' => true,
            'updated' => $updated_count,
            'data' => $scan_data,
            'message' => __('Scan completed successfully', 'wpmudev-plugin-test')
        ]);
    }

    /**
     * Return the progression of scan
     */
    public function get_scan_progress() {
        $post_types = get_option('wpmudev_scan_post_types', ['post']);

        $total_posts = 0;
        $scanned_posts = 0;

        foreach ($post_types as $type) {
            $total_posts += wp_count_posts($type)->publish ?? 0;

            $scanned_posts += count(get_posts([
                'post_type'      => $type,
                'meta_key'       => '_wpmudev_scanned',
                'meta_compare'   => 'EXISTS',
                'fields'         => 'ids',
                'posts_per_page' => -1,
            ]));
        }

        return new WP_REST_Response([
            'total' => $total_posts,
            'scanned' => $scanned_posts
        ]);
    }
}
