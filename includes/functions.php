<?php

/**
 * Registers a Webmention comment type.
 *
 * @param string $comment_type Key for comment type.
 * @param array  $args         Arguments.
 *
 * @return Webmention\Comment_Type The registered Webmention comment type.
 */
function register_webmention_comment_type( $comment_type, $args = array() ) {
	global $webmention_comment_types;

	if ( ! is_array( $webmention_comment_types ) ) {
		$webmention_comment_types = array();
	}

	// Sanitize comment type name.
	$comment_type = sanitize_key( $comment_type );

	$comment_type_object = new \Webmention\Comment_Type( $comment_type, $args );

	$webmention_comment_types[ $comment_type ] = $comment_type_object;

	/**
	 * Fires after a Webmention comment type is registered.
	 *
	 * @param string                   $comment_type        Comment type.
	 * @param \Webmention\Comment_Type $comment_type_object Arguments used to register the comment type.
	 */
	do_action( 'registered_webmention_comment_type', $comment_type, $comment_type_object );

	return $comment_type_object;
}



/**
 * Is this a registered comment type
 *
 * @param string $slug The name of the type
 * @return boolean True if registered.
 */
function is_registered_webmention_comment_type( $slug ) {
	return \Webmention\Comment::is_registered_comment_type( $slug );
}


/**
 * Return the registered custom comment types.
 *
 * @return array The registered custom comment types
 */
function get_webmention_comment_types() {
	return \Webmention\Comment::get_comment_types();
}

/**
 * Return the registered custom comment types names plus Webmention for backcompat.
 *
 * @return array The registered custom comment type names
 */
function get_webmention_comment_type_names() {
	return \Webmention\Comment::get_comment_type_names();
}



/**
 * Return the registered custom Comment Type icon.
 *
 * @param string $type Comment Type.
 *
 * @return string The Comment Type icon.
 */
function get_webmention_comment_type_attr( $type, $attr ) {
	return \Webmention\Comment::get_comment_type_attr( $type, $attr );
}

/**
 * Return the current config for whether to separate comments from webmentions by default.
 *
 * @return boolean
 */
function separate_webmentions_from_comments() {
	return apply_filters( 'separate_webmentions_from_comments', get_option( 'webmention_separate_comment', 1 ) );
}

/**
 * A wrapper for Webmention\Sender::send_webmention.
 *
 * @since 2.4.0
 *
 * @param string $source source url.
 * @param string $target target url.
 * @return array of results including HTTP headers
 */
function send_webmention( $source, $target ) {
	return \Webmention\Sender::send_webmention( $source, $target );
}

/**
 * Return the text for a webmention form allowing customization by post_id.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function get_webmention_form_text( $post_id ) {
	$text = get_option( 'webmention_comment_form_text', '' );
	if ( empty( $text ) ) {
		$text = get_default_webmention_form_text();
	}
	return wp_kses_post( apply_filters( 'webmention_form_text', $text, $post_id ) );
}

/**
 * Return the default text for a Webmention form.
 *
 * @return string
 */
function get_default_webmention_form_text() {
	return __( 'Write a response on your own website and include a link to this post. Then submit your response’s URL here. Your response may appear here after moderation. To update or remove it, edit or delete your original post and submit the same URL again. <a href="https://indieweb.org/Webmention">Learn more about Webmentions.</a>', 'webmention' );
}

/**
 * Check the $url to see if it is on the domain allowlist.
 *
 * @param string $url URL to check.
 * @return boolean
 */
function is_webmention_source_allowed( $url ) {
	return \Webmention\Receiver::is_source_allowed( $url );
}

/**
 * Return Webmention Endpoint.
 *
 * @see https://www.w3.org/TR/webmention/#sender-discovers-receiver-webmention-endpoint
 *
 * @return string The Webmention endpoint.
 */
function get_webmention_endpoint() {
	return apply_filters( 'webmention_endpoint', get_rest_url( null, '/webmention/1.0/endpoint' ) );
}

/**
 * Return Webmention process type.
 *
 * @see https://www.w3.org/TR/webmention/#receiving-webmentions
 *
 * @return string The Webmention process type.
 */
function get_webmention_process_type() {
	return apply_filters( 'webmention_process_type', WEBMENTION_PROCESS_TYPE );
}

/**
 * Return the post_id for a URL filtered for Webmentions.
 *
 * Allows redirecting to another id to add linkbacks to the home page or archive
 * page or taxonomy page.
 *
 * @since 3.1.0
 *
 * @uses apply_filters calls "webmention_post_id" on the post_ID
 *
 * @param string $url URL.
 * @return int $id Return 0 if no post ID found or a post ID.
 */
