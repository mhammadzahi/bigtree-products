<?php
/**
 * Bigtree Group — Native XML Sitemaps (Complete Catalog & Taxonomy Edition)
 *
 * Scope: "Run snippet everywhere"
 * Action: Save & Activate, then go to Settings → Permalinks → Save Changes once.
 *
 * Produces at standard Rank Math / Yoast compatible endpoints:
 *   /sitemap_index.xml
 *   /page-sitemap.xml
 *   /product-sitemap1.xml, /product-sitemap2.xml, ... (200 products per page + images)
 *   /product_cat-sitemap1.xml, ... (500 categories per page + thumbnails)
 *   /collection-sitemap1.xml, ... (500 brand selections & collections per page)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------
// 1. Configuration & Constants
// ---------------------------------------------------------------------

if ( ! defined( 'BIGTREE_SITEMAP_PROD_PER_PAGE' ) ) {
	define( 'BIGTREE_SITEMAP_PROD_PER_PAGE', 200 );
}

if ( ! defined( 'BIGTREE_SITEMAP_TAX_PER_PAGE' ) ) {
	define( 'BIGTREE_SITEMAP_TAX_PER_PAGE', 500 );
}

if ( ! defined( 'BIGTREE_SITEMAP_CACHE_TTL' ) ) {
	define( 'BIGTREE_SITEMAP_CACHE_TTL', 6 * HOUR_IN_SECONDS );
}

/**
 * Exclude utility pages that are disallowed in robots.txt (checkout, cart, account).
 */
if ( ! function_exists( 'bigtree_sitemap_excluded_page_ids' ) ) {
	function bigtree_sitemap_excluded_page_ids() {
		$excluded = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'checkout', 'cart', 'myaccount' ) as $page_key ) {
				$page_id = wc_get_page_id( $page_key );
				if ( $page_id && $page_id > 0 ) {
					$excluded[] = $page_id;
				}
			}
		}
		return apply_filters( 'bigtree_sitemap_excluded_page_ids', array_unique( $excluded ) );
	}
}

// ---------------------------------------------------------------------
// 2. Rewrite Rules & Query Vars
// ---------------------------------------------------------------------

add_action( 'init', 'bigtree_sitemap_rewrite_rules' );
function bigtree_sitemap_rewrite_rules() {
	add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?bigtree_sitemap=index', 'top' );
	add_rewrite_rule( '^page-sitemap\.xml$', 'index.php?bigtree_sitemap=page', 'top' );
	
	// Products (supports both /product-sitemap.xml and /product-sitemap1.xml)
	add_rewrite_rule( '^product-sitemap([0-9]*)\.xml$', 'index.php?bigtree_sitemap=product&bigtree_sitemap_page=$matches[1]', 'top' );
	
	// Categories (supports /product_cat-sitemap1.xml, /category-sitemap.xml, etc.)
	add_rewrite_rule( '^(?:product_cat|product-category|category)-sitemap([0-9]*)\.xml$', 'index.php?bigtree_sitemap=product_cat&bigtree_sitemap_page=$matches[1]', 'top' );
	
	// Curated Brand Collections taxonomy
	add_rewrite_rule( '^collection-sitemap([0-9]*)\.xml$', 'index.php?bigtree_sitemap=collection&bigtree_sitemap_page=$matches[1]', 'top' );
}

add_filter( 'query_vars', 'bigtree_sitemap_query_vars' );
function bigtree_sitemap_query_vars( $vars ) {
	$vars[] = 'bigtree_sitemap';
	$vars[] = 'bigtree_sitemap_page';
	return $vars;
}

add_filter( 'redirect_canonical', 'bigtree_sitemap_bypass_canonical_redirect' );
function bigtree_sitemap_bypass_canonical_redirect( $redirect_url ) {
	if ( get_query_var( 'bigtree_sitemap' ) ) {
		return false;
	}
	return $redirect_url;
}

