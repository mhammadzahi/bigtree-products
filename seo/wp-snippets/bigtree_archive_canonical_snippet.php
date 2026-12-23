<?php
/**
 * BigTree – canonical tags for archive pages
 *
 * Fixes Search Console "Duplicate without user-selected canonical".
 *
 * WordPress prints <link rel="canonical"> only on single posts and pages. On
 * bigtree-group.com every archive had none: product categories, collections
 * (/collection/...), attribute pages (/features/...), brands, /shop/. Their
 * filter and sort variants (?f_col=, ?f_mat=, ?f_out=, ?f_type=, ?orderby=,
 * ?filters=, ?e-page-N= ...) are crawlable links, so Google found thousands of
 * URLs listing the same products with no canonical to choose between them.
 *
 * This prints a canonical on every archive pointing at its clean URL: the
 * term link with no query string. /page/N/ keeps its own page number, but a
 * filtered or sorted view always points at page 1 of the clean archive.
 *
 * Install: WP Admin > Snippets > Add New, paste everything below the "<?php"
 * line, set "Run snippet everywhere", Save and Activate. Then clear the
 * Cache Enabler cache.
 *
 * If an SEO plugin (Yoast, Rank Math, AIOSEO, SEOPress) is activated later it
 * prints its own canonicals, and this snippet stands down.
 */

/** Clean canonical URL for the current archive, or '' when none applies. */
function bigtree_archive_canonical_url() {
	if ( is_singular() || is_search() || is_404() || is_feed() || is_preview() ) {
		return ''; // WordPress core already handles singular pages; the rest must not be indexed.
	}

	$url = '';
	if ( is_tax() || is_category() || is_tag() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$url = get_term_link( $term );
		}
	} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
		$url = get_permalink( wc_get_page_id( 'shop' ) );
	} elseif ( is_post_type_archive() ) {
		$type = get_query_var( 'post_type' );
		$url  = get_post_type_archive_link( is_array( $type ) ? reset( $type ) : $type );
	} elseif ( is_home() && ! is_front_page() ) {
		$url = get_permalink( get_option( 'page_for_posts' ) );
	} elseif ( is_front_page() ) {
		$url = home_url( '/' );
	}

	if ( ! $url || is_wp_error( $url ) ) {
		return '';
	}

	// Path pagination (/page/2/) keeps its number, unless the view is filtered or sorted.
	$paged = max( 1, (int) get_query_var( 'paged' ) );
	if ( $paged > 1 && empty( $_GET ) ) {
		$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
	}
	return $url;
}

add_action( 'wp_head', function () {
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) {
		return;
	}
	$url = bigtree_archive_canonical_url();
	if ( $url ) {
		echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
	}
}, 1 );