function webmention_url_to_postid( $url ) {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	$id = wp_cache_get( base64_encode( $url ), 'webmention_url_to_postid' );

	if ( false !== $id ) {
		return apply_filters( 'webmention_post_id', \webmention_is_post_public( $id ) ? $id : 0, $url );
	}

	if ( '/' === wp_make_link_relative( trailingslashit( $url ) ) ) {
		$id = get_option( 'webmention_home_mentions' );

		return apply_filters( 'webmention_post_id', \webmention_is_post_public( $id ) ? $id : 0, $url );
	}

	$id = url_to_postid( $url );

	if ( ! $id && post_type_supports( 'attachment', 'webmentions' ) ) {
		$ext = pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION );

		if ( ! empty( $ext ) ) {
			$id = attachment_url_to_postid( $url );
		}
	}

	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	wp_cache_set( base64_encode( $url ), $id, 'webmention_url_to_postid', 300 );

	return apply_filters( 'webmention_post_id', \webmention_is_post_public( $id ) ? $id : 0, $url );
}

/**
 * Get URL from Webmention Comment.
 * Factors in canonical versus source URL.
 *
 * @param int|WP_Comment $comment Comment Object or ID.
 * @return string $url Return URL representing the URL of the webmention
 */
function get_url_from_webmention( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment ) {
		return null;
	}
	// Return the canonical URL.
	$url = get_comment_meta( $comment->comment_ID, 'url', true );
	if ( $url ) {
		return $url;
	}
	// If no canonical URL exists, return source url.
	$url = get_comment_meta( $comment->comment_ID, 'webmention_source_url', true );
	if ( $url ) {
		return $url;
	}
	// If no source URL exists, which should not happen, return author url just for backcompat.
	$url = $comment->comment_author_url;
	if ( $url ) {
		return $url;
	}
	return null;
}

/**
 * Extract the domain for a url, sans www.
 *
 * @since 3.8.9
 *
 * @param string $url URL to extract domain from.
 * @return string|string[]|null
 */
function webmention_extract_domain( $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	// strip leading www, if any.
	return preg_replace( '/^www\./', '', $host );
}

/**
 * Retrieve list of approved domains.
 *
 * @return array|mixed|string|void
 */
function get_webmention_approve_domains() {
	$allowlist = get_option( 'webmention_approve_domains' );
	$allowlist = trim( $allowlist );
	$allowlist = explode( "\n", $allowlist );

	return $allowlist;
}

/**
 * Finds a Webmention server URI based on the given URL.
 *
 * Checks the HTML for the rel="webmention" link and Webmention headers. It does
 * a check for the Webmention headers first and returns that, if available. The
 * check for the rel="webmention" has more overhead than just the header.
 * Supports backward compatability to webmention.org headers.
 *
 * @see https://www.w3.org/TR/webmention/#sender-discovers-receiver-webmention-endpoint
 *
 * @param string $url URL to ping.
 *
 * @return bool|string False on failure, string containing URI on success
 */
function webmention_discover_endpoint( $url ) {
	return \Webmention\Discovery::discover_endpoint( $url );
}

/* Backward compatibility for function available in version 5.1 and above */
if ( ! function_exists( 'is_avatar_comment_type' ) ) :
	function is_avatar_comment_type( $comment_type ) {
		/**
		 * Filters the list of allowed comment types for retrieving avatars.
		 *
		 * @since 3.0.0
		 *
		 * @param array $types An array of content types. Default only contains 'comment'.
		 */
		$allowed_comment_types = apply_filters( 'get_avatar_comment_types', array( 'comment' ) );

		return in_array( $comment_type, (array) $allowed_comment_types, true );
	}
endif;

/* Backward compatibility for function available in version 5.3 and above */
if ( ! function_exists( 'get_self_link' ) ) :
	/**
	 * Returns the link for the currently displayed feed.
	 *
	 * @since 5.3.0
	 *
	 * @return string Correct link for the atom:self element.
	 */
	function get_self_link() {
		$host = wp_parse_url( home_url() );
		return set_url_scheme( 'http://' . $host['host'] . wp_unslash( $_SERVER['REQUEST_URI'] ) );
	}
endif;


/**
 * Use DOMDocument to extract URLs from HTML content
 *
 * @param string  $content            HTML Content to extract URLs from.
 * @param boolean $support_media_urls Extract media URLs not just traditional links
 *
 * @return array URLs found in passed string or empty array if none found.
 */
