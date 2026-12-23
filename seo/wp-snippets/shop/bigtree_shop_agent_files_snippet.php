<?php
/**
 * BigTree Shop – Agent files & Markdown pages (shop.bigtree-group.com)
 *
 * Adds the "extra details for AI assistants" that describe things the store
 * really has. Needs the "BigTree Shop – AI & Search Readiness" snippet (#60)
 * for its bts_* helpers; does nothing without it.
 *
 *  1. Markdown version of every product, page, category, brand, collection,
 *     /shop/ and the home page, with YAML frontmatter (title, url, dates,
 *     author, price…). Two ways to get it:
 *       - add ".md" to the URL: /product/72-77-900.md, /shipping.md,
 *         /brand/osta.md, /index.md (home);
 *       - send "Accept: text/markdown" to the normal URL. Pages that the
 *         server delivers from its static cache (the home page) still answer
 *         HTML, so use /index.md for the home page.
 *     Each HTML page links to its Markdown version (<link rel="alternate"
 *     type="text/markdown"> and a Link header) and sends "Vary: Accept".
 *     Markdown responses are noindex and never written to the page cache.
 *  2. /AGENTS.md – how agents should read the catalog and the store's rules.
 *  3. /openapi.json – OpenAPI 3.1 description of the public, read-only part
 *     of the WooCommerce Store API (products, categories, brands, tags,
 *     attributes, price range).
 *  4. /.well-known/api-catalog – RFC 9727 API catalog pointing to it, and a
 *     Link: rel="api-catalog" header on every page.
 *  5. /.well-known/security.txt – RFC 9116 contact for security reports.
 *
 * Install: Snippets > Add New, paste everything below "<?php", "Run snippet
 * everywhere", Save and Activate. Then clear the Cache Enabler cache, so
 * cached pages pick up the new <link> tag.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/** security.txt: where security reports go, and when the file must be reviewed (RFC 9116 asks for < 1 year). */
const BTA_SECURITY_CONTACT = 'mailto:online@bigtree-group.com';
const BTA_SECURITY_EXPIRES = '2027-12-18T00:00:00Z';

const BTA_STORE_API      = '/wp-json/wc/store/v1';
const BTA_STORE_API_DOCS = 'https://developer.woocommerce.com/docs/apis/store-api/';

/** Paths served whole by this snippet (relative to the site root). */
const BTA_FILES = array(
	'AGENTS.md'                => 'text/markdown; charset=utf-8',
	'agents.md'                => 'text/markdown; charset=utf-8',
	'index.md'                 => 'text/markdown; charset=utf-8',
	'openapi.json'             => 'application/json; charset=utf-8',
	'.well-known/api-catalog'  => 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"',
	'.well-known/security.txt' => 'text/plain; charset=utf-8',
	'ai.txt'                   => 'text/plain; charset=utf-8',
);

/** Root-level ".md" files that are not Markdown versions of a page. */
const BTA_RESERVED_MD = array( 'AGENTS.md', 'agents.md', 'index.md', 'sitemap.md' );

function bta_ready() {
	return function_exists( 'bts_store' ) && function_exists( 'bts_md' ) && function_exists( 'wc_get_product' );
}

/** Request path without the leading/trailing slash and the WP sub-folder. */
function bta_request_path() {
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	$base = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) + 1 );
	}
	return rawurldecode( $path );
}

function bta_no_page_cache() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	add_filter( 'cache_enabler_bypass_cache', '__return_true' );
}

function bta_is_head() {
	return isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === strtoupper( $_SERVER['REQUEST_METHOD'] );
}

/** True when the Accept header ranks text/markdown above text/html. */
function bta_wants_markdown( $accept = null ) {
	if ( null === $accept ) {
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? (string) $_SERVER['HTTP_ACCEPT'] : '';
	}
	if ( false === stripos( $accept, 'text/markdown' ) ) {
		return false;
	}
	$q = array( 'md' => -1.0, 'html' => -1.0 );
	foreach ( explode( ',', $accept ) as $i => $part ) {
		$bits = array_map( 'trim', explode( ';', $part ) );
		$type = strtolower( array_shift( $bits ) );
		$val  = 1.0;
		foreach ( $bits as $b ) {
			if ( 0 === stripos( $b, 'q=' ) ) {
				$val = (float) substr( $b, 2 );
			}
		}
		$val -= $i / 1000; // Earlier entries win ties.
		if ( 'text/markdown' === $type ) {
			$q['md'] = max( $q['md'], $val );
		} elseif ( 'text/html' === $type || 'application/xhtml+xml' === $type ) {
			$q['html'] = max( $q['html'], $val );
		}
	}
	return $q['md'] > 0 && $q['md'] > $q['html'];
}

/* ------------------------------------------------------------------ */
/* 1. Whole files: AGENTS.md, index.md, openapi.json, .well-known/*     */
/* ------------------------------------------------------------------ */

