<?php
/**
 * Test Comment class.
 *
 * @package Webmention
 */

use Webmention\Comment;

/**
 * Test Comment class.
 */
class Test_Comment extends WP_UnitTestCase {
	/**
	 * Test comment ID.
	 *
	 * @var int
	 */
	private $comment_id;

	/**
	 * Path of a template that throws when included.
	 *
	 * @var string
	 */
	private $template;

	/**
	 * Set up test.
	 */
	public function set_up() {
		parent::set_up();

		$post_id          = self::factory()->post->create();
		$this->comment_id = self::factory()->comment->create( array( 'comment_post_ID' => $post_id ) );

		// Stand-in for the comment template, so including it does not end the test run.
		$this->template = get_temp_dir() . 'webmention-test-comment-template.php';
		file_put_contents( $this->template, '<?php throw new Exception( "comment-template" );' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		add_filter(
			'webmention_comment_template',
			function () {
				return $this->template;
			}
		);
		// Stand-in for the 404 template of the theme.
		$this->template_404 = get_temp_dir() . 'webmention-test-404-template.php';
		file_put_contents( $this->template_404, '<?php throw new Exception( "not-found" );' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		add_filter(
			'404_template',
			function () {
				return $this->template_404;
			}
		);
		add_filter(
			'wp_redirect',
			function ( $location ) {
				throw new Exception( 'redirect:' . $location );
			}
		);
	}

	/**
	 * Tear down test.
	 */
	public function tear_down() {
		unset( $_SERVER['HTTP_SEC_FETCH_MODE'], $_COOKIE[ 'wp-postpass_' . COOKIEHASH ] );
		wp_delete_file( $this->template );
		wp_delete_file( $this->template_404 );

		parent::tear_down();
	}

	/**
	 * Test that both comment query vars are registered.
	 */
	public function test_query_vars() {
		$this->assertContains( 'replytocom', Comment::query_var( array() ) );
		$this->assertContains( 'c', Comment::query_var( array() ) );
	}

	/**
	 * Test that parsers still get the comment template for replytocom URLs.
	 */
	public function test_replytocom_serves_comment_template() {
		$this->go_to( add_query_arg( 'replytocom', $this->comment_id, home_url( '/' ) ) );

		$this->assertSame( $this->template, Comment::comment_template_include( 'theme.php' ) );
	}

	/**
	 * Test that browsers following the reply link get the theme template.
	 */
	public function test_replytocom_keeps_theme_template_for_browsers() {
		$_SERVER['HTTP_SEC_FETCH_MODE'] = 'navigate';
		$this->go_to( add_query_arg( 'replytocom', $this->comment_id, home_url( '/' ) ) );

		$this->assertSame( 'theme.php', Comment::comment_template_include( 'theme.php' ) );
	}

	/**
	 * Test that other URLs keep their template.
	 */
	public function test_other_urls_keep_theme_template() {
		$this->go_to( home_url( '/' ) );

		$this->assertSame( 'theme.php', Comment::comment_template_include( 'theme.php' ) );
	}

	/**
	 * Test that parsers get the comment template for c URLs.
	 */
	public function test_c_serves_comment_template() {
		$this->go_to( add_query_arg( 'c', $this->comment_id, home_url( '/' ) ) );

		$this->expectExceptionMessage( 'comment-template' );
		Comment::comment_template_redirect();
	}

	/**
	 * Test that browsers are redirected to the comment for c URLs.
	 */
	public function test_c_redirects_browsers_to_comment() {
		$_SERVER['HTTP_SEC_FETCH_MODE'] = 'navigate';
		$this->go_to( add_query_arg( 'c', $this->comment_id, home_url( '/' ) ) );

		$this->expectExceptionMessage( 'redirect:' . get_comment_link( $this->comment_id ) );
		Comment::comment_template_redirect();
	}

	/**
	 * Test that requests without c are left alone.
	 */
	public function test_template_redirect_ignores_other_urls() {
		$this->go_to( home_url( '/' ) );

		$this->assertNull( Comment::comment_template_redirect() );
	}

	/**
	 * Comments that are not public: comment arguments and post arguments.
	 *
	 * @return array[]
	 */
	public function data_non_public_comments() {
		return array(
			'unapproved'              => array( array( 'comment_approved' => '0' ), array() ),
			'spam'                    => array( array( 'comment_approved' => 'spam' ), array() ),
			'trash'                   => array( array( 'comment_approved' => 'trash' ), array() ),
			'note'                    => array( array( 'comment_type' => 'note' ), array() ),
			'unknown type'            => array( array( 'comment_type' => 'unknown' ), array() ),
			'private post'            => array( array(), array( 'post_status' => 'private' ) ),
			'draft post'              => array( array(), array( 'post_status' => 'draft' ) ),
			'pending post'            => array( array(), array( 'post_status' => 'pending' ) ),
			'trashed post'            => array( array(), array( 'post_status' => 'trash' ) ),
			'password protected post' => array( array(), array( 'post_password' => 'secret' ) ),
		);
	}

	/**
	 * Create a comment on a new post.
	 *
	 * @param array $comment Comment arguments.
	 * @param array $post    Post arguments.
	 *
	 * @return int The comment ID.
	 */
	private function create_comment( $comment, $post ) {
		$comment['comment_post_ID'] = self::factory()->post->create( $post );

		return self::factory()->comment->create( $comment );
	}

	/**
	 * Assert that the c URL answers with the 404 template and ends the request.
	 */
	private function assert_c_is_not_found() {
		$message = '';

		try {
			Comment::comment_template_redirect();
		} catch ( Exception $e ) {
			$message = $e->getMessage();
		}

		$this->assertSame( 'not-found', $message );
		$this->assertTrue( is_404() );
	}

	/**
	 * Test that the c URL uses the index template if the theme has no 404 template.
	 */
	public function test_c_is_not_found_without_404_template() {
		add_filter( '404_template', '__return_empty_string' );
		add_filter(
			'index_template',
			function () {
				return $this->template_404;
			}
		);

		$this->go_to( add_query_arg( 'c', PHP_INT_MAX, home_url( '/' ) ) );

		$this->assert_c_is_not_found();
	}

	/**
	 * Test that the comment types of the ActivityPub plugin are public as well.
	 */
	public function test_activitypub_comment_types_are_public() {
		$comment_id = $this->create_comment( array( 'comment_type' => 'quote' ), array() );

		$this->assertFalse( webmention_is_comment_public( $comment_id ) );

		require_once dirname( __DIR__ ) . '/data/class-activitypub-comment.php';

		$this->assertTrue( webmention_is_comment_public( $comment_id ) );
		$this->assertFalse( webmention_is_comment_public( $this->create_comment( array( 'comment_type' => 'note' ), array() ) ) );
	}

	/**
	 * Test that approved comments of every registered type on a public post are public.
	 */
	public function test_registered_comment_types_are_public() {
		$types = array_merge( Comment::get_comment_type_names(), array( 'comment', 'pingback', 'trackback' ) );

		foreach ( $types as $type ) {
			$comment_id = $this->create_comment( array( 'comment_type' => $type ), array() );

			$this->assertTrue( webmention_is_comment_public( $comment_id ), $type );
		}
	}

	/**
	 * Test that a comment that is not public is not public.
	 *
	 * @dataProvider data_non_public_comments
	 *
	 * @param array $comment Comment arguments.
	 * @param array $post    Post arguments.
	 */
	public function test_comment_is_not_public( $comment, $post ) {
		$this->assertFalse( webmention_is_comment_public( $this->create_comment( $comment, $post ) ) );
	}

	/**
	 * Test that a missing comment and a comment without a post are not public.
	 */
	public function test_public_comment_needs_comment_and_post() {
		$GLOBALS['comment'] = get_comment( $this->comment_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertFalse( webmention_is_comment_public( null ) );
		$this->assertFalse( webmention_is_comment_public( '' ) );
		$this->assertFalse( webmention_is_comment_public( 0 ) );
		$this->assertFalse( webmention_is_comment_public( PHP_INT_MAX ) );
		$this->assertFalse( webmention_is_comment_public( self::factory()->comment->create( array( 'comment_post_ID' => 0 ) ) ) );

		// A visitor who entered the password of a post gets the same answer as everyone else.
		require_once ABSPATH . WPINC . '/class-phpass.php';

		$_COOKIE[ 'wp-postpass_' . COOKIEHASH ] = ( new PasswordHash( 8, true ) )->HashPassword( 'secret' );

		$this->assertFalse( webmention_is_comment_public( $this->create_comment( array(), array( 'post_password' => 'secret' ) ) ) );

		$GLOBALS['post'] = get_post( self::factory()->post->create() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertFalse( webmention_is_comment_public( self::factory()->comment->create( array( 'comment_post_ID' => 0 ) ) ) );
	}

	/**
	 * Test that replytocom URLs answer with a 404 for a comment that is not public.
	 *
	 * @dataProvider data_non_public_comments
	 *
	 * @param array $comment Comment arguments.
	 * @param array $post    Post arguments.
	 */
	public function test_replytocom_is_not_found( $comment, $post ) {
		$this->go_to( add_query_arg( 'replytocom', $this->create_comment( $comment, $post ), home_url( '/' ) ) );

		$this->assertNotSame( $this->template, Comment::comment_template_include( 'theme.php' ) );
		$this->assertTrue( is_404() );
	}

	/**
	 * Test that c URLs answer with a 404 for a comment that is not public.
	 *
	 * @dataProvider data_non_public_comments
	 *
	 * @param array $comment Comment arguments.
	 * @param array $post    Post arguments.
	 */
	public function test_c_is_not_found( $comment, $post ) {
		$this->go_to( add_query_arg( 'c', $this->create_comment( $comment, $post ), home_url( '/' ) ) );

		$this->assert_c_is_not_found();

		// The same with a public comment in the other query var, and the other way round.
		$this->go_to(
			add_query_arg(
				array(
					'c'          => $this->create_comment( $comment, $post ),
					'replytocom' => $this->comment_id,
				),
				home_url( '/' )
			)
		);

		$this->assert_c_is_not_found();

		$this->go_to(
			add_query_arg(
				array(
					'c'          => $this->comment_id,
					'replytocom' => $this->create_comment( $comment, $post ),
				),
				home_url( '/' )
			)
		);

		$this->assert_c_is_not_found();
	}

	/**
	 * Test that c URLs answer browsers with a 404 for a comment that is not public.
	 *
	 * @dataProvider data_non_public_comments
	 *
	 * @param array $comment Comment arguments.
	 * @param array $post    Post arguments.
	 */
	public function test_c_is_not_found_for_browsers( $comment, $post ) {
		$_SERVER['HTTP_SEC_FETCH_MODE'] = 'navigate';
		$this->go_to( add_query_arg( 'c', $this->create_comment( $comment, $post ), home_url( '/' ) ) );

		$this->assert_c_is_not_found();
	}

	/**
	 * Test that both URLs answer with a 404 for a missing comment.
	 */
	public function test_missing_comment_is_not_found() {
		$this->go_to( add_query_arg( 'replytocom', PHP_INT_MAX, home_url( '/' ) ) );
		$this->assertNotSame( $this->template, Comment::comment_template_include( 'theme.php' ) );
		$this->assertTrue( is_404() );

		$this->go_to( add_query_arg( 'c', PHP_INT_MAX, home_url( '/' ) ) );
		$this->assert_c_is_not_found();
	}

	/**
	 * Test that the comment template only links to a parent comment that is public.
	 */
	public function test_comment_template_only_links_public_parent() {
		remove_all_filters( 'webmention_comment_template' );

		$post_id = self::factory()->post->create();

		foreach ( array( '1', '0' ) as $approved ) {
			$parent_id  = self::factory()->comment->create(
				array(
					'comment_post_ID'    => $post_id,
					'comment_approved'   => $approved,
					'comment_author_url' => 'https://parent.example/' . $approved,
				)
			);
			$comment_id = self::factory()->comment->create(
				array(
					'comment_post_ID'    => $post_id,
					'comment_parent'     => $parent_id,
					'comment_author_url' => 'https://child.example/',
				)
			);

			$this->go_to( add_query_arg( 'c', $comment_id, home_url( '/' ) ) );

			ob_start();
			include WEBMENTION_PLUGIN_DIR . 'templates/comment.php';
			$output = ob_get_clean();

			$this->assertSame( '1' === $approved, str_contains( $output, 'https://parent.example/' . $approved ) );
		}
	}
	/**
	 * Test that the comment template answers with a 404 for a non-public comment,
	 * whichever query var it is read from.
	 *
	 * @dataProvider data_non_public_comments
	 *
	 * @param array $comment The comment data.
	 * @param array $post    The post data.
	 */
	public function test_comment_template_is_not_found( $comment, $post ) {
		// Without a theme template, the comment template ends with `wp_die()`.
		add_filter( '404_template', '__return_empty_string' );

		$this->go_to(
			add_query_arg(
				array(
					'c'          => $this->comment_id,
					'replytocom' => $this->create_comment( $comment, $post ),
				),
				home_url( '/' )
			)
		);

		$died = false;

		ob_start();
		try {
			include WEBMENTION_PLUGIN_DIR . 'templates/comment.php';
		} catch ( WPDieException $e ) {
			$died = true;
		}
		ob_end_clean();

		$this->assertTrue( $died );
	}

}