function webmention_extract_urls( $content, $support_media_urls = false ) {
	$content = trim( $content );
	// If no content is provided, do not attempt to parse it for URLs.
	if ( '' === $content ) {
		return array();
	}

	$response = new \Webmention\Response();
	$response->set_body( $content );
	$doc = $response->get_dom_document( false );

	// check if we have a DOMDocument object
	if ( ! $doc instanceof DOMDocument ) {
		return array();
	}

	$xpath = new DOMXPath( $doc );

	$attributes = array(
		'cite' => array( 'blockquote', 'del', 'ins', 'q' ),
		'href' => array( 'a', 'area' ),
	);

	$media_attributes = array(
		'data'   => array( 'object' ),
		'poster' => array( 'video' ),
		'src'    => array( 'audio', 'embed', 'iframe', 'img', 'input', 'source', 'track', 'video' ),
	);

	if ( $support_media_urls ) {
		$attributes = array_merge( $attributes, $media_attributes );
	}

	/**
	 * Filters the CSS class name used to prevent sending Webmentions for a link.
	 *
	 * @param string $nomention_class The CSS class name. Default 'nomention'.
	 */
	$nomention_class = apply_filters( 'webmention_nomention_class', 'nomention' );

	$urls = array();

	foreach ( $attributes as $attribute => $elements ) {
		foreach ( $elements as $element ) {
			foreach ( $xpath->query( sprintf( '//%1$s[@%2$s]', $element, $attribute ) ) as $node ) {
				// Skip elements that have the nomention class.
				if ( $nomention_class && $node->hasAttribute( 'class' ) ) {
					$classes = preg_split( '/\s+/', $node->getAttribute( 'class' ) );
					if ( in_array( $nomention_class, $classes, true ) ) {
						continue;
					}
				}

				// Skip links marked with the experimental rel-nomention microformat.
				if ( $node->hasAttribute( 'rel' ) ) {
					$rels = preg_split( '/\s+/', strtolower( $node->getAttribute( 'rel' ) ) );
					if ( in_array( 'nomention', $rels, true ) ) {
						continue;
					}
				}

				$urls[] = $node->getAttribute( $attribute );
			}
		}
	}

	return array_filter( $urls );
}

/**
 * Returns whether this is a Webmention Comment Type
 *
 * @param int|WP_Comment $comment
 * @return array
 */
function is_webmention_comment_type( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment ) {
		return false;
	}
	$types = array( apply_filters( 'webmention_comment_type', WEBMENTION_COMMENT_TYPE ) );
	return in_array( $comment->comment_type, $types, true );
}

/**
 * Whether a comment is public.
 *
 * A public comment is approved, has a registered comment type and
 * belongs to a public post without a password.
 *
 * @param int|\WP_Comment|null $comment The comment or its ID.
 *
 * @return boolean
 */
function webmention_is_comment_public( $comment ) {
	// `get_comment()` falls back to the global comment for an empty value.
	$comment = $comment ? \get_comment( $comment ) : null;

	if ( ! $comment || '1' !== $comment->comment_approved ) {
		return false;
	}

	$type = \get_comment_type( $comment );

	// The ActivityPub plugin uses the same comment URLs for its own comment types.
	$is_activitypub_type = \method_exists( '\Activitypub\Comment', 'is_registered_comment_type' ) && \Activitypub\Comment::is_registered_comment_type( $type );

	if ( ! $is_activitypub_type && ! \is_registered_webmention_comment_type( $type ) ) {
		return false;
	}

	return \webmention_is_post_public( $comment->comment_post_ID );
}

/**
 * Whether a post is public.
 *
 * A public post is publicly viewable and has no password.
 *
 * @param int|\WP_Post|null $post The post or its ID.
 *
 * @return boolean
 */
function webmention_is_post_public( $post ) {
	// `get_post()` falls back to the global post for an empty value.
	$post = $post ? \get_post( $post ) : null;

	return $post && \is_post_publicly_viewable( $post ) && '' === $post->post_password;
}

/**
 * Returns a string indicating the comment type
 *
 * @param int|WP_Comment $comment
 * @return string
 */
