<?php

namespace Webmention;

class Block {
	/**
	 * Initialize the class, registering WordPress hooks.
	 */
	public static function init() {
		self::register_blocks();

		// Only hook the form block into block themes.
		\add_filter( 'hooked_block_types', array( self::class, 'hooked_block_types' ) );

		// Add editor plugin.
		\add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor_assets' ) );

		if ( \function_exists( 'wp_register_entity_fields' ) ) {
			// Post types and their REST support may be registered later on init.
			\add_action( 'init', array( self::class, 'register_entity_field_hooks' ), PHP_INT_MAX );
		}

		// Add RSVP styles inside editor iframe.
		\add_action( 'enqueue_block_assets', array( self::class, 'enqueue_block_assets' ) );
	}

	/**
	 * Register the blocks.
	 *
	 * The `webmention` stylesheet they use is registered in Webmention::register_styles().
	 */
	public static function register_blocks() {
		\register_block_type_from_metadata( WEBMENTION_PLUGIN_DIR . 'build/form' );
	}

	/**
	 * Connect Webmention fields to the supported post types and their edit forms.
	 */
	public static function register_entity_field_hooks() {
		\wp_register_script_module(
			'webmention/entity-fields',
			\plugins_url( 'assets/js/entity-fields.js', WEBMENTION_PLUGIN_FILE ),
			array(),
			version()
		);

		foreach ( self::get_entity_field_post_types() as $post_type ) {
			\add_filter( "get_entity_view_config_posttype_{$post_type}", array( self::class, 'add_webmention_form_fields' ) );
		}

		\add_action( 'wp_entity_fields_api_init', array( self::class, 'register_entity_fields' ) );
	}

	/**
	 * Get the Webmention post types that expose their meta in the REST API.
	 *
	 * @return string[] Post type names.
	 */
	private static function get_entity_field_post_types() {
		return \array_intersect(
			\get_post_types_by_support( array( 'webmentions', 'custom-fields' ) ),
			\get_post_types( array( 'show_in_rest' => true ) )
		);
	}

	/**
	 * Register the receive and send settings and their summary for DataViews and DataForm.
	 */
	public static function register_entity_fields() {
		$fields = array(
			array(
				'id'            => 'webmention_receive',
				'type'          => 'boolean',
				'label'         => \__( 'Receive Webmentions', 'webmention' ),
				'description'   => \__( 'Accept Webmentions from sites that link here.', 'webmention' ),
				'enableSorting' => false,
				'filterBy'      => false,
			),
			array(
				'id'            => 'webmention_send',
				'type'          => 'boolean',
				'label'         => \__( 'Send Webmentions', 'webmention' ),
				'description'   => \__( 'Notify the sites linked here. To skip a single link, add the nomention class to it.', 'webmention' ),
				'enableSorting' => false,
				'filterBy'      => false,
			),
			// The summary of both settings, like the Discussion field of core.
			array(
				'id'            => 'webmention_status',
				'type'          => 'text',
				'label'         => \__( 'Webmentions', 'webmention' ),
				'elements'      => array(
					array(
						'value' => 'enabled',
						'label' => \__( 'Enabled', 'webmention' ),
					),
					array(
						'value' => 'receive-only',
						'label' => \__( 'Receive only', 'webmention' ),
					),
					array(
						'value' => 'send-only',
						'label' => \__( 'Send only', 'webmention' ),
					),
					array(
						'value' => 'disabled',
						'label' => \__( 'Disabled', 'webmention' ),
					),
				),
				'enableSorting' => false,
				'filterBy'      => false,
			),
		);

		foreach ( self::get_entity_field_post_types() as $post_type ) {
			\wp_register_entity_fields( 'webmention', 'postType', $post_type, $fields, 'webmention/entity-fields' );
		}
	}

	/**
	 * Include the Webmention settings in Quick Edit and the editor inspector.
	 *
	 * @param \WP_View_Config_Data $config The entity view configuration.
	 * @return \WP_View_Config_Data The updated configuration.
	 */
	public static function add_webmention_form_fields( $config ) {
		return $config->merge(
			array(
				'form' => array(
					'fields' => array(
						array(
							'id'       => 'webmention-settings',
							'label'    => \__( 'Webmentions', 'webmention' ),
							'layout'   => array(
								'type'    => 'panel',
								'summary' => 'webmention_status',
							),
							'children' => array( 'webmention_receive', 'webmention_send' ),
						),
					),
				),
			),
			1
		);
	}

