<?php
/**
 * Test the Webmention comment edit metabox.
 *
 * @package Webmention
 */

use Webmention\Receiver;
use Webmention\Sender;
use Webmention\WP_Admin\Admin;

/**
 * Test the Webmention comment edit metabox for stored XSS regressions.
 */
class Test_Admin_Metabox extends WP_UnitTestCase {
	/**
	 * An attribute-breaking payload as supplied through parsed Webmention metadata.
	 *
	 * @var string
	 */
	const XSS_PAYLOAD = 'https://attacker.invalid/avatar.jpg" /><script>alert(1)</script><input value="';

	/**
	 * Render the comment metabox for a given comment.
	 *
	 * @param WP_Comment $comment The comment to render the metabox for.
	 *
	 * @return string The captured metabox HTML.
	 */
	private function render_metabox( $comment ) {
		$GLOBALS['comment'] = $comment;
		ob_start();
		Admin::comment_metabox( $comment );
		$output = ob_get_clean();
		unset( $GLOBALS['comment'] );

		return $output;
	}

	/**
	 * The URL meta should be sanitized with esc_url_raw before it is stored.
	 */
	public function test_url_meta_is_sanitized_on_store() {
		$comment_id = self::factory()->comment->create();

		foreach ( array( 'avatar', 'url', 'webmention_source_url', 'webmention_target_url' ) as $meta_key ) {
			add_comment_meta( $comment_id, $meta_key, self::XSS_PAYLOAD, true );
			$stored = get_comment_meta( $comment_id, $meta_key, true );

			$this->assertStringNotContainsString( '<script>', $stored, "Stored {$meta_key} must not contain a script tag." );
			$this->assertStringNotContainsString( '"', $stored, "Stored {$meta_key} must not contain a double quote." );
			$this->assertStringNotContainsString( '<', $stored, "Stored {$meta_key} must not contain an angle bracket." );
		}
	}

	/**
	 * Even a raw (pre-sanitization) value in the database must be escaped on output.
	 */
	public function test_metabox_escapes_unsanitized_meta_on_output() {
		global $wpdb;

		$comment_id = self::factory()->comment->create();
		update_comment_meta( $comment_id, 'protocol', 'webmention' );

		// Simulate a legacy row written before the sanitize callback existed by
		// inserting the raw payload directly, bypassing the sanitize callback.
		$wpdb->insert(
			$wpdb->commentmeta,
			array(
				'comment_id' => $comment_id,
				'meta_key'   => 'avatar',
				'meta_value' => self::XSS_PAYLOAD,
			)
		);
		wp_cache_delete( $comment_id, 'comment_meta' );

		// Confirm the unescaped payload really is in the database.
		$this->assertSame( self::XSS_PAYLOAD, get_comment_meta( $comment_id, 'avatar', true ) );

		$output = $this->render_metabox( get_comment( $comment_id ) );

		$this->assertStringNotContainsString( '<script>alert(1)</script>', $output, 'The metabox must not emit an unescaped script tag.' );
		$this->assertStringNotContainsString( 'value="' . self::XSS_PAYLOAD . '"', $output, 'The raw payload must not break out of the value attribute.' );
	}

	/**
	 * The post metabox shows the settings as enabled and stores them as disabled.
	 */
	public function test_post_metabox_shows_and_saves_positive_settings() {
		$post_id = self::factory()->post->create();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Both checkboxes unchecked: only the hidden fields are sent.
		$_POST = array(
			'webmention_post_nonce'      => wp_create_nonce( 'webmention_post_metabox' ),
			'webmentions_disabled'       => '1',
			'webmentions_disabled_pings' => '1',
		);
		Receiver::save_hook( $post_id );
		Sender::save_hook( $post_id );

		$this->assertNotEmpty( get_post_meta( $post_id, 'webmentions_disabled', true ) );
		$this->assertNotEmpty( get_post_meta( $post_id, 'webmentions_disabled_pings', true ) );

		// "Send Webmentions" checked again: the checkbox sends its value.
		$_POST['webmentions_disabled_pings'] = '0';
		Sender::save_hook( $post_id );

		$this->assertEmpty( get_post_meta( $post_id, 'webmentions_disabled_pings', true ) );

		$_POST = array();

		// The template is only loaded once per request, so it is rendered once here.
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		ob_start();
		Admin::post_metabox( get_post( $post_id ) );
		$output = ob_get_clean();
		unset( $GLOBALS['post'] );

		$this->assertStringContainsString( 'Receive Webmentions', $output );
		$this->assertStringContainsString( 'Send Webmentions', $output );
		$this->assertSame( 0, preg_match( '/id="webmentions_disabled"[^>]*checked/', $output ) );
		$this->assertSame( 1, preg_match( '/id="webmentions_disabled_pings"[^>]*checked/', $output ) );
	}
}