function get_webmention_comment_type_string( $comment ) {
	global $webmention_comment_types;
	$comment = get_comment( $comment );
	if ( ! $comment ) {
		return false;
	}
	$type = get_comment_type( $comment );

	$name = null;

	if ( is_array( $webmention_comment_types ) && array_key_exists( $type, $webmention_comment_types ) ) {
		$name = $webmention_comment_types[ $type ]->singular;
	}
	if ( ! $name ) {
		switch ( $type ) {
			case 'comment':
				$name = _x( 'Comment', 'noun', 'default' );
				break;
			case 'pingback':
				$name = __( 'Pingback', 'default' );
				break;
			case 'trackback':
				$name = __( 'Trackback', 'default' );
				break;
			case 'webmention':
				$name = __( 'Webmention', 'webmention' );
				break;
			default:
				$name = __( 'Response', 'webmention' );
		}
	}

	/**
	 * Filters the returned comment type string.
	 *
	 * @param string     $name The name of the comment type
	 * @param string     $type      The comment type.
	 */
	return apply_filters( 'webmention_comment_string', $name, $type );
}

/**
 *  Sanitize HTML. To be used on content elements after parsing.
 *
 * @param string $content The HTML to Sanitize.
 *
 * @return string Sanitized HTML.
 */
function webmention_sanitize_html( $content ) {
	if ( ! is_string( $content ) ) {
		return $content;
	}

	// Strip HTML Comments.
	$content = preg_replace( '/<!--(.|\s)*?-->/', '', $content );

	// Remove span tags inside anchor tags to prevent WordPress auto-linking issues.
	// Mastodon and other services wrap URL parts in spans, which confuses make_clickable().
	$content = preg_replace_callback(
		'/<a\b[^>]*>.*?<\/a>/is',
		function ( $matches ) {
			return preg_replace( '/<\/?span[^>]*>/i', '', $matches[0] );
		},
		$content
	);

	// Only allow approved HTML elements
	$allowed = array(
		'a'          => array(
			'href'     => array(),
			'name'     => array(),
			'hreflang' => array(),
			'rel'      => array(),
		),
		'abbr'       => array(),
		'b'          => array(),
		'br'         => array(),
		'code'       => array(),
		'ins'        => array(),
		'del'        => array(),
		'em'         => array(),
		'i'          => array(),
		'q'          => array(),
		'strike'     => array(),
		'strong'     => array(),
		'time'       => array(),
		'blockquote' => array(),
		'pre'        => array(),
		'p'          => array(),
		'h1'         => array(),
		'h2'         => array(),
		'h3'         => array(),
		'h4'         => array(),
		'h5'         => array(),
		'h6'         => array(),
		'ul'         => array(),
		'li'         => array(),
		'ol'         => array(),
		'span'       => array(),
		'img'        => array(
			'src'    => array(),
			'alt'    => array(),
			'title'  => array(),
			'srcset' => array(),
		),
		'video'      => array(
			'src'      => array(),
			'duration' => array(),
			'poster'   => array(),
		),
		'audio'      => array(
			'duration' => array(),
			'src'      => array(),
		),
		'track'      => array(),
		'source'     => array(),
	);
	return trim( wp_kses( $content, $allowed ) );
}

/**
 * Inverse of wp_parse_url
 *
 * Slightly modified from p3k-utils (https://github.com/aaronpk/p3k-utils)
 * Copyright 2017 Aaron Parecki, used with permission under MIT License
 *
 * @link http://php.net/parse_url
 * @param  string $parsed_url the parsed URL (wp_parse_url)
 * @return string             the final URL
 */
if ( ! function_exists( 'build_url' ) ) {
	function build_url( $parsed_url ) {
		$scheme   = ! empty( $parsed_url['scheme'] ) ? $parsed_url['scheme'] . '://' : '';
		$host     = ! empty( $parsed_url['host'] ) ? $parsed_url['host'] : '';
		$port     = ! empty( $parsed_url['port'] ) ? ':' . $parsed_url['port'] : '';
		$user     = ! empty( $parsed_url['user'] ) ? $parsed_url['user'] : '';
		$pass     = ! empty( $parsed_url['pass'] ) ? ':' . $parsed_url['pass'] : '';
		$pass     = ( $user || $pass ) ? "$pass@" : '';
		$path     = ! empty( $parsed_url['path'] ) ? $parsed_url['path'] : '';
		$query    = ! empty( $parsed_url['query'] ) ? '?' . $parsed_url['query'] : '';
		$fragment = ! empty( $parsed_url['fragment'] ) ? '#' . $parsed_url['fragment'] : '';

		return "$scheme$user$pass$host$port$path$query$fragment";
	}
}