add_action( 'template_redirect', 'bigtree_sitemap_dispatch' );
function bigtree_sitemap_dispatch() {
	$type = get_query_var( 'bigtree_sitemap' );
	if ( ! $type ) {
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	nocache_headers();
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex, follow', true );

	$page = max( 1, (int) get_query_var( 'bigtree_sitemap_page' ) );

	switch ( $type ) {
		case 'index':
			echo bigtree_get_sitemap_index();
			break;
		case 'page':
			echo bigtree_get_page_sitemap();
			break;
		case 'product':
			echo bigtree_get_product_sitemap( $page );
			break;
		case 'product_cat':
			echo bigtree_get_taxonomy_sitemap( 'product_cat', $page );
			break;
		case 'collection':
			echo bigtree_get_taxonomy_sitemap( 'collection', $page );
			break;
		default:
			status_header( 404 );
			echo '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap not found</error>';
			break;
	}

	exit;
}

// ---------------------------------------------------------------------
// 3. XML & Query Helpers
// ---------------------------------------------------------------------

function bigtree_xml_header() {
	return '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
}

function bigtree_urlset_open() {
	return '<urlset xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xsi:schemaLocation="http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd http://www.google.com/schemas/sitemap-image/1.1 http://www.google.com/schemas/sitemap-image/1.1/sitemap-image.xsd" xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
}

function bigtree_iso8601( $mysql_gmt_date ) {
	$timestamp = mysql2date( 'U', $mysql_gmt_date, false );
	if ( ! $timestamp ) {
		$timestamp = time();
	}
	return gmdate( 'Y-m-d\TH:i:s+00:00', $timestamp );
}

/**
 * Returns effective lastmod for products, ensuring it reflects at least the GCC update timestamp.
 */
function bigtree_get_product_effective_lastmod_iso( $post_modified_gmt ) {
	$min_gmt = get_option( 'bigtree_sitemap_min_product_lastmod_gmt' );
	if ( ! $min_gmt ) {
		$min_gmt = current_time( 'mysql', true );
		update_option( 'bigtree_sitemap_min_product_lastmod_gmt', $min_gmt, false );
	}
	$post_time = ! empty( $post_modified_gmt ) ? strtotime( $post_modified_gmt ) : 0;
	$min_time  = strtotime( $min_gmt );

	$effective_time = ( $post_time > $min_time ) ? $post_time : $min_time;
	return gmdate( 'Y-m-d\TH:i:s+00:00', $effective_time );
}

function bigtree_sitemap_url_entry( $loc, $lastmod, $image_urls = array() ) {
	$xml  = "\t<url>\n";
	$xml .= "\t\t<loc>" . esc_url( $loc ) . "</loc>\n";
	$xml .= "\t\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n";
	if ( ! empty( $image_urls ) ) {
		foreach ( (array) $image_urls as $image_url ) {
			if ( empty( $image_url ) ) {
				continue;
			}
			$xml .= "\t\t<image:image>\n";
			$xml .= "\t\t\t<image:loc>" . esc_url( $image_url ) . "</image:loc>\n";
			$xml .= "\t\t</image:image>\n";
		}
	}
	$xml .= "\t</url>\n";
	return $xml;
}

function bigtree_extract_page_images( $post_id, $limit = 10 ) {
	$images = array();
	$elementor_data = get_post_meta( $post_id, '_elementor_data', true );
	if ( $elementor_data && preg_match_all( '#https?://[^"\'\\\\\s]+wp-content/uploads/[^"\'\\\\\s]+\.(?:jpe?g|png|webp|gif)#i', $elementor_data, $matches ) ) {
		$images = array_merge( $images, $matches[0] );
	}

	if ( empty( $images ) && has_post_thumbnail( $post_id ) ) {
		$thumb = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $thumb ) {
			$images[] = $thumb;
		}
	}
	return array_slice( array_values( array_unique( $images ) ), 0, $limit );
}

function bigtree_extract_product_images( $product_id, $limit = 10 ) {
	$images = array();
	if ( ! function_exists( 'wc_get_product' ) ) {
		return $images;
	}
	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return $images;
	}

	$thumb_id = $product->get_image_id();
	if ( $thumb_id ) {
		$url = wp_get_attachment_image_url( $thumb_id, 'full' );
		if ( $url ) {
			$images[] = $url;
		}
	}

	foreach ( $product->get_gallery_image_ids() as $gallery_id ) {
		$url = wp_get_attachment_image_url( $gallery_id, 'full' );
		if ( $url ) {
			$images[] = $url;
		}
	}
	return array_slice( array_values( array_unique( $images ) ), 0, $limit );
}