add_action( 'parse_request', function () {
	$path = bta_request_path();
	if ( ! isset( BTA_FILES[ $path ] ) || ! bta_ready() ) {
		return;
	}
	bta_no_page_cache();
	try {
		switch ( $path ) {
			case 'AGENTS.md':
			case 'agents.md':
				$body = bta_agents_md();
				break;
			case 'index.md':
				$body = bta_home_md();
				break;
			case 'openapi.json':
				$body = wp_json_encode( bta_openapi(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
				break;
			case '.well-known/api-catalog':
				$body = wp_json_encode( bta_api_catalog(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
				break;
			case 'ai.txt':
				$body = bta_ai_txt();
				break;
			default:
				$body = bta_security_txt();
		}
	} catch ( Throwable $e ) {
		status_header( 503 );
		header( 'Retry-After: 300' );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: ' . BTA_FILES[ $path ] );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'Access-Control-Allow-Origin: *' );
	if ( 'index.md' === $path ) {
		header( 'Link: <' . esc_url_raw( home_url( '/' ) ) . '>; rel="canonical"', false );
		header( 'X-Robots-Tag: noindex, follow' );
	} elseif ( 0 !== strpos( $path, '.well-known/' ) ) {
		header( 'X-Robots-Tag: noindex, follow' );
	}
	if ( '.well-known/api-catalog' === $path ) {
		header( 'Link: <' . esc_url_raw( home_url( '/.well-known/api-catalog' ) ) . '>; rel="api-catalog"', false );
	}
	if ( ! bta_is_head() ) {
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- generated text/JSON.
	}
	exit;
}, 0 );

/* ------------------------------------------------------------------ */
/* 2. Markdown versions of pages                                        */
/* ------------------------------------------------------------------ */

// "/x/y.md" is parsed as "/x/y/" and answered in Markdown.
add_filter( 'do_parse_request', function ( $do ) {
	if ( is_admin() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return $do;
	}
	$path = bta_request_path();
	if ( '.md' !== substr( $path, -3 ) || in_array( $path, BTA_RESERVED_MD, true ) || isset( BTA_FILES[ $path ] ) ) {
		return $do;
	}
	$uri = wp_unslash( $_SERVER['REQUEST_URI'] );
	$qs  = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	$raw = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$raw = preg_replace( '~/?\.md$~i', '', $raw );
	if ( '' === trim( $raw, '/' ) ) {
		return $do;
	}
	$GLOBALS['bta_md_request']  = 'suffix';
	$_SERVER['REQUEST_URI'] = trailingslashit( $raw ) . ( '' !== $qs ? '?' . $qs : '' );
	bta_no_page_cache();
	return $do;
}, 0 );

/**
 * What the current query can be rendered as: [kind, object, html url], or null.
 * kind is one of home, shop, product, page, term.
 */
function bta_md_target() {
	if ( is_404() || is_search() || is_feed() || is_preview() ) {
		return null;
	}
	if ( is_front_page() ) {
		return array( 'home', null, home_url( '/' ) );
	}
	if ( function_exists( 'is_shop' ) && is_shop() ) {
		return array( 'shop', null, get_permalink( wc_get_page_id( 'shop' ) ) );
	}
	if ( is_singular( 'product' ) ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return null;
		}
		return array( 'product', $post, get_permalink( $post ) );
	}
	if ( is_page() ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return null;
		}
		$skip = array_map( 'intval', array(
			get_option( 'woocommerce_cart_page_id' ),
			get_option( 'woocommerce_checkout_page_id' ),
			get_option( 'woocommerce_myaccount_page_id' ),
		) );
		if ( in_array( (int) $post->ID, $skip, true ) || ( defined( 'BTS_SKIP_PAGE_SLUGS' ) && in_array( $post->post_name, BTS_SKIP_PAGE_SLUGS, true ) ) ) {
			return null;
		}
		return array( 'page', $post, get_permalink( $post ) );
	}
	if ( is_tax( array( 'product_cat', 'product_tag', 'product_brand', 'collection' ) ) ) {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return null;
		}
		$link = get_term_link( $term );
		return is_wp_error( $link ) ? null : array( 'term', $term, $link );
	}
	return null;
}

/** Markdown URL for an HTML URL: /a/b/ -> /a/b.md, home -> /index.md. */
function bta_md_url( $url ) {
	if ( untrailingslashit( $url ) === untrailingslashit( home_url( '/' ) ) ) {
		return home_url( '/index.md' );
	}
	$parts = explode( '?', $url, 2 );
	return untrailingslashit( $parts[0] ) . '.md' . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
}

add_action( 'template_redirect', function () {
	if ( is_admin() || ! bta_ready() ) {
		return;
	}
	$suffix = isset( $GLOBALS['bta_md_request'] );
	$accept = ! $suffix && bta_wants_markdown();
	$target = bta_md_target();

	if ( ! $suffix && ! $accept ) {
		// HTML page: point to the Markdown version.
		if ( $target && ! headers_sent() ) {
			header( 'Link: <' . esc_url_raw( bta_md_url( $target[2] ) ) . '>; rel="alternate"; type="text/markdown"', false );
			header( 'Vary: Accept', false );
		}
		return;
	}
	if ( ! $target ) {
		if ( $suffix ) {
			bta_send_markdown( "# Not found\n\nThere is no Markdown version of this address. Site map: " . home_url( '/sitemap.md' ) . "\n", 404, '' );
		}
		return; // Accept-negotiated request for something we don't render: normal HTML.
	}
	bta_no_page_cache();
	try {
		list( $kind, $obj, $url ) = $target;
		switch ( $kind ) {
			case 'home':
				$md = bta_home_md();
				break;
			case 'shop':
				$md = bta_shop_md( $url );
				break;
			case 'product':
				$md = bta_product_md( $obj, $url );
				break;
			case 'page':
				$md = bta_page_md( $obj, $url );
				break;
			default:
				$md = bta_term_md( $obj, $url );
		}
	} catch ( Throwable $e ) {
		if ( $suffix ) {
			status_header( 503 );
			header( 'Retry-After: 300' );
			exit;
		}
		return;
	}
	bta_send_markdown( $md, 200, $url );
}, 1 );

function bta_send_markdown( $md, $status, $canonical ) {
	status_header( $status );
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'Vary: Accept' );
	header( 'X-Robots-Tag: noindex, follow' );
	header( 'Cache-Control: public, max-age=3600' );
	if ( $canonical ) {
		header( 'Link: <' . esc_url_raw( $canonical ) . '>; rel="canonical"', false );
	}
	if ( ! bta_is_head() ) {
		echo $md; // phpcs:ignore WordPress.Security.EscapeOutput -- Markdown built from cleaned data.
	}
	exit;
}

add_action( 'wp_head', function () {
	if ( ! bta_ready() ) {
		return;
	}
	$target = bta_md_target();
	if ( $target ) {
		printf( '<link rel="alternate" type="text/markdown" title="Markdown" href="%s" />' . "\n", esc_url( bta_md_url( $target[2] ) ) );
	}
}, 4 );

// API catalog on every front-end response (RFC 9727 section 3).
add_action( 'send_headers', function () {
	if ( is_admin() || headers_sent() ) {
		return;
	}
	header( 'Link: <' . esc_url_raw( home_url( '/.well-known/api-catalog' ) ) . '>; rel="api-catalog"', false );
} );

/* ------------------------------------------------------------------ */
/* Markdown builders                                                    */
/* ------------------------------------------------------------------ */

/** YAML frontmatter; every value is JSON-encoded, which is valid YAML. */
function bta_frontmatter( array $fields ) {
	$out = array( '---' );
	foreach ( $fields as $k => $v ) {
		if ( null === $v || '' === $v || array() === $v ) {
			continue;
		}
		$out[] = $k . ': ' . wp_json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
	$out[] = '---';
	return implode( "\n", $out ) . "\n\n";
}

function bta_iso( $gmt ) {
	return ( $gmt && '0000-00-00 00:00:00' !== $gmt ) ? gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $gmt . ' UTC' ) ) : null;
}

function bta_money( $amount ) {
	return get_woocommerce_currency() . ' ' . number_format( (float) $amount, ( floor( (float) $amount ) == (float) $amount ) ? 0 : 2 );
}

/** Lines shared by every Markdown page: store terms and where to read more. */
function bta_store_terms_md() {
	$s   = bts_store();
	$out = array( '## Store terms', '' );
	$out[] = '- Prices in ' . get_woocommerce_currency() . ', excluding VAT.';
	$out[] = '- Delivery: United Arab Emirates only, 5–10 business days plus any product lead time. ' . bts_delivery_charge_text();
	$out[] = '- Returns: request within 7 days of delivery; unused items in original packaging; custom and made-to-order items are not returnable. Policy: ' . bts_returns_url();
	$out[] = '- Contact: ' . $s['email'] . ', ' . $s['phone'] . '.';
	return implode( "\n", $out ) . "\n";
}

/** Price span of a product as [min, max] (variations included), or null. */
function bta_price_span( WC_Product $p ) {
	if ( $p->is_type( 'variable' ) ) {
		$min = $p->get_variation_price( 'min', false );
		$max = $p->get_variation_price( 'max', false );
	} else {
		$min = $max = $p->get_price();
	}
	if ( '' === (string) $min || (float) $min <= 0 ) {
		return null;
	}
	return array( (float) $min, (float) $max );
}