	/**
	 * Remove the form block from the hooked blocks when the classic form is used.
	 *
	 * @param string[] $hooked_block_types The hooked block types.
	 *
	 * @return string[] The filtered hooked block types.
	 */
	public static function hooked_block_types( $hooked_block_types ) {
		if ( \webmention_use_block_hooks() ) {
			return $hooked_block_types;
		}

		return \array_values( \array_diff( $hooked_block_types, array( 'webmention/form' ) ) );
	}

	/**
	 * Enqueue the block editor assets.
	 */
	public static function enqueue_editor_assets() {
		// Check for our supported post types.
		$current_screen = \get_current_screen();
		$ap_post_types  = \get_post_types_by_support( 'webmentions' );
		if ( ! $current_screen || ! \in_array( $current_screen->post_type, $ap_post_types, true ) ) {
			return;
		}

		// Enqueue the main editor plugin.
		$asset_data = include WEBMENTION_PLUGIN_DIR . 'build/editor-plugin/plugin.asset.php';
		$plugin_url = \plugins_url( 'build/editor-plugin/plugin.js', WEBMENTION_PLUGIN_FILE );
		\wp_enqueue_script( 'webmention-block-editor', $plugin_url, $asset_data['dependencies'], $asset_data['version'], true );
		if ( \has_filter( 'get_entity_view_config_posttype_' . $current_screen->post_type, array( self::class, 'add_webmention_form_fields' ) ) ) {
			\wp_add_inline_script( 'webmention-block-editor', 'window.webmentionUsesEntityFields = true;', 'before' );
		}

		// Enqueue the reaction links extension.
		self::enqueue_reaction_links_assets();

		// Enqueue the RSVP format.
		self::enqueue_rsvp_assets();
	}

	/**
	 * Enqueue the reaction links extension assets.
	 */
	public static function enqueue_reaction_links_assets() {
		$asset_file = WEBMENTION_PLUGIN_DIR . 'build/reaction-links/index.asset.php';

		if ( ! \file_exists( $asset_file ) ) {
			return;
		}

		$asset_data = include $asset_file;

		\wp_enqueue_script(
			'webmention-reaction-links',
			\plugins_url( 'build/reaction-links/index.js', WEBMENTION_PLUGIN_FILE ),
			$asset_data['dependencies'],
			$asset_data['version'],
			true
		);

		\wp_enqueue_style(
			'webmention-reaction-links',
			\plugins_url( 'build/reaction-links/index.css', WEBMENTION_PLUGIN_FILE ),
			array(),
			$asset_data['version']
		);
	}

	/**
	 * Enqueue the RSVP format assets.
	 */
	public static function enqueue_rsvp_assets() {
		$asset_file = WEBMENTION_PLUGIN_DIR . 'build/rsvp/index.asset.php';

		if ( ! \file_exists( $asset_file ) ) {
			return;
		}

		$asset_data = include $asset_file;

		\wp_enqueue_script(
			'webmention-rsvp',
			\plugins_url( 'build/rsvp/index.js', WEBMENTION_PLUGIN_FILE ),
			$asset_data['dependencies'],
			$asset_data['version'],
			true
		);

		\wp_enqueue_style(
			'webmention-rsvp',
			\plugins_url( 'build/rsvp/index.css', WEBMENTION_PLUGIN_FILE ),
			array(),
			$asset_data['version']
		);
	}

	/**
	 * Enqueue the front end stylesheet inside the block editor iframe.
	 *
	 * `data.p-rsvp` markup lives in the post content, so it is styled by the
	 * front end stylesheet rather than by an editor specific one. Loading that
	 * same stylesheet inside the iframe keeps the editor in sync with the
	 * published output and keeps the front end down to a single, dequeueable
	 * `webmention` stylesheet.
	 */
	public static function enqueue_block_assets() {
		// The front end enqueues this stylesheet where Webmention markup renders.
		if ( ! \is_admin() ) {
			return;
		}

		$current_screen = \get_current_screen();
		$post_types     = \get_post_types_by_support( 'webmentions' );

		if ( ! $current_screen || ! \in_array( $current_screen->post_type, $post_types, true ) ) {
			return;
		}

		\wp_enqueue_style(
			'webmention',
			WEBMENTION_PLUGIN_URL . 'assets/css/webmention.css',
			array(),
			version()
		);
	}
}