// ---------------------------------------------------------------------
// 4. Optimized Data Queries (with In-Memory Runtime & Redis Caching)
// ---------------------------------------------------------------------

function bigtree_get_ordered_product_ids() {
	static $product_ids = null;
	if ( null !== $product_ids ) {
		return $product_ids;
	}

	$cached = get_transient( 'bigtree_sitemap_product_ids' );
	if ( false !== $cached && is_array( $cached ) ) {
		$product_ids = $cached;
		return $product_ids;
	}

	$product_ids = get_posts( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'modified',
		'order'          => 'DESC',
		'fields'         => 'ids',
		'no_found_rows'  => true,
	) );

	set_transient( 'bigtree_sitemap_product_ids', $product_ids, BIGTREE_SITEMAP_CACHE_TTL );
	return $product_ids;
}

function bigtree_get_sitemap_terms( $taxonomy ) {
	static $terms_cache = array();
	if ( isset( $terms_cache[ $taxonomy ] ) ) {
		return $terms_cache[ $taxonomy ];
	}

	$cache_key = 'bigtree_sitemap_terms_' . $taxonomy;
	$cached    = get_transient( $cache_key );
	if ( false !== $cached && is_array( $cached ) ) {
		$terms_cache[ $taxonomy ] = $cached;
		return $cached;
	}

	$terms = get_terms( array(
		'taxonomy'   => $taxonomy,
		'hide_empty' => true,
		'pad_counts' => true,
		'orderby'    => 'id',
		'order'      => 'ASC',
	) );

	if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
		$terms = array();
	}

	set_transient( $cache_key, $terms, BIGTREE_SITEMAP_CACHE_TTL );
	$terms_cache[ $taxonomy ] = $terms;
	return $terms;
}

/**
 * Executes a single indexed query to get the MAX(post_modified_gmt) for all terms in a taxonomy.
 */
