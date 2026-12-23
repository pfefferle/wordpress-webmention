<?php
$post_id = \get_the_ID();
?>
<fieldset>
	<ul>
		<li>
			<label>
				<?php // The meta keys store "disabled", the checkboxes show "enabled". ?>
				<input type="hidden" name="webmentions_disabled" value="1" />
				<input type="checkbox" name="webmentions_disabled" id="webmentions_disabled" value="0" <?php \checked( ! \get_post_meta( $post_id, 'webmentions_disabled', true ) ); ?> />
				<?php \esc_html_e( 'Receive Webmentions', 'webmention' ); ?>
			</label>
			<p class="description"><?php \esc_html_e( 'Accept Webmentions from sites that link here.', 'webmention' ); ?></p>
		</li>
		<li>
			<label>
				<input type="hidden" name="webmentions_disabled_pings" value="1" />
				<input type="checkbox" name="webmentions_disabled_pings" id="webmentions_disabled_pings" value="0" <?php \checked( ! \get_post_meta( $post_id, 'webmentions_disabled_pings', true ) ); ?> />
				<?php \esc_html_e( 'Send Webmentions', 'webmention' ); ?>
			</label>
			<p class="description"><?php \esc_html_e( 'Notify the sites linked here.', 'webmention' ); ?></p>
		</li>
	</ul>
</fieldset>
