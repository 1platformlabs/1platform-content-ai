<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function contai_inject_adsense_snippets() {
	static $already_run = false;
	if ( $already_run ) {
		return;
	}
	$already_run = true;

	if ( contai_skip_referral() ) {
		return;
	}

	$publishers = array_filter( array_map( 'trim', explode( "\n", get_option( 'contai_adsense_publishers', '' ) ) ) );

	foreach ( $publishers as $pub ) {
		if ( preg_match( '/^pub\-\d+$/', $pub ) ) {
			$full_pub = 'ca-' . esc_attr( $pub );
			wp_enqueue_script(
				'google-adsense-' . $pub,
				'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' . $full_pub,
				array(),
				'1.0.0',
				false
			);
			echo '<meta name="google-adsense-account" content="' . esc_attr( $full_pub ) . '">' . "\n";
		}
	}
}

function contai_mark_adsense_scripts_async( $tag, $handle ) {
	if ( strpos( $handle, 'google-adsense-' ) === 0 ) {
		return str_replace( ' src=', ' async crossorigin="anonymous" src=', $tag );
	}
	return $tag;
}
add_filter( 'script_loader_tag', 'contai_mark_adsense_scripts_async', 10, 2 );


if ( ! defined( 'CONTAI_ADS_TXT_BEGIN' ) ) {
	define( 'CONTAI_ADS_TXT_BEGIN', '# BEGIN One Platform' );
	define( 'CONTAI_ADS_TXT_END', '# END One Platform' );
}

function contai_skip_referral() {
	$ua = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );

	if ( $ua === '' || ( preg_match( '/(bot|crawl|spider|slurp|fetch|crawler|preview|facebookexternalhit|pingdom)/i', $ua ) && ! preg_match( '/(googlebot|mediapartners-google)/i', $ua ) ) ) {
		return true;
	}

	$referer_host = wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ), PHP_URL_HOST );

	if (
		is_404() ||
		( is_home() && ! empty( $_COOKIE['eads'] ) ) ||
		( is_home() && ! empty( $_COOKIE['cpmredirect'] ) ) ||
		$referer_host === 'away.vk.com'
	) {
		return true;
	}

	if ( ( ! empty( $_COOKIE['ads'] ) || ! empty( $_COOKIE['adx'] ) ) &&
		$referer_host !== 'www.google.com'
	) {
		return true;
	}

	return false;
}

function contai_inject_custom_head() {
	if ( contai_skip_referral() ) {
		return;
	}

	$custom_head = get_option( 'contai_custom_head', '' );
	if ( ! empty( $custom_head ) ) {
		$allowed_tags = array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'meta'   => array(
					'name' => true,
					'content' => true,
					'charset' => true,
					'http-equiv' => true,
					'property' => true,
				),
				'link'   => array(
					'rel' => true,
					'href' => true,
					'type' => true,
					'media' => true,
				),
				'style'  => array(
					'type' => true,
					'media' => true,
				),
				'script' => array(
					'src' => true,
					'async' => true,
					'defer' => true,
					'type' => true,
					'crossorigin' => true,
				),
			)
		);
		echo wp_kses( $custom_head, $allowed_tags ) . "\n";
	}
}

/**
 * Remember every publisher this plugin has managed, so the lines it wrote to
 * ads.txt before it marked them can still be told apart from the owner's.
 */
function contai_remember_adsense_publishers( $old_value ) {
	$known = get_option( 'contai_adsense_managed_publishers', array() );
	$old   = contai_parse_adsense_publishers( (string) $old_value );
	update_option( 'contai_adsense_managed_publishers', array_values( array_unique( array_merge( (array) $known, $old ) ) ), false );
}

function contai_parse_adsense_publishers( string $value ): array {
	return array_values( array_filter( array_map( 'trim', explode( "\n", $value ) ) ) );
}

function contai_adsense_ads_txt_line( string $publisher ): string {
	return "google.com, {$publisher}, DIRECT, f08c47fec0942fa0";
}

/**
 * The lines of ads.txt that are not this plugin's: everything outside its
 * marked block. A file written before the block existed has no markers, so
 * there the plugin's own exact lines for publishers it managed are dropped.
 */
function contai_foreign_ads_txt_lines( string $content, array $managed ): array {
	$lines = '' === $content ? array() : preg_split( '/\r\n|\r|\n/', rtrim( $content, "\r\n" ) );
	$begin = array_search( CONTAI_ADS_TXT_BEGIN, $lines, true );
	$end   = array_search( CONTAI_ADS_TXT_END, $lines, true );

	if ( false !== $begin && false !== $end && $end > $begin ) {
		array_splice( $lines, $begin, $end - $begin + 1 );
		return $lines;
	}

	$own = array_map( 'contai_adsense_ads_txt_line', $managed );
	return array_values( array_diff( $lines, $own ) );
}

function contai_generate_adsense_ads() {
	global $wp_filesystem;

	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	WP_Filesystem();

	if ( ! $wp_filesystem ) {
		return;
	}

	$publishers = preg_grep(
		'/^pub\-\d+$/',
		contai_parse_adsense_publishers( (string) get_option( 'contai_adsense_publishers', '' ) )
	);

	$ads_txt_path = ABSPATH . 'ads.txt';
	$content      = '';
	if ( $wp_filesystem->exists( $ads_txt_path ) ) {
		$content = $wp_filesystem->get_contents( $ads_txt_path );
		// Unreadable: overwriting it would destroy lines nobody has seen.
		if ( false === $content ) {
			return;
		}
	}

	$managed = array_merge( (array) get_option( 'contai_adsense_managed_publishers', array() ), $publishers );
	$lines   = contai_foreign_ads_txt_lines( $content, $managed );

	if ( ! empty( $publishers ) ) {
		$lines = array_merge(
			$lines,
			array( CONTAI_ADS_TXT_BEGIN ),
			array_map( 'contai_adsense_ads_txt_line', array_values( $publishers ) ),
			array( CONTAI_ADS_TXT_END )
		);
	}

	$updated = implode( "\n", $lines );

	if ( '' === trim( $updated ) ) {
		// Nothing of anyone's is left.
		if ( '' !== trim( $content ) ) {
			$wp_filesystem->delete( $ads_txt_path );
		}
		return;
	}

	if ( $updated !== rtrim( $content, "\r\n" ) ) {
		$wp_filesystem->put_contents( $ads_txt_path, $updated . "\n", FS_CHMOD_FILE );
	}
}

add_action( 'update_option_contai_adsense_publishers', 'contai_remember_adsense_publishers' );
add_action( 'wp_head', 'contai_inject_adsense_snippets', 5 );
add_action( 'wp_head', 'contai_inject_custom_head', 20 );
