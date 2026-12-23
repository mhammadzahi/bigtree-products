<?php
/**
 * BigTree Group – IndexNow (shop.bigtree-group.com)
 *
 * Tells Bing (which powers ChatGPT search and Copilot), Yandex, Seznam, Naver
 * and the other IndexNow engines when a public page changes, so they recrawl
 * it within minutes instead of waiting for the sitemap.
 *
 *  - Key file: /{BSI_KEY}.txt (IndexNow keys are public; the file proves
 *    ownership of the site).
 *  - Submits the URL of a product, page or post when it is published,
 *    updated, unpublished or trashed, and of a category, Selection/collection,
 *    brand or tag when it is created or edited.
 *  - Skips hidden products (exclude-from-catalog), private products, empty
 *    collections, and the cart, checkout and account pages (kept out of the
 *    sitemap and robots.txt too).
 *  - One batched request per page load, sent after the response; the same URL
 *    is not sent twice within 10 minutes (bulk imports stay cheap).
 *  - Only on the live host, never on a staging copy.
 *  - The last 30 submissions are kept in the option `bsi_indexnow_log`.
 *
 * Install: Snippets > Add New, paste everything below "<?php", "Run snippet
 * everywhere", Save and Activate. Then, optionally, add the site in Bing
 * Webmaster Tools to see the submitted URLs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

const BSI_KEY       = '7856bebc27adf0fa43c734007dee59a6';
const BSI_ENDPOINT  = 'https://api.indexnow.org/indexnow';
const BSI_LIVE_HOST = 'shop.bigtree-group.com';
const BSI_DEDUPE    = 10 * MINUTE_IN_SECONDS;
const BSI_MAX_URLS  = 10000; // IndexNow limit per request.

function bsi_is_live() {
	return BSI_LIVE_HOST === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
}

/* Key file ----------------------------------------------------------- */

add_action( 'parse_request', function () {
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	if ( BSI_KEY . '.txt' !== $path ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo BSI_KEY; // phpcs:ignore WordPress.Security.EscapeOutput -- constant hex string.
	exit;
}, 0 );

/* Queue ------------------------------------------------------------- */

function bsi_queue( $url ) {
	$url = (string) $url;
	if ( '' === $url || ! bsi_is_live() || BSI_LIVE_HOST !== strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) {
		return;
	}
	$GLOBALS['bsi_queue'][ $url ] = true;
	if ( ! has_action( 'shutdown', 'bsi_flush' ) ) {
		add_action( 'shutdown', 'bsi_flush', 20 );
	}
}

/** Whether a product carries noindex (hidden from the catalog). */
function bsi_product_excluded( $post_id ) {
	return has_term( 'exclude-from-catalog', 'product_visibility', $post_id );
}

/** Cart, checkout and My account: never submitted. */
function bsi_utility_page( $post_id ) {
	if ( ! function_exists( 'wc_get_page_id' ) ) {
		return false;
	}
	foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
		if ( (int) $post_id === (int) wc_get_page_id( $page ) ) {
			return true;
		}
	}
	return false;
}

/** Public address of a post, also while it is being unpublished. */
function bsi_public_url( WP_Post $post ) {
	$clone              = clone $post;
	$clone->post_status = 'publish';
	return get_permalink( $clone );
}

// Products: after WooCommerce has stored everything, visibility terms included.
$bsi_product_saved = function ( $product_id ) {
	$post = get_post( $product_id );
	if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return;
	}
	if ( bsi_product_excluded( $product_id ) ) {
		return;
	}
	bsi_queue( get_permalink( $post ) );
};
add_action( 'woocommerce_new_product', $bsi_product_saved, 20 );
add_action( 'woocommerce_update_product', $bsi_product_saved, 20 );

// Pages and posts: once per save.
add_action( 'wp_after_insert_post', function ( $post_id, $post ) {
	if ( ! $post instanceof WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( in_array( $post->post_type, array( 'page', 'post' ), true ) && 'publish' === $post->post_status && '' === $post->post_password && ! bsi_utility_page( $post_id ) ) {
		bsi_queue( get_permalink( $post ) );
	}
}, 20, 2 );

// Unpublished or trashed: the old address now 404s or redirects; ask engines to recrawl it.
add_action( 'transition_post_status', function ( $new, $old, $post ) {
	if ( 'publish' === $old && 'publish' !== $new && $post instanceof WP_Post && in_array( $post->post_type, array( 'product', 'page', 'post' ), true ) ) {
		$url = bsi_public_url( $post );
		bsi_queue( preg_replace( '~__trashed/?$~', '/', (string) $url ) );
	}
}, 10, 3 );

add_action( 'wp_trash_post', function ( $post_id ) {
	$post = get_post( $post_id );
	if ( $post && 'publish' === $post->post_status && in_array( $post->post_type, array( 'product', 'page', 'post' ), true ) ) {
		bsi_queue( get_permalink( $post ) );
	}
} );

// Archive pages.
$bsi_term_change = function ( $term_id, $tt_id, $taxonomy ) {
	if ( ! in_array( $taxonomy, array( 'product_cat', 'collection', 'product_brand', 'product_tag' ), true ) ) {
		return;
	}
	$term = get_term( $term_id, $taxonomy );
	if ( ! $term instanceof WP_Term ) {
		return;
	}
	if ( 'collection' === $taxonomy ) {
		$kids = get_term_children( $term->term_id, 'collection' );
		if ( ( is_wp_error( $kids ) || ! $kids ) && (int) $term->count < 1 ) {
			return; // Empty collection.
		}
	}
	$link = get_term_link( $term );
	if ( ! is_wp_error( $link ) ) {
		bsi_queue( $link );
	}
};
add_action( 'created_term', $bsi_term_change, 20, 3 );
add_action( 'edited_term', $bsi_term_change, 20, 3 );

/* Send -------------------------------------------------------------- */

function bsi_flush() {
	$urls = array_keys( isset( $GLOBALS['bsi_queue'] ) ? (array) $GLOBALS['bsi_queue'] : array() );
	$GLOBALS['bsi_queue'] = array();
	$send = array();
	foreach ( $urls as $url ) {
		$key = 'bsi_sent_' . md5( $url );
		if ( get_transient( $key ) ) {
			continue;
		}
		set_transient( $key, 1, BSI_DEDUPE );
		$send[] = $url;
	}
	if ( ! $send ) {
		return;
	}
	if ( function_exists( 'fastcgi_finish_request' ) ) {
		fastcgi_finish_request(); // Visitors and editors don't wait for the ping.
	}
	foreach ( array_chunk( $send, BSI_MAX_URLS ) as $chunk ) {
		$res = wp_remote_post( BSI_ENDPOINT, array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( array(
				'host'        => BSI_LIVE_HOST,
				'key'         => BSI_KEY,
				'keyLocation' => home_url( '/' . BSI_KEY . '.txt' ),
				'urlList'     => array_values( $chunk ),
			), JSON_UNESCAPED_SLASHES ),
		) );
		bsi_log( $chunk, is_wp_error( $res ) ? $res->get_error_message() : (int) wp_remote_retrieve_response_code( $res ) );
	}
}

function bsi_log( array $urls, $status ) {
	$log   = (array) get_option( 'bsi_indexnow_log', array() );
	$log[] = array(
		'time'   => gmdate( 'c' ),
		'status' => $status,
		'count'  => count( $urls ),
		'sample' => array_slice( $urls, 0, 3 ),
	);
	update_option( 'bsi_indexnow_log', array_slice( $log, -30 ), false );
}