function bta_price_text( WC_Product $p ) {
	$span = bta_price_span( $p );
	if ( ! $span ) {
		return '';
	}
	return $span[1] > $span[0] ? 'from ' . bta_money( $span[0] ) : bta_money( $span[0] );
}

function bta_brand( $id ) {
	$b = wp_get_post_terms( $id, 'product_brand', array( 'fields' => 'names' ) );
	return ( ! is_wp_error( $b ) && $b ) ? $b[0] : '';
}

function bta_product_md( WP_Post $post, $url ) {
	$p = wc_get_product( $post->ID );
	if ( ! $p ) {
		throw new RuntimeException( 'no product' );
	}
	$id    = $p->get_id();
	$name  = bts_clean( $p->get_name() );
	$brand = bta_brand( $id );
	list( $coll_path, ) = bts_product_collection( $id );
	$cats  = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) );
	$span  = bta_price_span( $p );
	$image = wp_get_attachment_image_url( $p->get_image_id(), 'full' );
	$desc  = (string) get_post_meta( $id, '_bigtree_meta_description', true );

	$md = bta_frontmatter( array(
		'title'        => $name,
		'description'  => $desc ? bts_clean( $desc ) : null,
		'url'          => $url,
		'type'         => 'product',
		'id'           => $id,
		'sku'          => $p->get_sku(),
		'brand'        => $brand,
		'collection'   => $coll_path,
		'categories'   => is_wp_error( $cats ) ? array() : array_map( 'bts_clean', $cats ),
		'currency'     => get_woocommerce_currency(),
		'price_min'    => $span ? $span[0] : null,
		'price_max'    => $span ? $span[1] : null,
		'prices_include_vat' => false,
		'availability' => $p->is_in_stock() ? 'InStock' : 'OutOfStock',
		'image'        => $image ? $image : null,
		'author'       => bts_store()['name'],
		'date'         => bta_iso( $post->post_date_gmt ),
		'modified'     => bta_iso( $post->post_modified_gmt ),
		'language'     => 'en',
		'store_api'    => home_url( BTA_STORE_API . '/products/' . $id ),
	) );

	$out   = array( '# ' . bts_md( $name ), '' );
	if ( $desc ) {
		$out[] = '> ' . bts_md( $desc );
		$out[] = '';
	}
	if ( $image ) {
		$out[] = '![' . bts_md( $name ) . '](' . $image . ')';
		$out[] = '';
	}

	$facts = array(
		'Brand'       => $brand,
		'Collection'  => $coll_path,
		'Price'       => $span ? ( $span[1] > $span[0] ? bta_money( $span[0] ) . '–' . bta_money( $span[1] ) : bta_money( $span[0] ) ) . ' (excl. VAT)' : '',
		'Availability' => $p->is_in_stock() ? 'In stock' : 'Out of stock',
		'Sizes'       => $p->get_attribute( 'pa_size' ),
		'Type'        => $p->get_attribute( 'pa_types' ),
		'Composition' => $p->get_attribute( 'pa_composition' ),
		'Colour'      => $p->get_attribute( 'pa_color' ),
		'Use'         => $p->get_attribute( 'pa_features' ),
		'Thickness'   => bts_meta( $id, 'thickness' ),
		'Backing'     => bts_meta( $id, 'backing' ),
		'Origin'      => bts_meta( $id, 'origin' ),
		'Lead time'   => bts_meta( $id, 'lead_time' ),
		'Warranty'    => bts_meta( $id, 'warranty' ),
		'SKU'         => $p->get_sku(),
	);
	$out[] = '## Details';
	$out[] = '';
	foreach ( $facts as $label => $val ) {
		$val = bts_md( $val );
		if ( '' !== $val ) {
			$out[] = '- ' . $label . ': ' . $val;
		}
	}
	$out[] = '';

	if ( $p->is_type( 'variable' ) ) {
		$rows = array();
		foreach ( $p->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( ! $v || 'publish' !== $v->get_status() || (float) $v->get_price() <= 0 ) {
				continue;
			}
			$label = bts_md( wc_get_formatted_variation( $v, true, false, false ) );
			$rows[] = '| ' . str_replace( '|', '/', $label ) . ' | ' . bta_money( $v->get_price() ) . ' | ' . ( $v->is_in_stock() ? 'In stock' : 'Out of stock' ) . ' | ' . str_replace( '|', '/', (string) $v->get_sku() ) . ' |';
		}
		if ( $rows ) {
			$out[] = '## Sizes and prices';
			$out[] = '';
			$out[] = '| Option | Price (excl. VAT) | Availability | SKU |';
			$out[] = '| --- | --- | --- | --- |';
			$out   = array_merge( $out, $rows );
			$out[] = '';
		}
	}

	$body = bta_html_to_md( $p->get_description() ? $p->get_description() : $p->get_short_description() );
	if ( '' !== $body ) {
		$out[] = '## Description';
		$out[] = '';
		$out[] = $body;
		$out[] = '';
	}
	$out[] = bta_store_terms_md();
	$out[] = 'Order online: ' . $url;
	return $md . implode( "\n", $out ) . "\n";
}

/** Rendered body of a page (Elementor or classic) as Markdown. */
function bta_page_md( WP_Post $post, $url ) {
	$html = '';
	if ( 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) && class_exists( '\Elementor\Plugin' ) ) {
		$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post->ID, false );
	}
	if ( '' === trim( wp_strip_all_tags( (string) $html ) ) ) {
		$html = apply_filters( 'the_content', $post->post_content );
	}
	$title = get_the_title( $post );
	$desc  = ( defined( 'BTS_PAGE_DESCRIPTIONS' ) && isset( BTS_PAGE_DESCRIPTIONS[ $post->post_name ] ) ) ? BTS_PAGE_DESCRIPTIONS[ $post->post_name ] : '';
	$body  = bta_html_to_md( $html, bts_clean( $title ) );

	$md = bta_frontmatter( array(
		'title'       => bts_clean( $title ),
		'description' => $desc,
		'url'         => $url,
		'type'        => 'page',
		'author'      => bts_store()['name'],
		'date'        => bta_iso( $post->post_date_gmt ),
		'modified'    => bta_iso( $post->post_modified_gmt ),
		'language'    => 'en',
	) );
	return $md . '# ' . bts_md( $title ) . "\n\n" . ( '' !== $body ? $body . "\n" : '' );
}