if ( ! function_exists( 'normalize_url' ) ) {
	// Adds slash if no path is in the URL, and convert hostname to lowercase
	function normalize_url( $url ) {

		$parts = wp_parse_url( $url );
		if ( empty( $parts['path'] ) ) {
			$parts['path'] = '/';
		}
		if ( isset( $parts['host'] ) ) {
			$parts['host'] = strtolower( $parts['host'] );
			return build_url( $parts );
		}
	}
}

if ( ! function_exists( 'ifset' ) ) {
	/**
	 * If set, return otherwise false.
	 *
	 * @param mixed $var Check if set.
	 *
	 * @return mixed|false Return either $var or $return.
	 */
	function ifset( &$var, $return = false ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames
		return isset( $var ) ? $var : $return;
	}
}


/**
 * Return whether webmentions are open for a specific post id
 *
 * @param WP_Post|int $post The post ID or Post Object.
 * @return boolean if webmentions are open
 */
function webmentions_open( $post = null ) {
	$post    = get_post( $post );
	$post_id = $post ? $post->ID : 0;
	$open    = false;
	if ( $post ) {
		// Always consider the home mention link page to be open.
		if ( \get_option( 'webmention_home_mentions' ) === $post->ID ) {
			$open = true;
		} elseif ( ! \post_type_supports( \get_post_type( $post ), 'webmentions' ) ) {
			// If the post type does not support Webmentions do not even check further.
			$open = false;
		} else {
			$disabled = \get_post_meta( $post_id, 'webmentions_disabled', true );

			if ( $disabled ) {
				$open = false;
			} else {
				$open = true;
			}
		}
	}

	/**
	 * Filters whether the current post is open for webmentions.
	 *
	 * @param bool $open Whether the current post is open.
	 * @param int  $post_id    The post ID.
	 */
	return apply_filters( 'webmentions_open', $open, $post_id );
}

/**
 * Retrieve the default comment status for a given post type.
 *
 * @since 3.8.9
 *
 * @param string $status       Default status for the given post type,
 *                             either 'open' or 'closed'.
 * @param string $post_type    Post type to check.
 * @param string $comment_type Type of comment. Default is `comment`.
 *
 * @return string
 */
function webmention_get_default_comment_status( $status, $post_type, $comment_type ) {
	return is_registered_webmention_comment_type( $comment_type ) ? 'open' : $status;
}

/**
 * Return the markup of a Webmention form.
 *
 * Shared by the classic comment form and the `webmention/form` block, so it
 * can be reused anywhere a form should be shown.
 *
 * @since 5.10.0
 *
 * @param array $args {
 *     Optional. Arguments to render the form.
 *
 *     @type int|WP_Post $post               The post the Webmention targets. Default current post.
 *     @type string      $target             The target URL. Default the permalink of `$post`.
 *     @type string      $wrapper_attributes Extra HTML attributes for the form, e.g. from `get_block_wrapper_attributes()`.
 *     @type bool        $once               Only render the form, if no form was rendered for this post yet. Default false.
 * }
 * @return string The form markup, or an empty string if Webmentions are closed.
 */
function get_webmention_form( $args = array() ) {
	static $instance = 0;
	static $rendered = array();

	$post = get_post( isset( $args['post'] ) ? $args['post'] : null );

	if ( ! $post || ! webmentions_open( $post ) ) {
		return '';
	}

	if ( ! empty( $args['once'] ) && isset( $rendered[ $post->ID ] ) ) {
		return '';
	}

	$rendered[ $post->ID ] = true;

	wp_enqueue_style( 'webmention' );

	++$instance;

	// The first form keeps the legacy IDs, later ones get a unique suffix.
	$suffix = 1 === $instance ? '' : '-' . $instance;

	$args = wp_parse_args(
		$args,
		array(
			'target'             => get_permalink( $post ),
			'wrapper_attributes' => '',
			'once'               => false,
		)
	);

	$args['post']      = $post;
	$args['id_suffix'] = $suffix;

	/**
	 * Filter the template used to render the Webmention form.
	 *
	 * @param string $template The template path.
	 */
	$template = apply_filters( 'webmention_comment_form', WEBMENTION_PLUGIN_DIR . 'templates/comment-form.php' );

	ob_start();
	load_template( $template, false, $args );
	return ob_get_clean();
}

/**
 * Check if the `webmention/form` block is added automatically through Block Hooks.
 *
 * Block themes (WordPress 6.4+) get the block after the Comments block, and can
 * move or remove it in the Site Editor. All other sites use the classic form.
 *
 * @since 5.10.0
 *
 * @return bool True if the block is hooked, false if the classic form is used.
 */
