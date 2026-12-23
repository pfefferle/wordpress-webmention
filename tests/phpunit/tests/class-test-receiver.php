<?php
/**
 * Test Receiver class.
 *
 * @package Webmention
 */

use Webmention\Receiver;
use Webmention\Response;

/**
 * Test Receiver class.
 */
class Test_Receiver extends WP_UnitTestCase {
	/**
	 * Source URL of the incoming Webmention.
	 *
	 * @var string
	 */
	const SOURCE = 'https://example.org/deleted-post/';

	/**
	 * Test post.
	 *
	 * @var WP_Post
	 */
	private $post;

	/**
	 * Set up test.
	 */
	public function set_up() {
		parent::set_up();

		$this->post = self::factory()->post->create_and_get();
	}

	/**
	 * Build a mocked HTTP response.
	 *
	 * @param int    $code    HTTP status code.
	 * @param string $message HTTP status message.
	 * @param string $body    Optional. The HTML document.
	 *
	 * @return array The mocked `wp_remote_get()` return value.
	 */
	private function http_response( $code, $message, $body = '' ) {
		return array(
			'headers'  => array( 'content-type' => 'text/html; charset=utf-8' ),
			'response' => array(
				'code'    => $code,
				'message' => $message,
			),
			'body'     => $body,
		);
	}

	/**
	 * Make every outgoing HTTP request return the given status code.
	 *
	 * @param int    $code    HTTP status code.
	 * @param string $message HTTP status message.
	 * @param string $body    Optional. The HTML document.
	 */
	private function mock_http_status( $code, $message, $body = '' ) {
		add_filter(
			'pre_http_request',
			function () use ( $code, $message, $body ) {
				return $this->http_response( $code, $message, $body );
			}
		);
	}

	/**
	 * Create a Webmention comment for the test post.
	 *
	 * @param array $args Optional. Comment data to add or override.
	 *
	 * @return int The comment ID.
	 */
	private function create_webmention_comment( $args = array() ) {
		return self::factory()->comment->create(
			array_replace_recursive(
				array(
					'comment_post_ID' => $this->post->ID,
					'comment_type'    => WEBMENTION_COMMENT_TYPE,
					'comment_meta'    => array(
						'protocol'              => 'webmention',
						'webmention_source_url' => self::SOURCE,
					),
				),
				$args
			)
		);
	}

	/**
	 * Get the comment parent the receiver sets for a target URL.
	 *
	 * @param string $target Target URL.
	 *
	 * @return int|string The comment parent.
	 */
	private function get_comment_parent_for_target( $target ) {
		$parent = null;

		add_filter(
			'webmention_comment_data',
			function ( $commentdata ) use ( &$parent ) {
				$parent = $commentdata['comment_parent'];
				// Stop processing, only the parsed comment data is needed.
				return new WP_Error( 'test_stop' );
			},
			0
		);

		$request = new WP_REST_Request( 'POST', '/webmention/1.0/endpoint' );
		$request->set_param( 'source', self::SOURCE );
		$request->set_param( 'target', $target );
		Receiver::post( $request );

		return $parent;
	}