function bigtree_get_taxonomy_lastmods( $taxonomy ) {
	global $wpdb;
	$cache_key = 'bigtree_lastmod_' . $taxonomy;
	$lastmods  = wp_cache_get( $cache_key, 'bigtree_sitemaps' );
	if ( false !== $lastmods ) {
		return $lastmods;
	}

	$results = $wpdb->get_results( $wpdb->prepare( "
		SELECT tt.term_id, MAX(p.post_modified_gmt) as lastmod
		FROM {$wpdb->term_relationships} tr
		INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
		INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
		WHERE tt.taxonomy = %s
		  AND p.post_status = 'publish'
		GROUP BY tt.term_id
	", $taxonomy ) );

	$lastmods = array();
	if ( $results ) {
		foreach ( $results as $row ) {
			$lastmods[ (int) $row->term_id ] = $row->lastmod;
		}
	}

	wp_cache_set( $cache_key, $lastmods, 'bigtree_sitemaps', BIGTREE_SITEMAP_CACHE_TTL );
	return $lastmods;
}

function bigtree_get_term_lastmod_iso( $term, $taxonomy_lastmods, $fallback_lastmod ) {
	if ( isset( $taxonomy_lastmods[ $term->term_id ] ) ) {
		return bigtree_iso8601( $taxonomy_lastmods[ $term->term_id ] );
	}
	
	// Inherit modified date from children if products are on leaf terms
	$children = get_term_children( $term->term_id, $term->taxonomy );
	if ( ! is_wp_error( $children ) && ! empty( $children ) ) {
		$max_time = 0;
		foreach ( $children as $child_id ) {
			if ( isset( $taxonomy_lastmods[ $child_id ] ) ) {
				$time = strtotime( $taxonomy_lastmods[ $child_id ] );
				if ( $time > $max_time ) {
					$max_time = $time;
				}
			}
		}
		if ( $max_time > 0 ) {
			return gmdate( 'Y-m-d\TH:i:s+00:00', $max_time );
		}
	}
	return $fallback_lastmod;
}

// ---------------------------------------------------------------------
// 5. Sitemap Content Generators
// ---------------------------------------------------------------------

function bigtree_get_page_sitemap() {
	$cached = get_transient( 'bigtree_sitemap_page' );
	if ( false !== $cached ) {
		return $cached;
	}

	$pages = get_posts( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'exclude'        => bigtree_sitemap_excluded_page_ids(),
		'no_found_rows'  => true,
	) );

	$xml  = bigtree_xml_header();
	$xml .= bigtree_urlset_open();

	foreach ( $pages as $page ) {
		$xml .= bigtree_sitemap_url_entry(
			get_permalink( $page ),
			bigtree_iso8601( $page->post_modified_gmt ),
			bigtree_extract_page_images( $page->ID )
		);
	}

	$xml .= '</urlset>';
	set_transient( 'bigtree_sitemap_page', $xml, BIGTREE_SITEMAP_CACHE_TTL );
	return $xml;
}

function bigtree_get_product_sitemap( $page ) {
	$cache_key = 'bigtree_sitemap_product_' . $page;
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached;
	}

	$product_ids = bigtree_get_ordered_product_ids();
	$total_pages = max( 1, (int) ceil( count( $product_ids ) / BIGTREE_SITEMAP_PROD_PER_PAGE ) );

	if ( $page > $total_pages ) {
		status_header( 404 );
		return '<?xml version="1.0" encoding="UTF-8"?><error>Page not found</error>';
	}

	$offset    = ( $page - 1 ) * BIGTREE_SITEMAP_PROD_PER_PAGE;
	$slice_ids = array_slice( $product_ids, $offset, BIGTREE_SITEMAP_PROD_PER_PAGE );

	$xml  = bigtree_xml_header();
	$xml .= bigtree_urlset_open();

	foreach ( $slice_ids as $product_id ) {
		$product = get_post( $product_id );
		if ( ! $product ) {
			continue;
		}
		// Uses effective lastmod ensuring search engines see the GCC sentence update date
		$xml .= bigtree_sitemap_url_entry(
			get_permalink( $product ),
			bigtree_get_product_effective_lastmod_iso( $product->post_modified_gmt ),
			bigtree_extract_product_images( $product_id )
		);
	}

	$xml .= '</urlset>';
	set_transient( $cache_key, $xml, BIGTREE_SITEMAP_CACHE_TTL );
	return $xml;
}

function bigtree_get_taxonomy_sitemap( $taxonomy, $page ) {
	$cache_key = 'bigtree_sitemap_' . $taxonomy . '_' . $page;
	$cached    = get_transient( $cache_key );
	if ( false !== $cached ) {
		return $cached;
	}

	$terms       = bigtree_get_sitemap_terms( $taxonomy );
	$total_pages = max( 1, (int) ceil( count( $terms ) / BIGTREE_SITEMAP_TAX_PER_PAGE ) );

	if ( $page > $total_pages ) {
		status_header( 404 );
		return '<?xml version="1.0" encoding="UTF-8"?><error>Page not found</error>';
	}

	$offset      = ( $page - 1 ) * BIGTREE_SITEMAP_TAX_PER_PAGE;
	$slice_terms = array_slice( $terms, $offset, BIGTREE_SITEMAP_TAX_PER_PAGE );
	$lastmods    = bigtree_get_taxonomy_lastmods( $taxonomy );
	
	$fallback_lastmod = bigtree_iso8601( current_time( 'mysql', true ) );

	$xml  = bigtree_xml_header();
	$xml .= bigtree_urlset_open();

	foreach ( $slice_terms as $term ) {
		$loc = get_term_link( $term, $taxonomy );
		if ( is_wp_error( $loc ) ) {
			continue;
		}

		$images = array();
		$thumb_id = get_term_meta( $term->term_id, 'thumbnail_id', true );
		
		if ( ! $thumb_id && function_exists( 'get_field' ) ) {
			$acf_img = get_field( 'image', $taxonomy . '_' . $term->term_id );
			if ( is_numeric( $acf_img ) ) {
				$thumb_id = $acf_img;
			} elseif ( is_array( $acf_img ) && isset( $acf_img['url'] ) ) {
				$images[] = $acf_img['url'];
			}
		}

		if ( $thumb_id ) {
			$img_url = wp_get_attachment_image_url( $thumb_id, 'full' );
			if ( $img_url ) {
				$images[] = $img_url;
			}
		}

		$lastmod = bigtree_get_term_lastmod_iso( $term, $lastmods, $fallback_lastmod );
		$xml .= bigtree_sitemap_url_entry( $loc, $lastmod, $images );
	}

	$xml .= '</urlset>';
	set_transient( $cache_key, $xml, BIGTREE_SITEMAP_CACHE_TTL );
	return $xml;
}

