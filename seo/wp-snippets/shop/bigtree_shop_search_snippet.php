<?php
/**
 * BigTree Shop – product search (Relevanssi)
 *
 * Site search only matched product titles: searching "rug", "osta", "wool"
 * or "diamond" returned nothing. Relevanssi is set to index brands,
 * categories, collections and attributes, but its index held only each
 * product's title words: WooCommerce saves the post first and assigns the
 * terms afterwards, so Relevanssi indexed every product before it had any
 * terms, and never again.
 *
 * This snippet:
 *  1. Re-indexes a product in Relevanssi after WooCommerce has finished
 *     saving it (terms included), from the admin, the REST API or imports.
 *  2. Sends the Elementor search widgets' live results (header and search
 *     popup, query ID "my_relevanssi_live_search") through Relevanssi,
 *     products only. It replaces the inactive "Search Query for Collection
 *     names" snippet.
 *
 * Install: Snippets > Add New, paste everything below "<?php", "Run snippet
 * everywhere", Save and Activate. Then rebuild the index once
 * (Settings > Relevanssi > Indexing > Build the index).
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/* 1. Re-index products after WooCommerce saves them. */

function bts_search_queue_reindex( $product_id ) {
	$GLOBALS['bts_search_reindex'][ (int) $product_id ] = true;
	if ( ! has_action( 'shutdown', 'bts_search_run_reindex' ) ) {
		add_action( 'shutdown', 'bts_search_run_reindex' );
	}
}
add_action( 'woocommerce_new_product', 'bts_search_queue_reindex', 20 );
add_action( 'woocommerce_update_product', 'bts_search_queue_reindex', 20 );

function bts_search_run_reindex() {
	if ( empty( $GLOBALS['bts_search_reindex'] ) || ! function_exists( 'relevanssi_index_doc' ) ) {
		return;
	}
	$fields = function_exists( 'relevanssi_get_custom_fields' ) ? relevanssi_get_custom_fields() : '';
	foreach ( array_keys( $GLOBALS['bts_search_reindex'] ) as $id ) {
		try {
			relevanssi_index_doc( $id, true, $fields, true );
		} catch ( Throwable $e ) {
			continue;
		}
	}
	$GLOBALS['bts_search_reindex'] = array();
}

/* 2. Elementor live search results through Relevanssi, products only. */

add_action( 'elementor/query/my_relevanssi_live_search', function ( $query ) {
	$query->set( 'relevanssi', true );
	$query->set( 'post_type', 'product' );
	$query->set( 'post_status', 'publish' );
	$query->set( 'orderby', 'relevance' );
	$query->set( 'order', 'DESC' );
	$tax   = (array) $query->get( 'tax_query' );
	$tax[] = array(
		'taxonomy' => 'product_visibility',
		'field'    => 'name',
		'terms'    => array( 'exclude-from-search' ),
		'operator' => 'NOT IN',
	);
	$query->set( 'tax_query', $tax );
} );
