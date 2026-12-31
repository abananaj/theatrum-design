<?php
/**
 * Plugin Name: CT Pattern Preview (local dev only)
 * Description: Renders a single wp_block pattern in isolation on top of a host post's query context, so patterns can be screenshotted with real meta data but no surrounding template. Drives `wp audit capture`; see README.md. Inert on any host that is not *.local.
 */

defined( 'ABSPATH' ) || exit;

// Local-only: never act on a real host.
function ct_pattern_preview_is_local() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
	return (bool) preg_match( '/\.local(:\d+)?$/', $host );
}

// The requested pattern ID, or 0 when this isn't a preview request.
function ct_pattern_preview_id() {
	if ( ! ct_pattern_preview_is_local() || ! isset( $_GET['ctpattern'] ) ) {
		return 0;
	}
	$id   = absint( $_GET['ctpattern'] );
	$post = $id ? get_post( $id ) : null;
	if ( ! $post || 'wp_block' !== $post->post_type || 'publish' !== $post->post_status ) {
		return 0;
	}
	return $id;
}

/**
 * Replace the theme template with a bare shell containing only the pattern.
 * The main query still holds the host post, so wp:post-* and theatrum meta blocks resolve for real.
 */
add_action(
	'template_redirect',
	function () {
		$id = ct_pattern_preview_id();
		if ( ! $id ) {
			return;
		}

		if ( have_posts() ) {
			the_post(); // Sets up $post so meta blocks read the host record.
		}
		$rendered = do_blocks( '<!-- wp:block {"ref":' . $id . '} /-->' );

		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<?php wp_head(); ?>
<style>body{margin:0}.wp-site-blocks{padding:0}</style>
</head>
<body <?php body_class( 'ct-pattern-preview' ); ?>>
<div class="wp-site-blocks">
<main class="wp-block-group"><?php echo $rendered; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></main>
</div>
<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	},
	1
);