function bigtree_get_sitemap_index() {
	$cached = get_transient( 'bigtree_sitemap_index' );
	if ( false !== $cached ) {
		return $cached;
	}

	$xml  = bigtree_xml_header();
	$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

	// 1. Pages
	$latest_page = get_posts( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'posts_per_page' => 1,
		'orderby'        => 'modified',
		'order'          => 'DESC',
		'exclude'        => bigtree_sitemap_excluded_page_ids(),
		'no_found_rows'  => true,
	) );
	$page_lastmod = ! empty( $latest_page ) ? bigtree_iso8601( $latest_page[0]->post_modified_gmt ) : bigtree_iso8601( current_time( 'mysql', true ) );
	$xml .= "<sitemap>\n\t<loc>" . esc_url( home_url( '/page-sitemap.xml' ) ) . "</loc>\n\t<lastmod>" . esc_html( $page_lastmod ) . "</lastmod>\n</sitemap>\n";

	// 2. Categories (product_cat)
	$cat_terms    = bigtree_get_sitemap_terms( 'product_cat' );
	$cat_pages    = max( 1, (int) ceil( count( $cat_terms ) / BIGTREE_SITEMAP_TAX_PER_PAGE ) );
	$cat_lastmods = bigtree_get_taxonomy_lastmods( 'product_cat' );
	$fallback     = bigtree_iso8601( current_time( 'mysql', true ) );

	for ( $i = 1; $i <= $cat_pages; $i++ ) {
		$slice = array_slice( $cat_terms, ( $i - 1 ) * BIGTREE_SITEMAP_TAX_PER_PAGE, BIGTREE_SITEMAP_TAX_PER_PAGE );
		$newest_term = ! empty( $slice ) ? $slice[0] : null;
		$lastmod = $newest_term ? bigtree_get_term_lastmod_iso( $newest_term, $cat_lastmods, $fallback ) : $fallback;
		$xml .= "<sitemap>\n\t<loc>" . esc_url( home_url( '/product_cat-sitemap' . $i . '.xml' ) ) . "</loc>\n\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n</sitemap>\n";
	}
	update_option( 'bigtree_sitemap_product_cat_page_count', $cat_pages, false );

	// 3. Collections (collection taxonomy)
	$col_terms    = bigtree_get_sitemap_terms( 'collection' );
	$col_pages    = max( 1, (int) ceil( count( $col_terms ) / BIGTREE_SITEMAP_TAX_PER_PAGE ) );
	$col_lastmods = bigtree_get_taxonomy_lastmods( 'collection' );

	for ( $i = 1; $i <= $col_pages; $i++ ) {
		$slice = array_slice( $col_terms, ( $i - 1 ) * BIGTREE_SITEMAP_TAX_PER_PAGE, BIGTREE_SITEMAP_TAX_PER_PAGE );
		$newest_term = ! empty( $slice ) ? $slice[0] : null;
		$lastmod = $newest_term ? bigtree_get_term_lastmod_iso( $newest_term, $col_lastmods, $fallback ) : $fallback;
		$xml .= "<sitemap>\n\t<loc>" . esc_url( home_url( '/collection-sitemap' . $i . '.xml' ) ) . "</loc>\n\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n</sitemap>\n";
	}
	update_option( 'bigtree_sitemap_collection_page_count', $col_pages, false );

	// 4. Products (Synchronized to effective lastmod so Googlebot knows to crawl)
	$product_ids = bigtree_get_ordered_product_ids();
	$prod_pages  = max( 1, (int) ceil( count( $product_ids ) / BIGTREE_SITEMAP_PROD_PER_PAGE ) );

	for ( $i = 1; $i <= $prod_pages; $i++ ) {
		$slice = array_slice( $product_ids, ( $i - 1 ) * BIGTREE_SITEMAP_PROD_PER_PAGE, BIGTREE_SITEMAP_PROD_PER_PAGE );
		$newest_id   = ! empty( $slice ) ? $slice[0] : null;
		$newest      = $newest_id ? get_post( $newest_id ) : null;
		$raw_lastmod = $newest ? $newest->post_modified_gmt : current_time( 'mysql', true );
		$lastmod     = bigtree_get_product_effective_lastmod_iso( $raw_lastmod );
		$xml .= "<sitemap>\n\t<loc>" . esc_url( home_url( '/product-sitemap' . $i . '.xml' ) ) . "</loc>\n\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n</sitemap>\n";
	}
	update_option( 'bigtree_sitemap_product_page_count', $prod_pages, false );

	$xml .= '</sitemapindex>';
	set_transient( 'bigtree_sitemap_index', $xml, BIGTREE_SITEMAP_CACHE_TTL );
	return $xml;
}

