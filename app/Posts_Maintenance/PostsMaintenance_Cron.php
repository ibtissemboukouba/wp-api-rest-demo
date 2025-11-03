<?php
namespace WPMUDEV\PluginTest\App\Posts_Maintenance;

use WPMUDEV\PluginTest\Base;

defined('WPINC') || die;

class PostsMaintenance_Cron extends Base {
    private $daily_hook = 'wpmudev_daily_scan_event';

    public function init() {
        add_action($this->daily_hook, [$this, 'daily_scan']);
        add_filter('cron_schedules', [$this, 'add_cron_intervals']);
    }

    /**
     * Scan automatique quotidien
     *
     * @param array|null $post_types
     */
    public function daily_scan($args = []) {
        $post_types = !empty($args['post_types']) ? (array) $args['post_types'] : ['post', 'page'];
        $query_args = [
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ];

        $posts = get_posts($query_args);
        foreach ($posts as $post_id) {
            update_post_meta($post_id, '_wpmudev_daily_scanned', current_time('mysql'));
        }
    }

    /**
     * Add cron intervals
     */
    public function add_cron_intervals($schedules) {
        $schedules['daily'] = [
            'interval' => 24 * 60 * 60,
            'display'  => __('Daily', 'wpmudev-plugin-test'),
        ];
        return $schedules;
    }

    /**
     * Cron Activation
     */
    public function activate() {
        if (!wp_next_scheduled($this->daily_hook)) {
            wp_schedule_event(time(), 'daily', $this->daily_hook);
        }
    }

    /**
     * Cron Desactivation
     */
    public function deactivate() {
        $timestamp = wp_next_scheduled($this->daily_hook);
        if ($timestamp) {
            wp_unschedule_event($timestamp, $this->daily_hook);
        }
    }
}