/** Visible, published products of a term (children included), by title. */
function bta_term_products( WP_Term $term, $limit = 500 ) {
	$ids = get_posts( array(
		'post_type'        => 'product',
		'post_status'      => 'publish',
		'fields'           => 'ids',
		'posts_per_page'   => $limit,
		'orderby'          => 'title',
		'order'            => 'ASC',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'tax_query'        => array(
			array( 'taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => true ),
			array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' ),
		),
	) );
	return array_filter( array_map( 'wc_get_product', $ids ) );
}

function bta_product_line( WC_Product $p ) {
	$bits = array_filter( array( bta_brand( $p->get_id() ), bta_price_text( $p ), $p->is_in_stock() ? '' : 'out of stock' ) );
	return '- [' . bts_md( $p->get_name() ) . '](' . get_permalink( $p->get_id() ) . ')' . ( $bits ? ': ' . implode( ', ', $bits ) : '' );
}

function bta_term_md( WP_Term $term, $url ) {
	$labels   = array( 'product_cat' => 'category', 'product_tag' => 'tag', 'product_brand' => 'brand', 'collection' => 'collection' );
	$products = bta_term_products( $term );
	$desc     = bts_clean( term_description( $term ) );
	$st       = bts_term_stats( $term );
	$parent   = $term->parent ? get_term( $term->parent, $term->taxonomy ) : null;

	$md = bta_frontmatter( array(
		'title'         => bts_clean( $term->name ),
		'description'   => $desc,
		'url'           => $url,
		'type'          => $labels[ $term->taxonomy ],
		'parent'        => ( $parent && ! is_wp_error( $parent ) ) ? bts_clean( $parent->name ) : null,
		'brands'        => $st['brands'],
		'product_count' => count( $products ),
		'author'        => bts_store()['name'],
		'language'      => 'en',
	) );

	$out = array( '# ' . bts_md( $term->name ), '' );
	if ( $desc ) {
		$out[] = bts_md( $desc );
		$out[] = '';
	}
	$kids = get_terms( array( 'taxonomy' => $term->taxonomy, 'parent' => $term->term_id, 'hide_empty' => true ) );
	$sub  = array();
	if ( ! is_wp_error( $kids ) ) {
		foreach ( $kids as $k ) {
			$n = bts_term_stats( $k )['count'];
			$l = get_term_link( $k );
			if ( $n && ! is_wp_error( $l ) ) {
				$sub[] = '- [' . bts_md( $k->name ) . '](' . bta_md_url( $l ) . '): ' . $n . ( 1 === $n ? ' product' : ' products' );
			}
		}
	}
	if ( $sub ) {
		$out[] = '## Sub-' . ( 'collection' === $term->taxonomy ? 'collections' : 'categories' );
		$out[] = '';
		$out   = array_merge( $out, $sub );
		$out[] = '';
	}
	$out[] = '## Products (' . count( $products ) . ')';
	$out[] = '';
	foreach ( $products as $p ) {
		$out[] = bta_product_line( $p );
	}
	$out[] = '';
	$out[] = 'Prices exclude VAT. Every product page has a Markdown version: add ".md" to its URL.';
	$out[] = '';
	$out[] = bta_store_terms_md();
	return $md . implode( "\n", $out );
}

function bta_shop_md( $url ) {
	$s  = bts_store();
	$md = bta_frontmatter( array(
		'title'       => 'Shop – ' . $s['name'],
		'description' => defined( 'BTS_PAGE_DESCRIPTIONS' ) ? BTS_PAGE_DESCRIPTIONS['shop'] : '',
		'url'         => $url,
		'type'        => 'catalog',
		'author'      => $s['name'],
		'language'    => 'en',
	) );
	$out = array( '# Shop', '' );
	if ( defined( 'BTS_PAGE_DESCRIPTIONS' ) ) {
		$out[] = BTS_PAGE_DESCRIPTIONS['shop'];
		$out[] = '';
	}
	foreach ( array( 'product_brand' => 'Brands', 'product_cat' => 'Categories', 'collection' => 'Collections' ) as $tax => $label ) {
		$lines = taxonomy_exists( $tax ) ? bts_term_tree_md( $tax ) : array();
		if ( $lines ) {
			$out[] = '## ' . $label;
			$out[] = '';
			$out   = array_merge( $out, $lines );
			$out[] = '';
		}
	}
	$out[] = 'Every product with prices, sizes and specifications: ' . home_url( '/llms-full.txt' );
	$out[] = '';
	$out[] = bta_store_terms_md();
	return $md . implode( "\n", $out );
}

function bta_home_md() {
	$s    = bts_store();
	$desc = defined( 'BTS_HOME_DESCRIPTION' ) ? BTS_HOME_DESCRIPTION : '';
	$md   = bta_frontmatter( array(
		'title'       => $s['name'],
		'description' => $desc,
		'url'         => home_url( '/' ),
		'type'        => 'website',
		'author'      => $s['name'],
		'publisher'   => $s['parent']['name'],
		'language'    => 'en',
	) );
	$out = array( '# ' . $s['name'], '' );
	if ( $desc ) {
		$out[] = '> ' . $desc;
		$out[] = '';
	}
	$out[] = $s['name'] . ' is the online store of [' . $s['parent']['name'] . '](' . $s['parent']['url'] . '), an interiors company in Dubai. Showroom and office: ' . $s['street'] . ', ' . $s['city'] . '.';
	$out[] = '';
	$out[] = '## Shop';
	$out[] = '';
	$out[] = '- [All products](' . bta_md_url( get_permalink( wc_get_page_id( 'shop' ) ) ) . ')';
	foreach ( array( 'product_brand' => 'Brands', 'product_cat' => 'Categories' ) as $tax => $label ) {
		$lines = taxonomy_exists( $tax ) ? bts_term_tree_md( $tax ) : array();
		if ( $lines ) {
			$out[] = '';
			$out[] = '### ' . $label;
			$out[] = '';
			$out   = array_merge( $out, $lines );
		}
	}
	$out[] = '';
	$out[] = '## Customer service';
	$out[] = '';
	foreach ( array( 'shipping', 'refund-and-returns-policy', 'contact-us', 'company', 'terms-of-use', 'privacy-policy' ) as $slug ) {
		$pg = get_page_by_path( $slug );
		if ( $pg && 'publish' === $pg->post_status ) {
			$out[] = '- [' . bts_md( get_the_title( $pg ) ) . '](' . bta_md_url( get_permalink( $pg ) ) . ')';
		}
	}
	$out[] = '';
	$out[] = bta_store_terms_md();
	$out[] = '## For AI assistants';
	$out[] = '';
	$out[] = '- [AGENTS.md](' . home_url( '/AGENTS.md' ) . '): how to read the catalog and the store rules';
	$out[] = '- [llms.txt](' . home_url( '/llms.txt' ) . ') · [llms-full.txt](' . home_url( '/llms-full.txt' ) . ') · [sitemap.md](' . home_url( '/sitemap.md' ) . ')';
	$out[] = '- [OpenAPI description of the Store API](' . home_url( '/openapi.json' ) . ')';
	return $md . implode( "\n", $out ) . "\n";
}

/* ------------------------------------------------------------------ */
/* HTML -> Markdown                                                     */
/* ------------------------------------------------------------------ */

/**
 * Small HTML-to-Markdown converter for page and product content: headings,
 * paragraphs, lists, links, images with alt text, bold/italic, line breaks.
 * Layout wrappers are flattened; scripts, forms and icons are dropped.
 * $drop_heading: a heading with this text is left out (the page title).
 */
function bta_html_to_md( $html, $drop_heading = '' ) {
	$html = trim( (string) $html );
	if ( '' === $html || ! class_exists( 'DOMDocument' ) ) {
		return bts_clean( $html );
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="bta-root">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$root = $doc->getElementById( 'bta-root' );
	if ( ! $root ) {
		return bts_clean( $html );
	}
	$blocks = array();
	bta_md_blocks( $root, $blocks, 0 );

	$out  = array();
	$seen = array();
	$drop = mb_strtolower( trim( $drop_heading ) );
	foreach ( $blocks as $b ) {
		$b = trim( $b );
		if ( '' === $b ) {
			continue;
		}
		$plain = mb_strtolower( trim( preg_replace( '/^#+\s*/', '', $b ) ) );
		if ( $drop && 0 === strpos( $b, '#' ) && $plain === $drop ) {
			$drop = ''; // Only the first copy of the title.
			continue;
		}
		// Elementor repeats blocks for desktop/mobile; keep the first copy.
		if ( isset( $seen[ $b ] ) && mb_strlen( $b ) > 3 ) {
			continue;
		}
		$seen[ $b ] = true;
		$out[]      = $b;
	}
	return implode( "\n\n", $out );
}

const BTA_SKIP_TAGS  = array( 'script', 'style', 'noscript', 'svg', 'form', 'input', 'select', 'textarea', 'button', 'iframe', 'video', 'audio', 'template', 'head', 'nav' );
const BTA_BLOCK_TAGS = array( 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'figure', 'figcaption', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'dl', 'dt', 'dd', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'hr', 'pre' );

function bta_md_blocks( DOMNode $node, array &$blocks, $depth ) {
	$inline = '';
	foreach ( $node->childNodes as $child ) {
		if ( XML_TEXT_NODE === $child->nodeType || ! in_array( strtolower( $child->nodeName ), BTA_BLOCK_TAGS, true ) ) {
			$inline .= bta_md_inline( $child );
			continue;
		}
		if ( '' !== trim( $inline ) ) {
			$blocks[] = bta_md_squash( $inline );
		}
		$inline = '';
		$tag    = strtolower( $child->nodeName );
		if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
			$text = trim( str_replace( '**', '', bta_md_squash( bta_md_inline_children( $child ) ) ) );
			if ( '' !== $text ) {
				$blocks[] = str_repeat( '#', max( 2, (int) $m[1] ) ) . ' ' . $text;
			}
		} elseif ( 'p' === $tag || 'figcaption' === $tag || 'dt' === $tag || 'dd' === $tag ) {
			$blocks[] = bta_md_squash( bta_md_inline_children( $child ) );
		} elseif ( 'ul' === $tag || 'ol' === $tag ) {
			$items = array();
			$n     = 0;
			foreach ( $child->childNodes as $li ) {
				if ( 'li' !== strtolower( $li->nodeName ) ) {
					continue;
				}
				$text = bta_md_squash( bta_md_inline_children( $li ) );
				if ( '' !== $text ) {
					$items[] = ( 'ol' === $tag ? ( ++$n ) . '.' : '-' ) . ' ' . $text;
				}
			}
			if ( $items ) {
				$blocks[] = implode( "\n", $items );
			}
		} elseif ( 'blockquote' === $tag ) {
			$text = bta_md_squash( bta_md_inline_children( $child ) );
			if ( '' !== $text ) {
				$blocks[] = '> ' . $text;
			}
		} elseif ( 'hr' === $tag ) {
			continue;
		} elseif ( 'pre' === $tag ) {
			$blocks[] = "```text\n" . trim( $child->textContent ) . "\n```";
		} elseif ( 'tr' === $tag ) {
			$cells = array();
			foreach ( $child->childNodes as $cell ) {
				if ( in_array( strtolower( $cell->nodeName ), array( 'td', 'th' ), true ) ) {
					$cells[] = bta_md_squash( bta_md_inline_children( $cell ) );
				}
			}
			$cells = array_filter( $cells, 'strlen' );
			if ( $cells ) {
				$blocks[] = implode( ' – ', $cells );
			}
		} elseif ( $depth < 60 ) {
			bta_md_blocks( $child, $blocks, $depth + 1 );
		}
	}
	if ( '' !== trim( $inline ) ) {
		$blocks[] = bta_md_squash( $inline );
	}
}

function bta_md_inline_children( DOMNode $node ) {
	$s = '';
	foreach ( $node->childNodes as $c ) {
		$s .= bta_md_inline( $c );
	}
	return $s;
}

function bta_md_inline( DOMNode $node ) {
	if ( XML_TEXT_NODE === $node->nodeType ) {
		return str_replace( array( '[', ']' ), array( '(', ')' ), $node->nodeValue );
	}
	if ( XML_ELEMENT_NODE !== $node->nodeType ) {
		return '';
	}
	/** @var DOMElement $node */
	$tag = strtolower( $node->nodeName );
	if ( in_array( $tag, BTA_SKIP_TAGS, true ) ) {
		return '';
	}
	if ( $node->hasAttribute( 'aria-hidden' ) && 'true' === $node->getAttribute( 'aria-hidden' ) ) {
		return '';
	}
	switch ( $tag ) {
		case 'br':
			return "\n";
		case 'img':
			$alt = trim( $node->getAttribute( 'alt' ) );
			$src = $node->getAttribute( 'src' );
			if ( '' === $alt || '' === $src || 0 === strpos( $src, 'data:' ) ) {
				return '';
			}
			return ' ![' . str_replace( array( '[', ']' ), '', $alt ) . '](' . esc_url_raw( $src ) . ') ';
		case 'a':
			$text = trim( bta_md_squash( bta_md_inline_children( $node ) ) );
			$href = trim( $node->getAttribute( 'href' ) );
			if ( '' === $text ) {
				return '';
			}
			if ( '' === $href || '#' === $href[0] || 0 === stripos( $href, 'javascript:' ) ) {
				return $text;
			}
			return '[' . $text . '](' . esc_url_raw( $href ) . ')';
		case 'strong':
		case 'b':
			$t = trim( bta_md_inline_children( $node ) );
			return '' === $t ? '' : ' **' . $t . '** ';
		case 'em':
		case 'i':
			$t = trim( bta_md_inline_children( $node ) );
			return '' === $t ? '' : ' *' . $t . '* ';
		case 'code':
			return '`' . trim( $node->textContent ) . '`';
		case 'span':
			if ( $node->hasAttribute( 'data-to-value' ) ) { // Elementor counter.
				return $node->getAttribute( 'data-to-value' );
			}
			return bta_md_inline_children( $node );
		default:
			if ( in_array( $tag, BTA_BLOCK_TAGS, true ) ) { // Block inside inline: flatten.
				return ' ' . bta_md_inline_children( $node ) . ' ';
			}
			return bta_md_inline_children( $node );
	}
}

function bta_md_squash( $s ) {
	$s = html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
	$s = str_replace( "\xC2\xA0", ' ', $s );
	$lines = array_map( function ( $l ) {
		return trim( preg_replace( '/[ \t\r]+/u', ' ', $l ) );
	}, explode( "\n", $s ) );
	$s = implode( "  \n", array_filter( $lines, 'strlen' ) );
	$s = preg_replace( '/\*\*\s*\*\*/', '', $s );
	return trim( preg_replace( '/ +([,.;:!?])/', '$1', $s ) );
}

/* ------------------------------------------------------------------ */
/* 3. AGENTS.md                                                         */
/* ------------------------------------------------------------------ */

function bta_agents_md() {
	$s      = bts_store();
	$api    = home_url( BTA_STORE_API );
	$brands = get_terms( array( 'taxonomy' => 'product_brand', 'hide_empty' => true, 'fields' => 'names' ) );
	$brands = is_wp_error( $brands ) ? '' : bts_list( array_map( 'bts_clean', $brands ) );

	$o   = array();
	$o[] = '# AGENTS.md – ' . $s['name'];
	$o[] = '';
	$o[] = 'Guidance for AI agents and assistants that read ' . untrailingslashit( $s['url'] ) . ' or help people shop on it.';
	$o[] = '';
	$o[] = '## About the store';
	$o[] = '';
	$o[] = $s['name'] . ' is the online store of ' . $s['parent']['name'] . ' (' . $s['parent']['url'] . '), an interiors company in Dubai, UAE. It sells designer rugs and outdoor products' . ( $brands ? ' by ' . $brands : '' ) . '.';
	$o[] = '';
	$o[] = bta_store_terms_md();
	$o[] = '- Payment: credit and debit card, on the checkout page.';
	$o[] = '- Project, trade and contract enquiries, or delivery outside the UAE: ' . $s['parent']['name'] . ', ' . $s['parent']['url'] . 'contact-us/';
	$o[] = '';
	$o[] = '## Reading the catalog';
	$o[] = '';
	$o[] = '- ' . home_url( '/llms.txt' ) . ': summary and key links.';
	$o[] = '- ' . home_url( '/llms-full.txt' ) . ': every product with price, sizes and specifications.';
	$o[] = '- ' . home_url( '/sitemap.md' ) . ': every page, brand, category, collection and product.';
	$o[] = '- Markdown version of any page: add `.md` to its URL (' . home_url( '/product/72-77-900.md' ) . ', ' . home_url( '/shipping.md' ) . ', home: ' . home_url( '/index.md' ) . '), or request the page with `Accept: text/markdown`. Each file starts with YAML frontmatter.';
	$o[] = '- ' . get_post_type_archive_feed_link( 'product' ) . ': RSS feed of the newest products.';
	$o[] = '- Product pages carry schema.org Product JSON-LD with offers, shipping and return policy.';
	$o[] = '';
	$o[] = '## Store API (public, read-only use)';
	$o[] = '';
	$o[] = 'The WooCommerce Store API needs no key for catalog reads. Description: ' . home_url( '/openapi.json' ) . ' (OpenAPI 3.1); API catalog: ' . home_url( '/.well-known/api-catalog' ) . '; reference: ' . BTA_STORE_API_DOCS;
	$o[] = '';
	$o[] = '```http';
	$o[] = 'GET ' . $api . '/products?search=wool&per_page=20';
	$o[] = 'GET ' . $api . '/products?brand=osta&orderby=price&order=asc';
	$o[] = 'GET ' . $api . '/products/72-77-900';
	$o[] = 'GET ' . $api . '/products/categories';
	$o[] = '```';
	$o[] = '';
	$o[] = '- Prices are strings in minor units: with `currency_minor_unit` 2, `"76200"` is AED 762.00.';
	$o[] = '- A variable product lists its `variations` (one per size). Request `/products/{variation id}` for the price of one size.';
	$o[] = '- Lists are paged: `per_page` up to 100; the total is in the `X-WP-Total` header.';
	$o[] = '';
	$o[] = '## Rules';
	$o[] = '';
	$o[] = '- Quote prices, sizes, stock and delivery terms from the live data above. Do not guess or reuse old figures; say that prices exclude VAT.';
	$o[] = '- Do not place orders or enter payment details for a person. The customer reviews the cart and pays on the checkout page.';
	$o[] = '- Do not create accounts, post reviews or submit forms for a person without their explicit request.';
	$o[] = '- Keep request rates modest and cache what you fetch.';
	$o[] = '- This store offers no MCP server, OAuth login or agent checkout protocol.';
	$o[] = '';
	$o[] = '## Contact';
	$o[] = '';
	$o[] = '- Customers: ' . $s['email'] . ', ' . $s['phone'] . ', ' . home_url( '/contact-us/' );
	$o[] = '- Security reports: ' . home_url( '/.well-known/security.txt' );
	return implode( "\n", $o ) . "\n";
}

/* ------------------------------------------------------------------ */
/* 4. OpenAPI + API catalog                                             */
/* ------------------------------------------------------------------ */

function bta_openapi() {
	$s   = bts_store();
	$ref = function ( $name ) {
		return array( '$ref' => '#/components/schemas/' . $name );
	};
	$list = function ( $name ) use ( $ref ) {
		return array(
			'description' => 'OK',
			'headers'     => array(
				'X-WP-Total'      => array( 'description' => 'Total number of items.', 'schema' => array( 'type' => 'integer' ) ),
				'X-WP-TotalPages' => array( 'description' => 'Total number of pages.', 'schema' => array( 'type' => 'integer' ) ),
			),
			'content'     => array( 'application/json' => array( 'schema' => array( 'type' => 'array', 'items' => $ref( $name ) ) ) ),
		);
	};
	$one = function ( $name ) use ( $ref ) {
		return array( 'description' => 'OK', 'content' => array( 'application/json' => array( 'schema' => $ref( $name ) ) ) );
	};
	$p = function ( $name, $in, $type, $desc, $extra = array() ) {
		return array_merge( array( 'name' => $name, 'in' => $in, 'required' => 'path' === $in, 'description' => $desc, 'schema' => array( 'type' => $type ) ), $extra );
	};
	$paging = array(
		array( '$ref' => '#/components/parameters/page' ),
		array( '$ref' => '#/components/parameters/per_page' ),
	);
	$taxlist = function ( $what, $schema ) use ( $list, $paging ) {
		return array( 'get' => array(
			'summary'     => 'List product ' . $what,
			'operationId' => 'list' . ucfirst( str_replace( ' ', '', $what ) ),
			'parameters'  => $paging,
			'responses'   => array( '200' => $list( $schema ) ),
		) );
	};
	$notfound = array( 'description' => 'Not found', 'content' => array( 'application/json' => array( 'schema' => $ref( 'Error' ) ) ) );

	$term = array(
		'type'       => 'object',
		'properties' => array(
			'id'          => array( 'type' => 'integer' ),
			'name'        => array( 'type' => 'string', 'description' => 'May contain HTML entities, e.g. &amp;.' ),
			'slug'        => array( 'type' => 'string' ),
			'description' => array( 'type' => 'string' ),
			'parent'      => array( 'type' => 'integer' ),
			'count'       => array( 'type' => 'integer' ),
		),
	);
	$term_page = $term;
	$term_page['properties']['permalink'] = array( 'type' => 'string', 'format' => 'uri' );
	$term_page['properties']['image']     = array( 'type' => array( 'object', 'null' ) );

	return array(
		'openapi'      => '3.1.0',
		'info'         => array(
			'title'       => $s['name'] . ' Store API (catalog)',
			'version'     => 'v1',
			'summary'     => 'Read-only product catalog of ' . untrailingslashit( $s['url'] ) . '.',
			'description' => 'The public, read-only catalog endpoints of the WooCommerce Store API on ' . untrailingslashit( $s['url'] ) . '. No authentication. Prices are strings in minor units of the currency (AED, currency_minor_unit 2: "76200" = AED 762.00) and exclude VAT. Delivery is to the United Arab Emirates only. Cart and checkout endpoints exist but are for the store\'s own pages and are not described here. Guidance for agents: ' . home_url( '/AGENTS.md' ),
			'contact'     => array( 'name' => $s['name'], 'email' => $s['email'], 'url' => home_url( '/contact-us/' ) ),
		),
		'externalDocs' => array( 'description' => 'WooCommerce Store API reference', 'url' => BTA_STORE_API_DOCS ),
		'servers'      => array( array( 'url' => home_url( BTA_STORE_API ) ) ),
		'security'     => array(),
		'tags'         => array( array( 'name' => 'Products' ), array( 'name' => 'Taxonomies' ) ),
		'paths'        => array(
			'/products'                               => array( 'get' => array(
				'tags'        => array( 'Products' ),
				'summary'     => 'List or search products',
				'operationId' => 'listProducts',
				'parameters'  => array_merge( $paging, array(
					$p( 'search', 'query', 'string', 'Full-text search.' ),
					$p( 'slug', 'query', 'string', 'Product slug(s), comma-separated.' ),
					$p( 'sku', 'query', 'string', 'SKU(s), comma-separated.' ),
					$p( 'category', 'query', 'string', 'Category id(s) or slug(s), comma-separated.' ),
					$p( 'brand', 'query', 'string', 'Brand id(s) or slug(s), comma-separated, e.g. osta, ldp, ligne-pure, mazu.' ),
					$p( 'tag', 'query', 'string', 'Tag id(s) or slug(s), comma-separated.' ),
					$p( 'type', 'query', 'string', 'Product type.', array( 'schema' => array( 'type' => 'string', 'enum' => array( 'simple', 'variable', 'variation', 'grouped', 'external' ) ) ) ),
					$p( 'min_price', 'query', 'string', 'Minimum price, in minor units.' ),
					$p( 'max_price', 'query', 'string', 'Maximum price, in minor units.' ),
					$p( 'stock_status', 'query', 'array', 'Stock status filter.', array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'instock', 'outofstock', 'onbackorder' ) ) ), 'style' => 'form', 'explode' => true ) ),
					$p( 'catalog_visibility', 'query', 'string', 'Use "catalog" to get only products shown in the shop.', array( 'schema' => array( 'type' => 'string', 'enum' => array( 'any', 'visible', 'catalog', 'search', 'hidden' ) ) ) ),
					$p( 'include', 'query', 'string', 'Only these product ids, comma-separated.' ),
					$p( 'exclude', 'query', 'string', 'Leave out these product ids, comma-separated.' ),
					$p( 'orderby', 'query', 'string', 'Sort key.', array( 'schema' => array( 'type' => 'string', 'enum' => array( 'date', 'modified', 'id', 'include', 'title', 'slug', 'price', 'popularity', 'rating', 'menu_order' ), 'default' => 'date' ) ) ),
					$p( 'order', 'query', 'string', 'Sort direction.', array( 'schema' => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ), 'default' => 'desc' ) ) ),
				) ),
				'responses'   => array( '200' => $list( 'Product' ) ),
			) ),
			'/products/{idOrSlug}'                    => array( 'get' => array(
				'tags'        => array( 'Products' ),
				'summary'     => 'Get one product or variation by id or slug',
				'operationId' => 'getProduct',
				'parameters'  => array( array( 'name' => 'idOrSlug', 'in' => 'path', 'required' => true, 'description' => 'Product or variation id, or product slug (e.g. 72-77-900).', 'schema' => array( 'oneOf' => array( array( 'type' => 'integer' ), array( 'type' => 'string' ) ) ) ) ),
				'responses'   => array( '200' => $one( 'Product' ), '404' => $notfound ),
			) ),
			'/products/categories'                    => array( 'get' => array_merge( $taxlist( 'categories', 'Category' )['get'], array( 'tags' => array( 'Taxonomies' ) ) ) ),
			'/products/categories/{id}'               => array( 'get' => array(
				'tags'        => array( 'Taxonomies' ),
				'summary'     => 'Get one product category',
				'operationId' => 'getCategory',
				'parameters'  => array( $p( 'id', 'path', 'integer', 'Category id.' ) ),
				'responses'   => array( '200' => $one( 'Category' ), '404' => $notfound ),
			) ),
			'/products/brands'                        => array( 'get' => array_merge( $taxlist( 'brands', 'Category' )['get'], array( 'tags' => array( 'Taxonomies' ) ) ) ),
			'/products/brands/{identifier}'           => array( 'get' => array(
				'tags'        => array( 'Taxonomies' ),
				'summary'     => 'Get one brand by id or slug',
				'operationId' => 'getBrand',
				'parameters'  => array( $p( 'identifier', 'path', 'string', 'Brand id or slug.' ) ),
				'responses'   => array( '200' => $one( 'Category' ), '404' => $notfound ),
			) ),
			'/products/tags'                          => array( 'get' => array_merge( $taxlist( 'tags', 'Term' )['get'], array( 'tags' => array( 'Taxonomies' ) ) ) ),
			'/products/attributes'                    => array( 'get' => array(
				'tags'        => array( 'Taxonomies' ),
				'summary'     => 'List product attributes (Size, Color, Composition…)',
				'operationId' => 'listAttributes',
				'responses'   => array( '200' => $list( 'Attribute' ) ),
			) ),
			'/products/attributes/{attribute_id}/terms' => array( 'get' => array(
				'tags'        => array( 'Taxonomies' ),
				'summary'     => 'List the terms of one attribute',
				'operationId' => 'listAttributeTerms',
				'parameters'  => array_merge( array( $p( 'attribute_id', 'path', 'integer', 'Attribute id from /products/attributes.' ) ), $paging ),
				'responses'   => array( '200' => $list( 'Term' ), '404' => $notfound ),
			) ),
			'/products/collection-data'               => array( 'get' => array(
				'tags'        => array( 'Products' ),
				'summary'     => 'Price range and counts for a product query',
				'description' => 'Accepts the same filters as /products.',
				'operationId' => 'getCollectionData',
				'parameters'  => array(
					$p( 'calculate_price_range', 'query', 'boolean', 'Return min and max price.' ),
					$p( 'calculate_stock_status_counts', 'query', 'boolean', 'Return counts per stock status.' ),
					$p( 'category', 'query', 'string', 'Category id(s) or slug(s).' ),
					$p( 'brand', 'query', 'string', 'Brand id(s) or slug(s).' ),
					$p( 'search', 'query', 'string', 'Full-text search.' ),
				),
				'responses'   => array( '200' => $one( 'CollectionData' ) ),
			) ),
		),
		'components'   => array(
			'parameters' => array(
				'page'     => array( 'name' => 'page', 'in' => 'query', 'schema' => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ) ),
				'per_page' => array( 'name' => 'per_page', 'in' => 'query', 'schema' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 10 ) ),
			),
			'schemas'    => array(
				'Product'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'                => array( 'type' => 'integer' ),
						'name'              => array( 'type' => 'string' ),
						'slug'              => array( 'type' => 'string' ),
						'parent'            => array( 'type' => 'integer', 'description' => 'Parent product id for a variation, else 0.' ),
						'type'              => array( 'type' => 'string' ),
						'variation'         => array( 'type' => 'string', 'description' => 'Attributes of a variation, e.g. "Size: 160x230 cm".' ),
						'permalink'         => array( 'type' => 'string', 'format' => 'uri' ),
						'sku'               => array( 'type' => 'string' ),
						'short_description' => array( 'type' => 'string', 'description' => 'HTML.' ),
						'description'       => array( 'type' => 'string', 'description' => 'HTML.' ),
						'on_sale'           => array( 'type' => 'boolean' ),
						'prices'            => $ref( 'Prices' ),
						'images'            => array( 'type' => 'array', 'items' => $ref( 'Image' ) ),
						'categories'        => array( 'type' => 'array', 'items' => $ref( 'TermRef' ) ),
						'tags'              => array( 'type' => 'array', 'items' => $ref( 'TermRef' ) ),
						'brands'            => array( 'type' => 'array', 'items' => $ref( 'TermRef' ) ),
						'attributes'        => array( 'type' => 'array', 'items' => $ref( 'ProductAttribute' ) ),
						'variations'        => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'         => array( 'type' => 'integer' ),
									'attributes' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'name' => array( 'type' => 'string' ), 'value' => array( 'type' => 'string' ) ) ) ),
								),
							),
						),
						'is_purchasable'    => array( 'type' => 'boolean' ),
						'is_in_stock'       => array( 'type' => 'boolean' ),
						'is_on_backorder'   => array( 'type' => 'boolean' ),
						'average_rating'    => array( 'type' => 'string' ),
						'review_count'      => array( 'type' => 'integer' ),
					),
				),
				'Prices'         => array(
					'type'        => 'object',
					'description' => 'Amounts are strings in minor units.',
					'properties'  => array(
						'price'               => array( 'type' => 'string' ),
						'regular_price'       => array( 'type' => 'string' ),
						'sale_price'          => array( 'type' => 'string' ),
						'price_range'         => array( 'type' => array( 'object', 'null' ), 'properties' => array( 'min_amount' => array( 'type' => 'string' ), 'max_amount' => array( 'type' => 'string' ) ) ),
						'currency_code'       => array( 'type' => 'string', 'examples' => array( 'AED' ) ),
						'currency_minor_unit' => array( 'type' => 'integer', 'examples' => array( 2 ) ),
					),
				),
				'Image'          => array(
					'type'       => 'object',
					'properties' => array(
						'id'        => array( 'type' => 'integer' ),
						'src'       => array( 'type' => 'string', 'format' => 'uri' ),
						'thumbnail' => array( 'type' => 'string', 'format' => 'uri' ),
						'alt'       => array( 'type' => 'string' ),
						'name'      => array( 'type' => 'string' ),
					),
				),
				'TermRef'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'   => array( 'type' => 'integer' ),
						'name' => array( 'type' => 'string' ),
						'slug' => array( 'type' => 'string' ),
						'link' => array( 'type' => 'string', 'format' => 'uri' ),
					),
				),
				'ProductAttribute' => array(
					'type'       => 'object',
					'properties' => array(
						'id'             => array( 'type' => 'integer' ),
						'name'           => array( 'type' => 'string' ),
						'taxonomy'       => array( 'type' => 'string' ),
						'has_variations' => array( 'type' => 'boolean' ),
						'terms'          => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => array( 'id' => array( 'type' => 'integer' ), 'name' => array( 'type' => 'string' ), 'slug' => array( 'type' => 'string' ) ) ) ),
					),
				),
				'Term'           => $term,
				'Category'       => $term_page,
				'Attribute'      => array(
					'type'       => 'object',
					'properties' => array(
						'id'           => array( 'type' => 'integer' ),
						'name'         => array( 'type' => 'string' ),
						'taxonomy'     => array( 'type' => 'string' ),
						'type'         => array( 'type' => 'string' ),
						'order'        => array( 'type' => 'string' ),
						'has_archives' => array( 'type' => 'boolean' ),
						'count'        => array( 'type' => 'integer' ),
					),
				),
				'CollectionData' => array(
					'type'       => 'object',
					'properties' => array(
						'price_range'         => array( 'type' => array( 'object', 'null' ), 'properties' => array( 'min_price' => array( 'type' => 'string' ), 'max_price' => array( 'type' => 'string' ), 'currency_code' => array( 'type' => 'string' ), 'currency_minor_unit' => array( 'type' => 'integer' ) ) ),
						'stock_status_counts' => array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'object', 'properties' => array( 'status' => array( 'type' => 'string' ), 'count' => array( 'type' => 'integer' ) ) ) ),
					),
				),
				'Error'          => array(
					'type'       => 'object',
					'properties' => array(
						'code'    => array( 'type' => 'string' ),
						'message' => array( 'type' => 'string' ),
						'data'    => array( 'type' => 'object' ),
					),
				),
			),
		),
	);
}