// ---------------------------------------------------------------------
// 6. Redis Cache Invalidation
// ---------------------------------------------------------------------

function bigtree_clear_sitemap_cache() {
	delete_transient( 'bigtree_sitemap_index' );
	delete_transient( 'bigtree_sitemap_page' );
	delete_transient( 'bigtree_sitemap_product_ids' );
	delete_transient( 'bigtree_sitemap_terms_product_cat' );
	delete_transient( 'bigtree_sitemap_terms_collection' );
	wp_cache_delete( 'bigtree_lastmod_product_cat', 'bigtree_sitemaps' );
	wp_cache_delete( 'bigtree_lastmod_collection', 'bigtree_sitemaps' );

	$prod_pages = (int) get_option( 'bigtree_sitemap_product_page_count', 120 );
	for ( $i = 1; $i <= $prod_pages + 5; $i++ ) {
		delete_transient( 'bigtree_sitemap_product_' . $i );
	}

	$cat_pages = (int) get_option( 'bigtree_sitemap_product_cat_page_count', 15 );
	for ( $i = 1; $i <= $cat_pages + 3; $i++ ) {
		delete_transient( 'bigtree_sitemap_product_cat_' . $i );
	}

	$col_pages = (int) get_option( 'bigtree_sitemap_collection_page_count', 15 );
	for ( $i = 1; $i <= $col_pages + 3; $i++ ) {
		delete_transient( 'bigtree_sitemap_collection_' . $i );
	}
}

// Post/Page Lifecycle hooks
add_action( 'save_post_page', 'bigtree_clear_sitemap_cache' );
add_action( 'save_post_product', 'bigtree_clear_sitemap_cache' );
add_action( 'deleted_post', 'bigtree_clear_sitemap_cache' );
add_action( 'trashed_post', 'bigtree_clear_sitemap_cache' );

// Taxonomy Lifecycle hooks
add_action( 'created_product_cat', 'bigtree_clear_sitemap_cache' );
add_action( 'edited_product_cat', 'bigtree_clear_sitemap_cache' );
add_action( 'delete_product_cat', 'bigtree_clear_sitemap_cache' );
add_action( 'created_collection', 'bigtree_clear_sitemap_cache' );
add_action( 'edited_collection', 'bigtree_clear_sitemap_cache' );
add_action( 'delete_collection', 'bigtree_clear_sitemap_cache' );

// Clear cache & stamp current timestamp on Permalinks save
add_action( 'admin_init', 'bigtree_clear_sitemap_cache_on_permalink_save' );
function bigtree_clear_sitemap_cache_on_permalink_save() {
	if ( ! isset( $_POST['permalink_structure'] ) ) {
		return;
	}
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-permalink' ) ) {
		return;
	}
	
	// Stamp the exact time of permalink save as the new baseline product modified date
	update_option( 'bigtree_sitemap_min_product_lastmod_gmt', current_time( 'mysql', true ), false );
	bigtree_clear_sitemap_cache();
}
