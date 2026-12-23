<?php
/**
 * BigTree Group – IndexNow (bigtree-group.com)
 *
 * Tells Bing (which powers ChatGPT search and Copilot), Yandex, Seznam, Naver
 * and the other IndexNow engines when a public page changes, so they recrawl
 * it within minutes instead of waiting for the sitemap.
 *
 *  - Key file: /{BGI_KEY}.txt (IndexNow keys are public; the file proves
 *    ownership of the site).
 *  - Submits the URL of a product, page or post when it is published,
 *    updated, unpublished or trashed, and of a category, Selection/collection,
 *    brand or tag when it is created or edited.
 *  - Skips what the "Noindex Thin Pages" snippet marks noindex: hidden
 *    products (exclude-from-catalog) and collections with fewer than 2
 *    products. Skips private products.
 *  - One batched request per page load, sent after the response; the same URL
 *    is not sent twice within 10 minutes (bulk imports stay cheap).
 *  - Only on the live host, never on a staging copy.
 *  - The last 30 submissions are kept in the option `bgi_indexnow_log`.
 *
 * Install: Snippets > Add New, paste everything below "<?php", "Run snippet
 * everywhere", Save and Activate. Then, optionally, add the site in Bing
 * Webmaster Tools to see the submitted URLs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

const BGI_KEY       = '19722c368c102cfce539eaa9f7d0bf33';
const BGI_ENDPOINT  = 'https://api.indexnow.org/indexnow';
const BGI_LIVE_HOST = 'bigtree-group.com';
const BGI_DEDUPE    = 10 * MINUTE_IN_SECONDS;
const BGI_MAX_URLS  = 10000; // IndexNow limit per request.

function bgi_is_live() {
	return BGI_LIVE_HOST === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/* Key file ----------------------------------------------------------- */

add_action( 'parse_request', function () {
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	if ( BGI_KEY . '.txt' !== $path ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo BGI_KEY; // phpcs:ignore WordPress.Security.EscapeOutput -- constant hex string.
	exit;
}, 0 );

/* Queue ------------------------------------------------------------- */

function bgi_queue( $url ) {
	$url = (string) $url;
	if ( '' === $url || ! bgi_is_live() || BGI_LIVE_HOST !== strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) {
		return;
	}
	$GLOBALS['bgi_queue'][ $url ] = true;
	if ( ! has_action( 'shutdown', 'bgi_flush' ) ) {
		add_action( 'shutdown', 'bgi_flush', 20 );
	}
}

/** Whether a product carries noindex (hidden from the catalog). */
function bgi_product_excluded( $post_id ) {
	return has_term( 'exclude-from-catalog', 'product_visibility', $post_id );
}

/** Public address of a post, also while it is being unpublished. */
function bgi_public_url( WP_Post $post ) {
	$clone              = clone $post;
	$clone->post_status = 'publish';
	return get_permalink( $clone );
}

// Products: after WooCommerce has stored everything, visibility terms included.
$bgi_product_saved = function ( $product_id ) {
	$post = get_post( $product_id );
	if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return;
	}
	if ( bgi_product_excluded( $product_id ) ) {
		return;
	}
	bgi_queue( get_permalink( $post ) );
};
add_action( 'woocommerce_new_product', $bgi_product_saved, 20 );
add_action( 'woocommerce_update_product', $bgi_product_saved, 20 );

// Pages and posts: once per save.
add_action( 'wp_after_insert_post', function ( $post_id, $post ) {
	if ( ! $post instanceof WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( in_array( $post->post_type, array( 'page', 'post' ), true ) && 'publish' === $post->post_status && '' === $post->post_password ) {
		bgi_queue( get_permalink( $post ) );
	}
}, 20, 2 );

// Unpublished or trashed: the old address now 404s or redirects; ask engines to recrawl it.
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'publish' === $old && 'publish' !== $new && $post instanceof WP_Post && in_array( $post->post_type, array( 'product', 'page', 'post' ), true ) ) {
		$url = bgi_public_url( $post );
		bgi_queue( preg_replace( '~__trashed/?$~', '/', (string) $url ) );
	}
}, 10, 3 );

add_action( 'wp_trash_post', function ( $post_id ) {
	$post = get_post( $post_id );
	if ( $post && 'publish' === $post->post_status && in_array( $post->post_type, array( 'product', 'page', 'post' ), true ) ) {
		bgi_queue( get_permalink( $post ) );
	}
} );

// Archive pages.
$bgi_term_change = function ( $term_id, $tt_id, $taxonomy ) {
	if ( ! in_array( $taxonomy, array( 'product_cat', 'collection', 'product_brand', 'product_tag' ), true ) ) {
		return;
	}
	$term = get_term( $term_id, $taxonomy );
	if ( ! $term instanceof WP_Term ) {
		return;
	}
	if ( 'collection' === $taxonomy ) {
		$kids = get_term_children( $term->term_id, 'collection' );
		if ( ( is_wp_error( $kids ) || ! $kids ) && (int) $term->count < 2 ) {
			return; // Noindexed thin collection.
		}
	}
	$link = get_term_link( $term );
	if ( ! is_wp_error( $link ) ) {
		bgi_queue( $link );
	}
};
add_action( 'created_term', $bgi_term_change, 20, 3 );
add_action( 'edited_term', $bgi_term_change, 20, 3 );

/* Send -------------------------------------------------------------- */

function bgi_flush() {
	$urls = array_keys( isset( $GLOBALS['bgi_queue'] ) ? (array) $GLOBALS['bgi_queue'] : array() );
	$GLOBALS['bgi_queue'] = array();
	$send = array();
	foreach ( $urls as $url ) {
		$key = 'bgi_sent_' . md5( $url );
		if ( get_transient( $key ) ) {
			continue;
		}
		set_transient( $key, 1, BGI_DEDUPE );
		$send[] = $url;
	}
	if ( ! $send ) {
		return;
	}
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request(); // Visitors and editors don't wait for the ping.
	}
	foreach ( array_chunk( $send, BGI_MAX_URLS ) as $chunk ) {
		$res = wp_remote_post( BGI_ENDPOINT, array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( array(
				'host'        => BGI_LIVE_HOST,
				'key'         => BGI_KEY,
				'keyLocation' => home_url( '/' . BGI_KEY . '.txt' ),
				'urlList'     => array_values( $chunk ),
			), JSON_UNESCAPED_SLASHES ),
		) );
		bgi_log( $chunk, is_wp_error( $res ) ? $res->get_error_message() : (int) wp_remote_retrieve_response_code( $res ) );
	}
}

function bgi_log( array $urls, $status ) {
	$log   = (array) get_option( 'bgi_indexnow_log', array() );
	$log[] = array(
		'time'   => gmdate( 'c' ),
		'status' => $status,
		'count'  => count( $urls ),
		'sample' => array_slice( $urls, 0, 3 ),
	);
	update_option( 'bgi_indexnow_log', array_slice( $log, -30 ), false );
}