/** RFC 9727 linkset. */
function bta_api_catalog() {
	$api = home_url( BTA_STORE_API );
	return array(
		'linkset' => array(
			array(
				'anchor' => home_url( '/.well-known/api-catalog' ),
				'item'   => array( array( 'href' => $api, 'title' => bts_store()['name'] . ' Store API (catalog, read-only)' ) ),
			),
			array(
				'anchor'       => $api,
				'service-desc' => array( array( 'href' => home_url( '/openapi.json' ), 'type' => 'application/vnd.oai.openapi+json;version=3.1' ) ),
				'service-doc'  => array(
					array( 'href' => BTA_STORE_API_DOCS, 'type' => 'text/html' ),
					array( 'href' => home_url( '/AGENTS.md' ), 'type' => 'text/markdown' ),
				),
			),
		),
	);
}

/* ------------------------------------------------------------------ */
/* 5. security.txt                                                      */
/* ------------------------------------------------------------------ */

/**
 * Spawning ai.txt: the owner allows the public store's text and images to be
 * used in AI datasets, model training included (decided 2026-12-18).
 * Account, cart and checkout pages are excluded, as in robots.txt.
 */
function bta_ai_txt() {
	$s = bts_store();
	return implode( "\n", array(
		'# ai.txt – ' . $s['name'] . ' (' . untrailingslashit( home_url( '/' ) ) . ')',
		'# Spawning ai.txt (https://site.spawning.ai/spawning-ai-txt): permissions for',
		'# using this site\'s text and media in AI and machine-learning datasets,',
		'# including model training. The public store may be used; account, cart',
		'# and checkout pages may not.',
		'# Contact: ' . preg_replace( '/^mailto:/', '', BTA_SECURITY_CONTACT ),
		'',
		'User-Agent: *',
		'Allow: /',
		'Disallow: /wp-admin/',
		'Disallow: /cart/',
		'Disallow: /checkout/',
		'Disallow: /my-account/',
		'',
	) );
}

function bta_security_txt() {
	return implode( "\n", array(
		'Contact: ' . BTA_SECURITY_CONTACT,
		'Expires: ' . BTA_SECURITY_EXPIRES,
		'Preferred-Languages: en',
		'Canonical: ' . home_url( '/.well-known/security.txt' ),
		'',
	) );
}