	/**
	 * Test that a reply to a replytocom URL is threaded below that comment.
	 */
	public function test_replytocom_target_sets_comment_parent() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $this->post->ID ) );

		$parent = $this->get_comment_parent_for_target( add_query_arg( 'replytocom', $comment_id, get_permalink( $this->post ) ) );

		$this->assertEquals( $comment_id, $parent );
	}

	/**
	 * Test that a reply to a c URL is threaded below that comment.
	 */
	public function test_c_target_sets_comment_parent() {
		$comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $this->post->ID ) );

		$parent = $this->get_comment_parent_for_target( add_query_arg( 'c', $comment_id, get_permalink( $this->post ) ) );

		$this->assertEquals( $comment_id, $parent );
	}

	/**
	 * Comments that are not used as parent, for both query arguments.
	 *
	 * @return array[]
	 */
	public function data_parents() {
		$data = array();

		foreach ( array( 'replytocom', 'c' ) as $key ) {
			$data[ 'unapproved ' . $key ] = array( $key, array( 'comment_approved' => '0' ), false );
			$data[ 'note ' . $key ]       = array( $key, array( 'comment_type' => 'note' ), false );
			$data[ 'other post ' . $key ] = array( $key, array(), true );
		}

		return $data;
	}

	/**
	 * Test that only a public comment of the target post is used as parent.
	 *
	 * @dataProvider data_parents
	 *
	 * @param string  $key        The query argument.
	 * @param array   $comment    Comment arguments.
	 * @param boolean $other_post Whether the comment belongs to another post.
	 */
	public function test_target_needs_public_parent_of_same_post( $key, $comment, $other_post ) {
		$comment['comment_post_ID'] = $other_post ? self::factory()->post->create() : $this->post->ID;

		$comment_id = self::factory()->comment->create( $comment );

		$this->assertEmpty( $this->get_comment_parent_for_target( add_query_arg( $key, $comment_id, get_permalink( $this->post ) ) ) );
	}

	/**
	 * Test that the parent is checked again when the Webmention is processed.
	 */
	public function test_process_needs_public_parent() {
		$parents = array();

		add_filter(
			'webmention_comment_data',
			function ( $commentdata ) use ( &$parents ) {
				$parents[] = $commentdata['comment_parent'];
				// Stop processing, only the comment data is needed.
				return new WP_Error( 'test_stop' );
			},
			0
		);

		$public = self::factory()->comment->create( array( 'comment_post_ID' => $this->post->ID ) );
		$hidden = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post->ID,
				'comment_approved' => '0',
			)
		);

		Receiver::process( array( 'comment_parent' => $public ) );
		Receiver::process( array( 'comment_parent' => $hidden ) );

		$this->assertSame( array( $public, '' ), $parents );
	}

	/**
	 * Test that a target that is not public is not a valid target.
	 */
	public function test_target_needs_public_post() {
		add_filter(
			'pre_http_request',
			function () {
				return new WP_Error( 'test_stop' );
			}
		);

		$posts = array(
			'draft'    => array( 'post_status' => 'draft' ),
			'pending'  => array( 'post_status' => 'pending' ),
			'private'  => array( 'post_status' => 'private' ),
			'trash'    => array( 'post_status' => 'trash' ),
			'password' => array( 'post_password' => 'secret' ),
		);

		foreach ( $posts as $status => $post ) {
			$post_id = self::factory()->post->create( $post );

			$request = new WP_REST_Request( 'POST', '/webmention/1.0/endpoint' );
			$request->set_param( 'source', self::SOURCE );
			$request->set_param( 'target', add_query_arg( 'p', $post_id, home_url( '/' ) ) );

			$result = Receiver::post( $request );

			$this->assertWPError( $result, $status );
			$this->assertSame( 'target_not_valid', $result->get_error_code(), $status );
		}
	}

	/**
	 * Send a Webmention for the test post.
	 *
	 * @return WP_REST_Response|WP_Error The result of the request.
	 */
	private function receive_webmention() {
		$request = new WP_REST_Request( 'POST', '/webmention/1.0/endpoint' );
		$request->set_param( 'source', self::SOURCE );
		$request->set_param( 'target', get_permalink( $this->post ) );

		return Receiver::post( $request );
	}

	/**
	 * HTTP status codes that signal a removed source and the error codes they map to.
	 *
	 * @return array[]
	 */
	public function data_gone_status_codes() {
		return array(
			'not found'             => array( 404, 'Not Found', 'resource_not_found' ),
			'gone'                  => array( 410, 'Gone', 'resource_deleted' ),
			'unavailable for legal' => array( 451, 'Unavailable For Legal Reasons', 'resource_removed' ),
		);
	}

	/**
	 * A removed source has to produce an error code `Receiver::delete()` acts on.
	 *
	 * @dataProvider data_gone_status_codes
	 *
	 * @param int    $status   HTTP status code.
	 * @param string $message  HTTP status message.
	 * @param string $expected Expected `WP_Error` code.
	 */
	public function test_get_error_maps_status_to_error_code( $status, $message, $expected ) {
		$response = new Response( self::SOURCE, $this->http_response( $status, $message ) );
		$error    = $response->get_error();

		$this->assertInstanceOf( 'WP_Error', $error );
		$this->assertSame( $expected, $error->get_error_code() );
		$this->assertSame( $status, $error->get_error_data()['status'] );
	}

	/**
	 * Other HTTP errors stay generic.
	 */
	public function test_get_error_keeps_generic_code_for_other_errors() {
		$response = new Response( self::SOURCE, $this->http_response( 500, 'Internal Server Error' ) );

		$this->assertSame( 'http_error', $response->get_error()->get_error_code() );
	}

	/**
	 * A Webmention for a source that is gone removes the stored comment.
	 *
	 * @dataProvider data_gone_status_codes
	 *
	 * @param int    $status  HTTP status code.
	 * @param string $message HTTP status message.
	 */
	public function test_gone_source_deletes_comment( $status, $message ) {
		$comment_id = $this->create_webmention_comment();

		$this->mock_http_status( $status, $message );

		$this->receive_webmention();

		$comment = get_comment( $comment_id );

		$this->assertTrue(
			null === $comment || 'trash' === $comment->comment_approved,
			'The comment should have been deleted or trashed.'
		);
	}

	/**
	 * A source that is only temporarily broken keeps the stored comment.
	 */
	public function test_server_error_keeps_comment() {
		$comment_id = $this->create_webmention_comment();

		$this->mock_http_status( 500, 'Internal Server Error' );

		$this->receive_webmention();

		$comment = get_comment( $comment_id );

		$this->assertNotNull( $comment );
		$this->assertNotSame( 'trash', $comment->comment_approved );
	}

	/**
	 * Build a source page that links to the test post.
	 *
	 * @param string $author Optional. Author markup to add to the page.
	 *
	 * @return string The HTML document.
	 */
	private function source_page( $author = '' ) {
		return sprintf(
			'<html><head><title>A page</title></head><body><div class="h-entry">%s<a class="u-mention-of" href="%s">a link</a></div></body></html>',
			$author,
			get_permalink( $this->post )
		);
	}

	/**
	 * The comment data the receiver builds before the source is parsed.
	 *
	 * @return array The comment data.
	 */
	private function commentdata() {
		return array(
			'source'             => self::SOURCE,
			'target'             => get_permalink( $this->post ),
			'comment_author_url' => self::SOURCE,
		);
	}

	/**
	 * A source without author data uses the source URL as author URL.
	 */
	public function test_source_without_author_uses_source_url() {
		$this->mock_http_status( 200, 'OK', $this->source_page() );

		$commentdata = Receiver::default_commentdata( $this->commentdata() );

		$this->assertSame( self::SOURCE, $commentdata['comment_author_url'] );
	}

	/**
	 * An author URL on the source page replaces the source URL.
	 */
	public function test_source_author_url_replaces_source_url() {
		$this->mock_http_status(
			200,
			'OK',
			$this->source_page( '<a class="p-author h-card" href="https://example.org/author/">Jane</a>' )
		);

		$commentdata = Receiver::default_commentdata( $this->commentdata() );

		$this->assertSame( 'https://example.org/author/', $commentdata['comment_author_url'] );
	}

	/**
	 * Refreshing a Webmention whose source has no author data does not empty the author URL.
	 */
	public function test_refresh_keeps_author_url() {
		$comment_id = $this->create_webmention_comment(
			array(
				'comment_author_url' => self::SOURCE,
				'comment_meta'       => array( 'webmention_target_url' => get_permalink( $this->post ) ),
			)
		);

		$this->mock_http_status( 200, 'OK', $this->source_page() );

		webmention_refresh( $comment_id );

		$this->assertSame( self::SOURCE, get_comment( $comment_id )->comment_author_url );
	}
}