function webmention_use_block_hooks() {
	$use_block_hooks = site_supports_blocks() && function_exists( 'get_hooked_blocks' ) && wp_is_block_theme() && WP_Block_Type_Registry::get_instance()->is_registered( 'webmention/form' );

	/**
	 * Filter whether the Webmention form block is added through Block Hooks.
	 *
	 * @param bool $use_block_hooks True to use Block Hooks, false to use the classic form.
	 */
	return apply_filters( 'webmention_use_block_hooks', $use_block_hooks );
}

/**
 * Render the Webmention comment form.
 *
 * Can be filtered to load a custom template of your choosing.
 *
 * @since 3.8.9
 */
function webmention_comment_form() {
	// Block themes get the block through Block Hooks.
	if ( webmention_use_block_hooks() ) {
		return;
	}

	if ( 1 !== (int) get_option( 'webmention_show_comment_form', 1 ) ) {
		return;
	}

	// Don't show the form twice, e.g. if the post content already contains the block.
	echo get_webmention_form( array( 'once' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Refresh an existing comment
 *
 * @param int|WP_Comment Comment object or ID.
 * @return WP_Error|bool Return true or error object.
 */
function webmention_refresh( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment ) {
		return new WP_Error( 'invalid_comment_object', __( 'Valid Comment Not Passed to Function', 'webmention' ) );
	}
	if ( 'webmention' !== get_comment_meta( $comment->comment_ID, 'protocol', true ) ) {
		return new WP_Error( 'not_webmention', __( 'Comment object is not a Webmention', 'webmention' ) );
	}

	$source = get_comment_meta( $comment->comment_ID, 'webmention_source_url', true );
	$target = get_comment_meta( $comment->comment_ID, 'webmention_target_url', true );
	if ( ! $target || ! $source ) {
		return new WP_Error( 'webmention_data_missing', __( 'Webmention data missing - unable to refresh', 'webmention' ) );
	}
	$response = \Webmention\Request::get( $source );
	if ( ! is_wp_error( $response ) ) {
		$handler                   = new \Webmention\Handler();
		$item                      = $handler->parse_aggregated( $response, $target );
		$commentdata               = $item->to_commentdata_array();
		$commentdata['comment_ID'] = $comment->comment_ID;
		if ( ! array_key_exists( 'comment_meta', $commentdata ) ) {
			$commentdata['comment_meta'] = array();
		}
		$commentdata['comment_meta']['webmention_last_modified'] = current_time( 'mysql', 1 );

		// In the event someone needs to make extra checks on the update or omit something.
		$commentdata = apply_filters( 'webmention_refresh', $commentdata, $comment->comment_ID );

		$result = wp_update_comment( $commentdata );
		if ( $result ) {
			return true;
		}
	} else {
		return $response;
	}
}

/**
 * Return whether a comment is a Webmention.
 *
 * @param int|WP_Comment $comment Comment object or ID.
 *
 * @return boolean Return true if comment is a Webmention.
 */
function is_webmention( $comment ) {
	$comment = get_comment( $comment );

	if ( ! $comment ) {
		return false;
	}

	$protocol = get_comment_meta( $comment->comment_ID, 'protocol', true );

	if ( 'webmention' === $protocol ) {
		return true;
	}

	return false;
}

if ( ! function_exists( 'is_html' ) ) {
	/**
	 * Check if a string contains HTML
	 *
	 * @param string $string String to check.
	 *
	 * @return boolean true if string contains HTML, false otherwise.
	 */
	function is_html( $string ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.stringFound
		return ( wp_strip_all_tags( $string ) !== $string );
	}
}

/**
 * Check if a site supports the block editor.
 *
 * @return boolean True if the site supports the block editor, false otherwise.
 */
function site_supports_blocks() {
	$return = true;

	if ( \version_compare( \get_bloginfo( 'version' ), '5.9', '<' ) ) {
		$return = false;
	} elseif ( \function_exists( 'classicpress_version' ) ) {
		$return = false;
	} elseif (
		! \function_exists( 'register_block_type_from_metadata' ) ||
		! \function_exists( 'do_blocks' )
	) {
		$return = false;
	}

	/**
	 * Allow plugins to disable block editor support,
	 * thus disabling blocks registered by the Webmentions plugin.
	 *
	 * @param boolean $supports_blocks True if the site supports the block editor, false otherwise.
	 */
	return apply_filters( 'webmention_site_supports_blocks', $return );
}
