<?php
/**
 * Posts Maintenance Admin Page.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @package       WPMUDEV\PluginTest
 */

namespace WPMUDEV\PluginTest\App\Posts_Maintenance;

defined( 'WPINC' ) || die;

use WPMUDEV\PluginTest\Base;

class PostsMaintenance extends Base {

    /**
	 * The page title.
	 *
	 * @var string
	 */
	private $page_title;

    /**
     * Page slug.
     *
     * @var string
     */
    private $page_slug = 'wpmudev_posts_maintenance';

    /**
     * Assets version.
     *
     * @var string
     */
    private $assets_version = '';

    /**
     * Page Scripts.
     *
     * @var array
     */
    private $page_scripts = [];

    /**
	 * A unique string id to be used in markup and jsx.
	 *
	 * @var string
	 */
	private $unique_id = '';

    /**
     * Initialize the page.
     */
    public function init() {
        $this->page_title     = __( 'Posts Maintenance', 'wpmudev-plugin-test' );
        $this->assets_version = WPMUDEV_PLUGINTEST_VERSION;
        $this->unique_id      = "wpmudev_posts_maintenance_root";
        add_action( 'admin_menu', [ $this, 'register_admin_page' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
    }

    /**
     * Register admin page in WP Dashboard menu.
     */
    public function register_admin_page() {
        $page = add_menu_page(
            __( 'Posts Maintenance', 'wpmudev-plugin-test' ),
            $this->page_title,
            'manage_options',
            $this->page_slug,
            [ $this, 'render_page' ],
            'dashicons-update',
            8
        );

        add_action( 'load-' . $page, [ $this, 'prepare_assets' ] );
    }

    /**
     * Render the admin page content.
     */
    public function render_page() {
        echo '<div id="' . esc_attr( $this->unique_id ) . '" class="sui-wrap"></div>';
    }

    /**
     * Prepare scripts and styles.
     */
    public function prepare_assets() {
        $handle    = 'wpmudev_posts_maintenance';
        $src       = WPMUDEV_PLUGINTEST_ASSETS_URL . '/js/postsscan.min.js';
        $style_src = WPMUDEV_PLUGINTEST_ASSETS_URL . '/css/postsscan.min.css';

        // Get public post types
        $post_types = get_post_types(['public' => true], 'objects');
        $post_types_data = [];
        foreach ($post_types as $pt) {
            $post_types_data[] = [
                'value' => $pt->name,
                'label' => $pt->label,
            ];
        }

        $this->page_scripts[ $handle ] = [
            'src'      => $src,
            'style_src'=> $style_src,
            'deps'     => [ 'react', 'wp-element', 'wp-components', 'wp-i18n', 'wp-polyfill' ],
            'ver'      => $this->assets_version,
            'strategy' => true,
            'localize' => [
                'dom_element_id' => 'wpmudev_posts_maintenance_root',
                'restUrl'        => esc_url_raw( rest_url() ),
                'nonce'          => wp_create_nonce('wp_rest'),
                'post_types'     => $post_types_data,
            ],
        ];
    }

    /**
     * Enqueue scripts and styles.
     */
    public function enqueue_assets() {
        if ( empty( $this->page_scripts ) ) {
            return;
        }

        foreach ( $this->page_scripts as $handle => $script ) {
            wp_register_script( $handle, $script['src'], $script['deps'], $script['ver'], $script['strategy'] );

            if ( ! empty( $script['localize'] ) ) {
                wp_localize_script( $handle, 'wpmudevScanPosts', $script['localize'] );
            }

            wp_enqueue_script( $handle );

            if ( ! empty( $script['style_src'] ) ) {
                wp_enqueue_style( $handle, $script['style_src'], [], $script['ver'] );
            }
        }
    }
}
