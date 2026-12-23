<?php
/**
 * BigTree – product meta description + social tags
 *
 * Install: WP Admin > Snippets > Add New, paste everything below the
 * "<?php" line, set "Run snippet everywhere", Save and Activate.
 *
 * Prints <meta name="description"> and Open Graph / Twitter tags on single
 * product pages from the product meta `_bigtree_meta_description`, which
 * generate_meta_descriptions.py fills in. Products without that meta get
 * nothing. If an SEO plugin (Yoast, Rank Math, AIOSEO, SEOPress) is ever
 * activated, this snippet stands down so the tags are not printed twice.
 */

add_action( 'wp_head', function () {
	if ( ! is_singular( 'product' ) ) {
		return;
	}
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) {
		return;
	}

	$id   = get_queried_object_id();
	$desc = trim( (string) get_post_meta( $id, '_bigtree_meta_description', true ) );
	if ( '' === $desc ) {
		return;
	}

	$title = wp_strip_all_tags( get_the_title( $id ) );
	$url   = get_permalink( $id );
	$image = get_the_post_thumbnail_url( $id, 'large' );

	echo "\n<!-- BigTree meta description -->\n";
	printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
	printf( '<meta property="og:type" content="product" />' . "\n" );
	printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
	printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
	printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
	printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $url ) );
	if ( $image ) {
		printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
	}
	printf( '<meta name="twitter:card" content="%s" />' . "\n", $image ? 'summary_large_image' : 'summary' );
	printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $title ) );
	printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( $desc ) );
}, 5 );

// Hello Elementor can print its own description tag from the excerpt; keep
// one description per product page.
add_action( 'wp', function () {
	if ( is_singular( 'product' ) ) {
		remove_action( 'wp_head', 'hello_elementor_add_description_meta_tag' );
	}
} );
