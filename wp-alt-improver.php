<?php
/**
 * Plugin Name: WP Alt Improver
 * Description: Simple plugin for improving state of alternative text for images using n8n
 * Version: 0.1.0
 * Author: Ladislav Sirový
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_Alt_Improver {

    public function __construct() {
        add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_link' ), 100 );
        add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
        add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'wp_ajax_wp_alt_improver_process', array( $this, 'ajax_process' ) );
        add_action( 'wp_ajax_wp_alt_improver_save_alt', array( $this, 'ajax_save_alt' ) );
    }

    public function add_admin_bar_link( $wp_admin_bar ) {
        if ( ! is_user_logged_in() || ! is_admin_bar_showing() ) {
            return;
        }

        // Only show on singular frontend pages where there's a queried object
        if ( is_admin() ) {
            return;
        }

        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        $post_id = get_queried_object_id();
        if ( ! $post_id ) {
            return;
        }

        $args = array(
            'id'    => 'wp-alt-improver',
            'title' => 'Alt Improver',
            'href'  => admin_url( 'admin.php?page=wp-alt-improver&post_id=' . intval( $post_id ) ),
            'meta'  => array( 'class' => 'wp-alt-improver-adminbar' ),
        );

        $wp_admin_bar->add_node( $args );
    }

    public function register_admin_page() {
        add_management_page( 'WP Alt Improver', 'WP Alt Improver', 'upload_files', 'wp-alt-improver', array( $this, 'render_admin_page' ) );
    }

    public function register_settings_page() {
        add_options_page( 'WP Alt Improver', 'WP Alt Improver', 'manage_options', 'wp-alt-improver-settings', array( $this, 'render_settings_page' ) );
    }

    public function register_settings() {
        register_setting( 'wp_alt_improver_settings', 'wai_webhook_url', array( 'type' => 'string', 'sanitize_callback' => 'esc_url_raw', 'default' => '' ) );
        register_setting( 'wp_alt_improver_settings', 'wai_webhook_token', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
        register_setting( 'wp_alt_improver_settings', 'wai_include_attached', array( 'type' => 'boolean', 'sanitize_callback' => 'absint', 'default' => 0 ) );

        add_settings_section( 'wai_main_section', 'Webhook settings', null, 'wp-alt-improver-settings' );

        add_settings_field( 'wai_webhook_url', 'Webhook URL', array( $this, 'field_webhook_url' ), 'wp-alt-improver-settings', 'wai_main_section' );
        add_settings_field( 'wai_webhook_token', 'Webhook token (optional)', array( $this, 'field_webhook_token' ), 'wp-alt-improver-settings', 'wai_main_section' );
        add_settings_field( 'wai_include_attached', 'Include attached images', array( $this, 'field_include_attached' ), 'wp-alt-improver-settings', 'wai_main_section' );
    }

    public function field_webhook_url() {
        $value = esc_url( get_option( 'wai_webhook_url', '' ) );
        printf( '<input type="url" id="wai_webhook_url" name="wai_webhook_url" value="%s" style="width:60%%" />', esc_attr( $value ) );
    }

    public function field_webhook_token() {
        $value = get_option( 'wai_webhook_token', '' );
        printf( '<input type="text" id="wai_webhook_token" name="wai_webhook_token" value="%s" style="width:40%%" />', esc_attr( $value ) );
    }

    public function field_include_attached() {
        $value = get_option( 'wai_include_attached', 0 );
        printf(
            '<label><input type="checkbox" id="wai_include_attached" name="wai_include_attached" value="1" %s /> Include images attached to the post (post_parent) as a fallback when scanning a post for images.</label>',
            checked( 1, $value, false )
        );
    }

    public function enqueue_admin_assets( $hook ) {
        // Enqueue assets for both the tools page and the plugin settings page
        if ( 'tools_page_wp-alt-improver' !== $hook && 'settings_page_wp-alt-improver-settings' !== $hook ) {
            return;
        }

        $dir = plugin_dir_url( __FILE__ );
        wp_enqueue_style( 'wp-alt-improver-style', $dir . 'assets/css/admin.css', array(), '0.1' );
        wp_enqueue_script( 'wp-alt-improver-admin', $dir . 'assets/js/admin.js', array( 'jquery' ), '0.1', true );

        wp_localize_script( 'wp-alt-improver-admin', 'WAI', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'wp_alt_improver_nonce' ),
        ) );
    }

    public function render_admin_page() {
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_die( 'Insufficient permissions' );
        }

        $post_id = isset( $_GET['post_id'] ) ? intval( $_GET['post_id'] ) : 0;

        // Link to settings page for webhook configuration
        echo '<div class="wrap"><h1>WP Alt Improver</h1>';
        echo '<p>Configure webhook URL and token on the <a href="' . esc_url( admin_url( 'options-general.php?page=wp-alt-improver-settings' ) ) . '">settings page</a>.</p>';

        if ( ! $post_id ) {
            echo '<p>No post_id provided. Please click the admin bar link from a page or pass <code>?post_id=&lt;id&gt;</code> in the URL.</p>';
            echo '</div>';
            return;
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            echo '<p>Invalid post ID.</p></div>';
            return;
        }

        echo '<h2>Media used by: ' . esc_html( get_the_title( $post ) ) . ' (ID ' . $post_id . ')</h2>';

        // Gather images from post content
        $content = $post->post_content;
        $images = array();

        if ( preg_match_all( '/<img[^>]+src="([^"]+)"[^>]*>/i', $content, $matches ) ) {
            foreach ( $matches[1] as $src ) {
                $att_id = attachment_url_to_postid( $src );
                if ( $att_id ) {
                    $images[ $att_id ] = $att_id;
                }
            }
        }

        // Include featured image
        $thumb_id = get_post_thumbnail_id( $post );
        if ( $thumb_id ) {
            $images[ $thumb_id ] = $thumb_id;
        }

        // As a fallback, optionally include attachments with post_parent === post_id
        $include_attached = get_option( 'wai_include_attached', 0 );
        if ( $include_attached ) {
            $attached = get_attached_media( 'image', $post_id );
            if ( $attached ) {
                foreach ( $attached as $a ) {
                    $images[ $a->ID ] = $a->ID;
                }
            }
        }

        if ( empty( $images ) ) {
            echo '<p>No images found in the post content or attached to this post.</p></div>';
            return;
        }

        echo '<p><button id="wai_process_all" class="button">Process all images through webhook</button></p>';

        echo '<table class="widefat fixed" cellspacing="0">';
        echo '<thead><tr><th>Thumbnail</th><th>Filename</th><th>Current ALT</th><th>Action</th></tr></thead><tbody>';

        foreach ( $images as $att_id ) {
            $url = wp_get_attachment_url( $att_id );
            $alt = get_post_meta( $att_id, '_wp_attachment_image_alt', true );
            $file = basename( get_attached_file( $att_id ) );
            $thumb = wp_get_attachment_image( $att_id, array( 80, 80 ) );

            echo '<tr data-attid="' . esc_attr( $att_id ) . '">';
            echo '<td>' . $thumb . '</td>';
            echo '<td>' . esc_html( $file ) . '<br/><small>' . esc_url( $url ) . '</small></td>';
            // Show read-only alt and an Edit button. Input + Save are hidden until Edit is clicked.
            echo '<td class="wai-alt">';
            echo '<div class="wai-alt-display">' . esc_html( $alt ) . '</div>';
            echo '<div class="wai-alt-edit" style="display:none;">';
            echo '<input type="text" class="widefat wai-alt-input" data-attid="' . esc_attr( $att_id ) . '" value="' . esc_attr( $alt ) . '" />';
            echo '</div>';
            echo '</td>';
            echo '<td>';
            echo '<button class="button wai-edit-alt" data-attid="' . esc_attr( $att_id ) . '">Edit ALT</button> ';
            echo '<button class="button wai-save-alt" data-attid="' . esc_attr( $att_id ) . '" style="display:none;">Save ALT</button> ';
            echo '<button class="button wai-cancel-alt" data-attid="' . esc_attr( $att_id ) . '" style="display:none;">Cancel</button> ';
            echo '<button class="button wai-process-btn" data-attid="' . esc_attr( $att_id ) . '">Call webhook</button>';
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table></div>';
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Insufficient permissions' );
        }

        echo '<div class="wrap"><h1>WP Alt Improver Settings</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields( 'wp_alt_improver_settings' );
        do_settings_sections( 'wp-alt-improver-settings' );
        submit_button();
        echo '</form></div>';
    }

    public function ajax_process() {
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        check_ajax_referer( 'wp_alt_improver_nonce', 'nonce' );

        $att_id = isset( $_POST['att_id'] ) ? intval( $_POST['att_id'] ) : 0;
        $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
        if ( ! $att_id ) {
            wp_send_json_error( 'Missing attachment ID', 400 );
        }

        $webhook = get_option( 'wai_webhook_url', '' );
        if ( empty( $webhook ) ) {
            wp_send_json_error( 'Webhook URL not configured', 400 );
        }

        $url = wp_get_attachment_url( $att_id );
        $alt = get_post_meta( $att_id, '_wp_attachment_image_alt', true );
        $file = basename( get_attached_file( $att_id ) );

        $payload = array(
            'attachment_id' => $att_id,
            'post_id'       => $post_id,
            'url'           => $url,
            'filename'      => $file,
            'alt'           => $alt,
        );

        $args = array(
            'body'        => wp_json_encode( $payload ),
            'headers'     => array( 'Content-Type' => 'application/json' ),
            'timeout'     => 20,
        );

        // If a webhook token is configured, send it as X-API-Key header
        $token = get_option( 'wai_webhook_token', '' );
        if ( $token ) {
            $args['headers']['X-API-Key'] = $token;
        }

        $resp = wp_remote_post( $webhook, $args );
        if ( is_wp_error( $resp ) ) {
            wp_send_json_error( $resp->get_error_message(), 400 );
        }

        $code = wp_remote_retrieve_response_code( $resp );
        $body = wp_remote_retrieve_body( $resp );

        if ( $code < 200 || $code >= 300 ) {
            wp_send_json_error( 'Webhook returned HTTP ' . $code . ': ' . $body, 400 );
        }

        $new_alt = '';
        $json = json_decode( $body, true );
        if ( is_array( $json ) && isset( $json['alt'] ) ) {
            $new_alt = sanitize_text_field( $json['alt'] );
        } else {
            // fallback: use raw body
            $new_alt = sanitize_text_field( wp_strip_all_tags( $body ) );
        }

        if ( strlen( $new_alt ) ) {
            update_post_meta( $att_id, '_wp_attachment_image_alt', $new_alt );
            wp_send_json_success( array( 'alt' => $new_alt ) );
        }

        wp_send_json_error( 'No alt text returned from webhook', 400 );
    }

    public function ajax_save_alt() {
        if ( ! current_user_can( 'upload_files' ) ) {
            wp_send_json_error( 'Insufficient permissions', 403 );
        }

        check_ajax_referer( 'wp_alt_improver_nonce', 'nonce' );

        $att_id = isset( $_POST['att_id'] ) ? intval( $_POST['att_id'] ) : 0;
        $alt_text = isset( $_POST['alt'] ) ? wp_unslash( $_POST['alt'] ) : '';

        if ( ! $att_id ) {
            wp_send_json_error( 'Missing attachment ID', 400 );
        }

        $alt_text = sanitize_text_field( $alt_text );
        update_post_meta( $att_id, '_wp_attachment_image_alt', $alt_text );

        wp_send_json_success( array( 'alt' => $alt_text ) );
    }
}

new WP_Alt_Improver();
