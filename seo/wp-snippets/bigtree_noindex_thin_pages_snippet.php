<?php
/**
 * BigTree – noindex thin pages
 *
 * Fixes most of Search Console "Crawled - currently not indexed": pages Google
 * crawls but judges too thin to index. Adds <meta name="robots"
 * content="noindex, follow"> (Google drops the page but still follows its
 * links) to:
 *
 *   1. Hidden products (catalog visibility "hidden": colour versions and
 *      swatches). About 4,800 near-copies of their lead product; customers
 *      reach them from the lead product's swatches.
 *   2. Collection pages (/collection/...) with fewer than 2 published products.
 *      About 1,680 of them hold a single product and so repeat that product's
 *      page. Selections and folders with sub-collections are never noindexed,
 *      and a collection that grows to 2+ products becomes indexable again.
 *
 * The same pages are left out of the XML sitemap by the Sitemaps Generator
 * snippet (#180).
 *
 * Install: WP Admin > Snippets > Add New, paste everything below the "<?php"
 * line, set "Only run on site front-end", Save and Activate.
 */

const BIGTREE_NOINDEX_MIN_COLLECTION_PRODUCTS = 2;

/** True when the current page should carry noindex, follow. */
function bigtree_is_thin_page() {
	if ( is_singular( 'product' ) ) {
		// Hidden = in the "exclude-from-catalog" visibility term.
		return has_term( 'exclude-from-catalog', 'product_visibility', get_queried_object_id() );
	}
	if ( is_tax( 'collection' ) ) {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return false;
		}
		$children = get_term_children( $term->term_id, 'collection' );
		if ( ! is_wp_error( $children ) && $children ) {
			return false; // a Selection or folder: it lists other collections
		}
		return (int) $term->count < BIGTREE_NOINDEX_MIN_COLLECTION_PRODUCTS;
	}
	return false;
}

add_filter( 'wp_robots', function ( $robots ) {
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) {
		return $robots;
	}
	if ( bigtree_is_thin_page() ) {
		unset( $robots['index'] );
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
} );
