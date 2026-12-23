<?php
/**
 * Stand-in for the comment class of the ActivityPub plugin.
 *
 * @package Webmention
 */

namespace Activitypub;

/**
 * Stand-in for the comment class of the ActivityPub plugin.
 */
class Comment {
	/**
	 * Whether the comment type is registered.
	 *
	 * @param string $slug The comment type.
	 *
	 * @return boolean
	 */
	public static function is_registered_comment_type( $slug ) {
		return 'quote' === $slug;
	}
}
