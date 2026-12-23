<?php
/**
 * BigTree Group – Agent files & product Markdown (bigtree-group.com)
 *
 * Works alongside Elementor "Agent Ready", which already serves /index.md,
 * Markdown versions of pages, /openapi.json, /.well-known/api-catalog and
 * the other discovery files. This snippet adds what it doesn't cover:
 *
 *  1. Markdown versions of products, with their full specifications
 *     (Elementor's version of a product page is frontmatter only, because
 *     product pages are built from a template). No prices: the catalog is a
 *     B2B library and prices are given by quotation.
 *  2. Markdown versions of category, Selection/collection, brand and tag
 *     pages (Elementor answers 404 for these): sub-categories and the list of
 *     products, 300 per part (?part=2 for the next 300).
 *     Both: add ".md" to the URL, or send "Accept: text/markdown". Product and
 *     archive pages link to their Markdown version (<link rel="alternate">,
 *     Link header) and send "Vary: Accept". Markdown is noindex and never
 *     written to the page cache.
 *  3. /AGENTS.md (and /agents.md): how agents should use the site, and its
 *     rules (no published prices; quotations, samples and orders through the
 *     trade team).
 *  4. /.well-known/security.txt (RFC 9116) and /ai.txt (Spawning: AI
 *     dataset and training use allowed, except account/cart/checkout).
 *  5. /sitemap.md (every page, category, brand, Selection and collection,
 *     with Markdown links), /llms-full.txt (AGENTS.md, the same tree with
 *     descriptions, and the policies in full) and /auth.md (reading needs no
 *     sign-in; agents don't create accounts; the Merchant MCP is for staff).
 *     sitemap.md and llms-full.txt are cached 6 hours, and rebuilt sooner
 *     when a page or catalog term changes. Thin collections (no
 *     sub-collections, fewer than 2 products) are left out, as in the XML
 *     sitemap.
 *
 * Install: Snippets > Add New, paste everything below "<?php", "Run snippet
 * everywhere", Save and Activate.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

const BGA_ORG = array(
	'name'    => 'BigTree Group',
	'email'   => 'info@bigtree-group.com',
	'phone'   => '+971 4 341 3334',
	'address' => 'Single Business Tower, Office 2703A, 27th Floor, Business Bay, Dubai, United Arab Emirates',
	'hours'   => 'Monday–Friday, 9:00–19:00 UAE time',
	'contact' => '/contact-us/',
	'shop'    => 'https://shop.bigtree-group.com/',
	'regions' => 'the GCC (Saudi Arabia, the UAE, Qatar, Kuwait, Bahrain, Oman), Egypt, Jordan, Iraq and key African markets',
);

const BGA_SECURITY_CONTACT = 'mailto:info@bigtree-group.com';
const BGA_SECURITY_EXPIRES = '2027-12-18T00:00:00Z';

/** Products listed per part of a category / collection Markdown page. */
const BGA_PART_SIZE = 300;
const BGA_CACHE_TTL = 6 * HOUR_IN_SECONDS;

/**
 * Product specification fields: [meta key, label, attribute fallback].
 * Shown in this order; empty and "n/a" values are skipped.
 */
const BGA_SPECS = array(
	array( 'type', 'Type', 'pa_types' ),
	array( 'composition', 'Composition', 'pa_composition' ),
	array( 'primary_material', 'Primary material', '' ),
	array( 'secondary_material', 'Secondary material', '' ),
	array( 'primary_finish', 'Primary finish', '' ),
	array( 'secondary_finish', 'Secondary finish', '' ),
	array( 'color', 'Colour', 'pa_color' ),
	array( 'size', 'Size', 'pa_size' ),
	array( 'thickness', 'Thickness', '' ),
	array( 'weight', 'Weight', '' ),
	array( 'backing', 'Backing', '' ),
	array( 'application', 'Application', 'pa_application' ),
	array( 'project', 'Project types', '' ),
	array( 'environment', 'Environment', '' ),
	array( '', 'Features', 'pa_features' ),
	array( 'durability', 'Durability', '' ),
	array( 'flame_retardant', 'Fire performance', '' ),
	array( 'color_fastness', 'Colour fastness', '' ),
	array( 'color_resistance', 'Light fastness', '' ),
	array( 'piling', 'Pilling', '' ),
	array( 'seam_slippage', 'Seam slippage', '' ),
	array( 'weather_resistance', 'Weather resistance', '' ),
	array( 'antibacterial', 'Antibacterial', '' ),
	array( 'Lighting', 'Lighting', '' ),
	array( 'other_certifications', 'Certifications', '' ),
	array( 'origin', 'Origin', '' ),
	array( 'minimum_order_quantity', 'Minimum order', '' ),
	array( 'lead_time', 'Lead time', '' ),
	array( 'warranty', 'Warranty', '' ),
	array( 'available_only_for', 'Available only in', '' ),
	array( 'maintenance_&_care', 'Care', '' ),
	array( 'note', 'Notes', '' ),
);

const BGA_TERM_TAXES = array( 'product_cat' => 'category', 'collection' => 'collection', 'product_brand' => 'brand', 'product_tag' => 'tag' );

/* ------------------------------------------------------------------ */
/* Helpers                                                              */
/* ------------------------------------------------------------------ */

function bga_clean( $html ) {
	$t = wp_strip_all_tags( strip_shortcodes( (string) $html ), false );
	$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	$t = preg_replace( '/[ \t\x{00A0}]+/u', ' ', $t );
	return trim( preg_replace( '/\s*\n\s*/', "\n", $t ) );
}

function bga_line( $s ) {
	return trim( preg_replace( '/\s+/u', ' ', bga_clean( $s ) ) );
}

function bga_md( $s ) {
	return str_replace( array( '[', ']' ), array( '(', ')' ), bga_line( $s ) );
}

function bga_is_blank( $v ) {
	return '' === $v || in_array( strtolower( $v ), array( 'n/a', 'na', '-', 'none', 'null' ), true );
}

function bga_meta( $id, $key ) {
	$v = get_post_meta( $id, $key, true );
	if ( is_array( $v ) ) {
		$v = implode( ', ', array_filter( array_map( 'strval', $v ), 'strlen' ) );
	}
	$v = bga_clean( $v );
	return bga_is_blank( $v ) ? '' : $v;
}

function bga_request_path() {
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	$base = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) + 1 );
	}
	return rawurldecode( $path );
}

function bga_no_page_cache() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	add_filter( 'cache_enabler_bypass_cache', '__return_true' );
}

function bga_is_head() {
	return isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === strtoupper( $_SERVER['REQUEST_METHOD'] );
}

function bga_iso( $gmt ) {
	return ( $gmt && '0000-00-00 00:00:00' !== $gmt ) ? gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $gmt . ' UTC' ) ) : null;
}

/** True when the Accept header ranks text/markdown above text/html. */
function bga_wants_markdown( $accept = null ) {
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
		$val -= $i / 1000;
		if ( 'text/markdown' === $type ) {
			$q['md'] = max( $q['md'], $val );
		} elseif ( 'text/html' === $type || 'application/xhtml+xml' === $type ) {
			$q['html'] = max( $q['html'], $val );
		}
	}
	return $q['md'] > 0 && $q['md'] > $q['html'];
}

function bga_frontmatter( array $fields ) {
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

/** Markdown URL for an HTML URL: /a/b/ -> /a/b.md (query string kept). */
function bga_md_url( $url ) {
	$parts = explode( '?', $url, 2 );
	return untrailingslashit( $parts[0] ) . '.md' . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
}

/** URL prefixes whose ".md" versions this snippet answers (products and archives). */
function bga_md_prefixes() {
	$wc    = (array) get_option( 'woocommerce_permalinks', array() );
	$bases = array(
		! empty( $wc['product_base'] ) ? $wc['product_base'] : 'product',
		! empty( $wc['category_base'] ) ? $wc['category_base'] : 'product-category',
		! empty( $wc['tag_base'] ) ? $wc['tag_base'] : 'product-tag',
	);
	foreach ( array( 'collection', 'product_brand' ) as $tax ) {
		$t = get_taxonomy( $tax );
		if ( $t && ! empty( $t->rewrite['slug'] ) ) {
			$bases[] = $t->rewrite['slug'];
		}
	}
	$out = array();
	foreach ( $bases as $b ) {
		$b = trim( preg_replace( '~%[^%]+%~', '', (string) $b ), '/' );
		if ( '' !== $b ) {
			$out[] = $b . '/';
		}
	}
	return array_unique( $out );
}

/* ------------------------------------------------------------------ */
/* 3–4. AGENTS.md and security.txt                                      */
/* ------------------------------------------------------------------ */

add_action( 'parse_request', function () {
	$path  = bga_request_path();
	$files = array(
		'AGENTS.md'                => 'text/markdown; charset=utf-8',
		'agents.md'                => 'text/markdown; charset=utf-8',
		'.well-known/security.txt' => 'text/plain; charset=utf-8',
		'ai.txt'                   => 'text/plain; charset=utf-8',
	);
	if ( ! isset( $files[ $path ] ) ) {
		return;
	}
	bga_no_page_cache();
	try {
		if ( 'ai.txt' === $path ) {
			$body = bga_ai_txt();
		} else {
			$body = ( '.well-known/security.txt' === $path ) ? bga_security_txt() : bga_agents_md();
		}
	} catch ( Throwable $e ) {
		status_header( 503 );
		header( 'Retry-After: 300' );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: ' . $files[ $path ] );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'Access-Control-Allow-Origin: *' );
	if ( '.well-known/security.txt' !== $path ) {
		header( 'X-Robots-Tag: noindex, follow' );
	}
	if ( ! bga_is_head() ) {
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- generated text.
	}
	exit;
}, 0 );

/**
 * Spawning ai.txt: the owner allows the public catalog's text and images to
 * be used in AI datasets, model training included (decided 2026-12-18).
 * Account, cart and checkout pages are excluded, as in robots.txt.
 */
function bga_ai_txt() {
	return implode( "\n", array(
		'# ai.txt – ' . BGA_ORG['name'] . ' (' . untrailingslashit( home_url( '/' ) ) . ')',
		'# Spawning ai.txt (https://site.spawning.ai/spawning-ai-txt): permissions for',
		'# using this site\'s text and media in AI and machine-learning datasets,',
		'# including model training. The public catalog may be used; account, cart',
		'# and checkout pages may not.',
		'# Contact: ' . BGA_ORG['email'],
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

function bga_security_txt() {
	return implode( "\n", array(
		'Contact: ' . BGA_SECURITY_CONTACT,
		'Expires: ' . BGA_SECURITY_EXPIRES,
		'Preferred-Languages: en',
		'Canonical: ' . home_url( '/.well-known/security.txt' ),
		'',
	) );
}

function bga_agents_md() {
	$o   = BGA_ORG;
	$h   = function ( $p ) {
		return home_url( $p );
	};
	$out = array(
		'# AGENTS.md – ' . $o['name'],
		'',
		'Guidance for AI agents and assistants that read ' . untrailingslashit( home_url( '/' ) ) . ' or help people specify products from it.',
		'',
		'## About the site',
		'',
		$o['name'] . ' (Dubai, UAE) runs this B2B sourcing library and specification platform: contract and outdoor furniture, architectural lighting, leathers, performance fabrics, wallcoverings, floor coverings, objects and fine art for hospitality, contract, workplace, healthcare and residential projects. It supplies projects across ' . $o['regions'] . '.',
		'',
		'## What this site is for',
		'',
		'- Finding products and their technical data: composition, size, weight, fire performance, abrasion (Martindale), colour and light fastness, pilling, origin, minimum order quantity, lead time, care.',
		'- Comparing colours and finishes within a series, and browsing brand Selections and their collections.',
		'- Starting a quotation, sample request or project enquiry with the trade team.',
		'',
		'## Prices and ordering',
		'',
		'- Prices are not published. Products are quoted per project, according to quantity, finish and delivery location. Never state or estimate a price.',
		'- Quotations, samples, lead times, custom sizes and trade accounts: ' . $h( $o['contact'] ) . ', ' . $o['email'] . ', ' . $o['phone'] . ' (' . $o['hours'] . ').',
		'- Some products are available only in certain countries; their Markdown page says so ("Available only in").',
		'- To buy selected rugs and planters online with published AED prices (UAE delivery only), see the retail store: ' . $o['shop'],
		'',
		'## Reading the catalog',
		'',
		'- ' . $h( '/llms.txt' ) . ': summary of departments, Selections and sectors.',
		'- ' . $h( '/llms-full.txt' ) . ': this guide plus every department, category, brand, Selection and collection with its description, and the store policies in full.',
		'- ' . $h( '/sitemap.md' ) . ': every page, category, brand, Selection and collection, with links to their Markdown versions.',
		'- Markdown version of any page: add `.md` to its URL, or send `Accept: text/markdown`. Products: ' . $h( '/product/novi-side-table-s-beige.md' ) . '; categories: ' . $h( '/product-category/fabrics.md' ) . '; Selections and collections: ' . $h( '/collection/dk-selection.md' ) . '; home: ' . $h( '/index.md' ) . '. Each file starts with YAML frontmatter. Long category lists come in parts of ' . BGA_PART_SIZE . ' products (`?part=2`).',
		'- Site search: ' . $h( '/?s=boucle&post_type=product' ),
		'- XML sitemap: ' . $h( '/sitemap_index.xml' ),
		'- Read-only REST endpoints: ' . $h( '/openapi.json' ) . ' and ' . $h( '/.well-known/api-catalog' ) . '. The WooCommerce Store API (' . $h( '/wp-json/wc/store/v1/products' ) . ') lists products with categories, brands and images; its price fields are empty because prices are not published.',
		'',
		'## Rules',
		'',
		'- Quote specifications from the product page or its Markdown version; do not infer fire ratings or certifications that are not listed.',
		'- Do not submit the contact or partner forms for a person without their explicit request and review.',
		'- Keep request rates modest and cache what you fetch.',
		'- Reading this site needs no sign-in. Do not create accounts or sign in for a person; see ' . $h( '/auth.md' ) . '.',
		'',
		'## Contact',
		'',
		'- ' . $o['name'] . ', ' . $o['address'] . '.',
		'- ' . $o['email'] . ', ' . $o['phone'] . ', ' . $h( $o['contact'] ),
		'- Security reports: ' . $h( '/.well-known/security.txt' ),
	);
	return implode( "\n", $out ) . "\n";
}

/* ------------------------------------------------------------------ */
/* 5. /sitemap.md, /llms-full.txt, /auth.md                             */
/* ------------------------------------------------------------------ */

/** Bump to discard the cached sitemap.md and llms-full.txt after a code change. */
const BGA_GEN_VERSION = 2;

add_action( 'parse_request', function () {
	$path  = bga_request_path();
	$files = array(
		'sitemap.md'    => array( 'text/markdown; charset=utf-8', 'bga_build_sitemap_md', true ),
		'llms-full.txt' => array( 'text/plain; charset=utf-8', 'bga_build_llms_full', true ),
		'auth.md'       => array( 'text/markdown; charset=utf-8', 'bga_auth_md', false ),
	);
	if ( ! isset( $files[ $path ] ) ) {
		return;
	}
	bga_no_page_cache();
	list( $type, $builder, $cached ) = $files[ $path ];
	try {
		$body = $cached ? bga_cached( $path, $builder ) : call_user_func( $builder );
	} catch ( Throwable $e ) {
		status_header( 503 );
		header( 'Retry-After: 300' );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: ' . $type );
	header( 'Cache-Control: public, max-age=3600' );
	header( 'Access-Control-Allow-Origin: *' );
	header( 'X-Robots-Tag: noindex, follow' );
	if ( ! bga_is_head() ) {
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- generated text.
	}
	exit;
}, 0 );

function bga_gen_key( $name ) {
	return 'bga_gen_' . md5( $name ) . '_' . BGA_GEN_VERSION;
}

function bga_cached( $name, $builder ) {
	$body = get_transient( bga_gen_key( $name ) );
	if ( is_string( $body ) && '' !== $body ) {
		return $body;
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- some hosts disable it.
	}
	$body = call_user_func( $builder );
	set_transient( bga_gen_key( $name ), $body, BGA_CACHE_TTL );
	return $body;
}

function bga_flush_generated() {
	delete_transient( bga_gen_key( 'sitemap.md' ) );
	delete_transient( bga_gen_key( 'llms-full.txt' ) );
}

$bga_term_flush = function ( $term_id, $tt_id, $taxonomy ) {
	if ( isset( BGA_TERM_TAXES[ $taxonomy ] ) ) {
		bga_flush_generated();
	}
};
add_action( 'created_term', $bga_term_flush, 10, 3 );
add_action( 'edited_term', $bga_term_flush, 10, 3 );
add_action( 'delete_term', $bga_term_flush, 10, 3 );
add_action( 'save_post_page', 'bga_flush_generated' );

function bga_trim( $s, $max ) {
	$s = bga_md( $s );
	if ( mb_strlen( $s ) <= $max ) {
		return $s;
	}
	$cut = mb_substr( $s, 0, $max );
	$sp  = mb_strrpos( $cut, ' ' );
	return rtrim( false !== $sp && $sp > $max * 0.6 ? mb_substr( $cut, 0, $sp ) : $cut, " ,.;:–-" ) . '…';
}

/** Published pages people read (not cart, checkout or account). Front page first. */
function bga_public_pages() {
	$skip  = array_map( 'intval', array(
		get_option( 'woocommerce_cart_page_id' ),
		get_option( 'woocommerce_checkout_page_id' ),
		get_option( 'woocommerce_myaccount_page_id' ),
	) );
	$front = (int) get_option( 'page_on_front' );
	$out   = array();
	foreach ( get_pages( array( 'post_status' => 'publish', 'sort_column' => 'post_title' ) ) as $pg ) {
		if ( in_array( (int) $pg->ID, $skip, true ) || '' !== $pg->post_password ) {
			continue;
		}
		$row = array(
			'title' => $front === (int) $pg->ID ? 'Home' : bga_md( get_the_title( $pg ) ),
			'url'   => get_permalink( $pg ),
			'md'    => $front === (int) $pg->ID ? home_url( '/index.md' ) : bga_md_url( get_permalink( $pg ) ),
		);
		if ( $front === (int) $pg->ID ) {
			array_unshift( $out, $row );
		} else {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * Terms of a taxonomy in tree order, as [term, depth]. Leaves without
 * products are skipped, and leaf collections with fewer than 2 products
 * (noindexed by the "noindex thin pages" snippet).
 */
function bga_term_tree( $taxonomy ) {
	$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return array();
	}
	$kids = array();
	foreach ( $terms as $t ) {
		$kids[ (int) $t->parent ][] = $t;
	}
	$min  = 'collection' === $taxonomy ? 2 : 1;
	$rows = array();
	$walk = function ( $parent, $depth ) use ( &$walk, &$kids, &$rows, $min ) {
		if ( empty( $kids[ $parent ] ) ) {
			return;
		}
		usort( $kids[ $parent ], function ( $a, $b ) {
			return strnatcasecmp( $a->name, $b->name );
		} );
		foreach ( $kids[ $parent ] as $t ) {
			if ( 'uncategorized' === $t->slug || ( empty( $kids[ (int) $t->term_id ] ) && (int) $t->count < $min ) ) {
				continue;
			}
			$rows[] = array( $t, $depth );
			$walk( (int) $t->term_id, $depth + 1 );
		}
	};
	$walk( 0, 0 );
	return $rows;
}

/** Markdown list lines for a term tree; $desc = max description length (0 = none). */
function bga_term_lines( $taxonomy, $desc ) {
	$lines = array();
	foreach ( bga_term_tree( $taxonomy ) as $row ) {
		list( $t, $depth ) = $row;
		$link = get_term_link( $t );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$line = str_repeat( '  ', $depth ) . '- [' . bga_md( $t->name ) . '](' . $link . ') ([Markdown](' . bga_md_url( $link ) . '))';
		$text = $desc ? bga_trim( term_description( $t ), $desc ) : '';
		$lines[] = $line . ( '' !== $text ? ': ' . $text : '' );
	}
	return $lines;
}

function bga_visible_product_count() {
	$q = new WP_Query( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'fields'         => 'ids',
		'posts_per_page' => 1,
		'tax_query'      => array(
			array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' ),
		),
	) );
	return (int) $q->found_posts;
}

/** Taxonomy sections shared by sitemap.md and llms-full.txt. */
function bga_term_sections( $desc_long, $desc_short ) {
	$out = array();
	foreach ( array(
		'product_cat'   => array( 'Product categories', $desc_long ),
		'product_brand' => array( 'Brands', $desc_long ),
		'collection'    => array( 'Selections and collections', $desc_short ),
	) as $tax => $info ) {
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$lines = bga_term_lines( $tax, $info[1] );
		if ( $lines ) {
			$out[] = '## ' . $info[0];
			$out[] = '';
			$out   = array_merge( $out, $lines );
			$out[] = '';
		}
	}
	return $out;
}

function bga_build_sitemap_md() {
	$o     = BGA_ORG;
	$count = bga_visible_product_count();
	$out   = array(
		'# ' . $o['name'] . ' – Sitemap',
		'',
		'> Every public page, product category, brand, Selection and collection of ' . untrailingslashit( home_url( '/' ) ) . ', each with a link to its Markdown version. Summary: ' . home_url( '/llms.txt' ) . '. Full guide with descriptions: ' . home_url( '/llms-full.txt' ) . '. XML sitemap: ' . home_url( '/sitemap_index.xml' ) . '.',
		'',
		'## Pages',
		'',
	);
	foreach ( bga_public_pages() as $pg ) {
		$out[] = '- [' . $pg['title'] . '](' . $pg['url'] . ') ([Markdown](' . $pg['md'] . '))';
	}
	$out[] = '';
	$out   = array_merge( $out, bga_term_sections( 0, 0 ) );
	$out[] = '## Products';
	$out[] = '';
	$out[] = number_format( $count ) . ' products. Each category, brand and collection Markdown page above lists its products, ' . BGA_PART_SIZE . ' per part (`?part=2` for the next), linking to each product\'s Markdown version with full specifications. Every product URL is also in the XML sitemap: ' . home_url( '/sitemap_index.xml' ) . '.';
	return implode( "\n", $out ) . "\n";
}

function bga_build_llms_full() {
	$o      = BGA_ORG;
	$agents = explode( "\n", bga_agents_md() );
	$agents = array_slice( $agents, 4 ); // Drop the AGENTS.md title, intro and blank line.
	$out    = array(
		'# ' . $o['name'] . ' – Full guide for AI assistants',
		'',
		'> ' . $o['name'] . ' (Dubai, UAE) runs ' . untrailingslashit( home_url( '/' ) ) . ', a B2B sourcing library and specification platform for contract furniture, lighting, fabrics, leathers, wallcoverings and floor coverings. Prices are not published: products are quoted per project.',
		'',
		'Generated ' . gmdate( 'Y-m-d' ) . ' from the live site: ' . number_format( bga_visible_product_count() ) . ' products. Short version: ' . home_url( '/llms.txt' ) . '. Links only: ' . home_url( '/sitemap.md' ) . '.',
		'',
	);
	$out = array_merge( $out, $agents );
	$out[] = '';
	$out   = array_merge( $out, bga_term_sections( 400, 200 ) );

	$policies = array(
		'Terms and conditions' => (int) get_option( 'woocommerce_terms_page_id' ),
		'Refunds and returns'  => (int) get_option( 'woocommerce_refund_returns_page_id' ),
		'Privacy policy'       => (int) get_option( 'wp_page_for_privacy_policy' ),
	);
	$sections = array();
	foreach ( $policies as $label => $pid ) {
		$pg = $pid ? get_post( $pid ) : null;
		if ( ! $pg || 'publish' !== $pg->post_status ) {
			continue;
		}
		// post_content holds Elementor's plain-HTML copy of the page.
		$text = bga_html_to_md( strip_shortcodes( $pg->post_content ), get_the_title( $pg ) );
		if ( '' === trim( $text ) ) {
			continue;
		}
		$sections[] = '### ' . $label;
		$sections[] = '';
		$sections[] = 'Source: ' . get_permalink( $pg );
		$sections[] = '';
		$sections[] = preg_replace( '/^(#{1,4}) /m', '#### ', $text );
		$sections[] = '';
	}
	if ( $sections ) {
		$out[] = '## Policies';
		$out[] = '';
		$out   = array_merge( $out, $sections );
	}
	return implode( "\n", $out ) . "\n";
}

function bga_auth_md() {
	$o = BGA_ORG;
	$h = function ( $p ) {
		return home_url( $p );
	};
	return implode( "\n", array(
		'# Authentication – ' . $o['name'],
		'',
		'How AI agents should treat sign-in on ' . untrailingslashit( $h( '/' ) ) . '.',
		'',
		'## Reading the site: no sign-in',
		'',
		'Everything public is readable without credentials: pages and their Markdown versions (add `.md` to a URL), ' . $h( '/llms.txt' ) . ', ' . $h( '/llms-full.txt' ) . ', ' . $h( '/sitemap.md' ) . ', ' . $h( '/AGENTS.md' ) . ', ' . $h( '/openapi.json' ) . ', the WooCommerce Store API (' . $h( '/wp-json/wc/store/v1/products' ) . ') and the UCP catalog (' . $h( '/.well-known/ucp' ) . ').',
		'',
		'## Customer accounts',
		'',
		'- Accounts at ' . $h( '/my-account/' ) . ' are for people. Agents must not register, sign in or submit forms for a person without their explicit request and review.',
		'- No account is needed for a quotation, samples or a project enquiry: ' . $o['email'] . ', ' . $o['phone'] . ', ' . $h( $o['contact'] ) . '.',
		'',
		'## Store management (Merchant MCP)',
		'',
		'- The MCP server at ' . $h( '/wp-json/mcp/mcp-adapter-default-server' ) . ' is for authorized store management by BigTree staff.',
		'- It accepts WordPress Application Passwords that the site owner issues to a named user. There is no self-service sign-up.',
		'- Machine-readable details: ' . $h( '/.well-known/auth.md' ) . ' and ' . $h( '/.well-known/api-catalog' ) . '.',
		'',
	) ) . "\n";
}

/* ------------------------------------------------------------------ */
/* 1–2. Markdown versions of products and archives                      */
/* ------------------------------------------------------------------ */

// "/product/x.md" is parsed as "/product/x/" and answered in Markdown.
add_filter( 'do_parse_request', function ( $do ) {
	if ( is_admin() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return $do;
	}
	$path = bga_request_path();
	if ( '.md' !== substr( $path, -3 ) ) {
		return $do;
	}
	$ours = false;
	foreach ( bga_md_prefixes() as $prefix ) {
		if ( 0 === strpos( $path, $prefix ) ) {
			$ours = true;
			break;
		}
	}
	if ( ! $ours ) {
		return $do; // Pages, posts and the home page stay with Elementor.
	}
	$uri = wp_unslash( $_SERVER['REQUEST_URI'] );
	$qs  = (string) wp_parse_url( $uri, PHP_URL_QUERY );
	$raw = preg_replace( '~/?\.md$~i', '', (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	$GLOBALS['bga_md_request'] = true;
	$_SERVER['REQUEST_URI']    = trailingslashit( $raw ) . ( '' !== $qs ? '?' . $qs : '' );
	bga_no_page_cache();
	return $do;
}, 0 );

/** [kind, object, html url] for a product or product archive, else null. */
function bga_md_target() {
	if ( is_404() || is_search() || is_feed() || is_preview() ) {
		return null;
	}
	if ( is_singular( 'product' ) ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return null;
		}
		return array( 'product', $post, get_permalink( $post ) );
	}
	if ( is_tax( array_keys( BGA_TERM_TAXES ) ) ) {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return null;
		}
		$link = get_term_link( $term );
		return is_wp_error( $link ) ? null : array( 'term', $term, $link );
	}
	return null;
}

add_action( 'template_redirect', function () {
	if ( is_admin() || ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	$suffix = ! empty( $GLOBALS['bga_md_request'] );
	$target = bga_md_target();
	if ( ! $target ) {
		if ( $suffix ) {
			bga_send_markdown( "# Not found\n\nThere is no Markdown version of this address. Start from " . home_url( '/llms.txt' ) . " or " . home_url( '/index.md' ) . ".\n", 404, '' );
		}
		return;
	}
	if ( ! $suffix && ! bga_wants_markdown() ) {
		$md_link = esc_url_raw( bga_md_url( $target[2] ) );
		if ( ! headers_sent() && false === strpos( implode( "\n", headers_list() ), '<' . $md_link . '>' ) ) {
			header( 'Link: <' . $md_link . '>; rel="alternate"; type="text/markdown"', false );
			header( 'Vary: Accept', false );
		}
		return;
	}
	bga_no_page_cache();
	try {
		$md = ( 'product' === $target[0] ) ? bga_product_md( $target[1], $target[2] ) : bga_term_md( $target[1], $target[2] );
	} catch ( Throwable $e ) {
		if ( $suffix ) {
			status_header( 503 );
			header( 'Retry-After: 300' );
			exit;
		}
		return; // Let Elementor / the HTML page answer.
	}
	bga_send_markdown( $md, 200, $target[2] );
}, 0 );

function bga_send_markdown( $md, $status, $canonical ) {
	status_header( $status );
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'Vary: Accept' );
	header( 'X-Robots-Tag: noindex, follow' );
	header( 'Cache-Control: public, max-age=3600' );
	if ( $canonical ) {
		header( 'Link: <' . esc_url_raw( $canonical ) . '>; rel="canonical"', false );
	}
	if ( ! bga_is_head() ) {
		echo $md; // phpcs:ignore WordPress.Security.EscapeOutput -- Markdown built from cleaned data.
	}
	exit;
}

add_action( 'wp_head', function () {
	$target = bga_md_target();
	if ( $target ) {
		printf( '<link rel="alternate" type="text/markdown" title="Markdown" href="%s" />' . "\n", esc_url( bga_md_url( $target[2] ) ) );
	}
}, 4 );

/** Deepest collection of a product as "Selection > Collection". */
function bga_product_collection( $id ) {
	$terms = taxonomy_exists( 'collection' ) ? wp_get_post_terms( $id, 'collection' ) : array();
	if ( is_wp_error( $terms ) || ! $terms ) {
		return '';
	}
	$best = null;
	$depth = -1;
	foreach ( $terms as $t ) {
		$d = count( get_ancestors( $t->term_id, 'collection', 'taxonomy' ) );
		if ( $d > $depth ) {
			$best  = $t;
			$depth = $d;
		}
	}
	$names = array();
	foreach ( array_reverse( get_ancestors( $best->term_id, 'collection', 'taxonomy' ) ) as $aid ) {
		$a = get_term( $aid, 'collection' );
		if ( $a && ! is_wp_error( $a ) ) {
			$names[] = bga_line( $a->name );
		}
	}
	$names[] = bga_line( $best->name );
	return implode( ' > ', $names );
}

function bga_brand( $id ) {
	$b = taxonomy_exists( 'product_brand' ) ? wp_get_post_terms( $id, 'product_brand', array( 'fields' => 'names' ) ) : array();
	if ( ! is_wp_error( $b ) && $b ) {
		return bga_line( $b[0] );
	}
	return bga_meta( $id, 'brand' );
}

function bga_product_md( WP_Post $post, $url ) {
	$p = wc_get_product( $post->ID );
	if ( ! $p ) {
		throw new RuntimeException( 'no product' );
	}
	$id    = $p->get_id();
	$name  = bga_line( $p->get_name() );
	$brand = bga_brand( $id );
	$coll  = bga_product_collection( $id );
	$cats  = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) );
	$cats  = is_wp_error( $cats ) ? array() : array_map( 'bga_line', $cats );
	$image = wp_get_attachment_image_url( $p->get_image_id(), 'full' );
	$desc  = bga_line( get_post_meta( $id, '_bigtree_meta_description', true ) );
	$only  = bga_meta( $id, 'available_only_for' );

	$md = bga_frontmatter( array(
		'title'       => $name,
		'description' => $desc,
		'url'         => $url,
		'type'        => 'product',
		'id'          => $id,
		'sku'         => $p->get_sku(),
		'brand'       => $brand,
		'collection'  => $coll,
		'categories'  => $cats,
		'colour'      => bga_meta( $id, 'color' ) ? bga_line( bga_meta( $id, 'color' ) ) : bga_line( $p->get_attribute( 'pa_color' ) ),
		'pricing'     => 'On request (project quotation)',
		'available_only_in' => $only,
		'image'       => $image ? $image : null,
		'author'      => BGA_ORG['name'],
		'date'        => bga_iso( $post->post_date_gmt ),
		'modified'    => bga_iso( $post->post_modified_gmt ),
		'language'    => 'en',
	) );

	$out = array( '# ' . bga_md( $name ), '' );
	if ( $desc ) {
		$out[] = '> ' . bga_md( $desc );
		$out[] = '';
	}
	if ( $image ) {
		$out[] = '![' . bga_md( $name ) . '](' . $image . ')';
		$out[] = '';
	}

	$out[] = '## Specifications';
	$out[] = '';
	$head  = array( 'Brand' => $brand, 'Collection' => $coll, 'Category' => implode( ', ', $cats ), 'SKU' => $p->get_sku() );
	foreach ( $head as $label => $val ) {
		if ( '' !== $val ) {
			$out[] = '- ' . $label . ': ' . bga_md( $val );
		}
	}
	foreach ( BGA_SPECS as $spec ) {
		list( $key, $label, $attr ) = $spec;
		$val = $key ? bga_meta( $id, $key ) : '';
		if ( '' === $val && $attr ) {
			$val = bga_clean( $p->get_attribute( $attr ) );
		}
		if ( bga_is_blank( $val ) ) {
			continue;
		}
		$lines = array_values( array_filter( array_map( 'trim', explode( "\n", $val ) ), 'strlen' ) );
		if ( count( $lines ) <= 1 ) {
			$out[] = '- ' . $label . ': ' . str_replace( array( '[', ']' ), array( '(', ')' ), $lines[0] );
		} else {
			$out[] = '- ' . $label . ':';
			foreach ( $lines as $l ) {
				$out[] = '  - ' . str_replace( array( '[', ']' ), array( '(', ')' ), $l );
			}
		}
	}
	$out[] = '- Price: on request';
	$out[] = '';

	$series = get_post_meta( $id, 'related_series_products', true );
	if ( is_string( $series ) ) {
		$series = maybe_unserialize( $series );
	}
	$series = array_slice( array_diff( array_map( 'intval', (array) $series ), array( 0, $id ) ), 0, 80 );
	$others = array();
	if ( $series ) {
		_prime_post_caches( $series, false, false );
		foreach ( $series as $sid ) {
			$sp = get_post( $sid );
			if ( $sp && 'product' === $sp->post_type && 'publish' === $sp->post_status ) {
				$others[] = '- [' . bga_md( get_the_title( $sp ) ) . '](' . bga_md_url( get_permalink( $sp ) ) . ')';
			}
		}
	}
	if ( $others ) {
		$out[] = '## Other colours and finishes in this series';
		$out[] = '';
		$out   = array_merge( $out, $others );
		$out[] = '';
	}

	$body = bga_html_to_md( $p->get_description() ? $p->get_description() : $p->get_short_description() );
	if ( ! bga_is_blank( bga_line( $body ) ) ) {
		$out[] = '## Description';
		$out[] = '';
		$out[] = $body;
		$out[] = '';
	}

	$out[] = '## Quotations and samples';
	$out[] = '';
	$out[] = 'Prices are not published. For a quotation, samples, lead times and delivery to your project, contact ' . BGA_ORG['name'] . ': ' . BGA_ORG['email'] . ', ' . BGA_ORG['phone'] . ', ' . home_url( BGA_ORG['contact'] ) . '.';
	$out[] = '';
	$out[] = $only
		? 'This product is available only in: ' . bga_md( $only ) . '.'
		: BGA_ORG['name'] . ' supplies projects across ' . BGA_ORG['regions'] . '.';
	$out[] = '';
	$out[] = 'Product page: ' . $url;
	return $md . implode( "\n", $out ) . "\n";
}

/** Visible, published product ids of a term (children included), by title. Cached. */
function bga_term_product_ids( WP_Term $term ) {
	$key = 'bga_tp_' . $term->term_id;
	$ids = get_transient( $key );
	if ( is_array( $ids ) ) {
		return $ids;
	}
	$ids = get_posts( array(
		'post_type'        => 'product',
		'post_status'      => 'publish',
		'fields'           => 'ids',
		'posts_per_page'   => -1,
		'orderby'          => 'title',
		'order'            => 'ASC',
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'tax_query'        => array(
			array( 'taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => true ),
			array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' ),
		),
	) );
	$ids = array_map( 'intval', $ids );
	set_transient( $key, $ids, BGA_CACHE_TTL );
	return $ids;
}

function bga_term_md( WP_Term $term, $url ) {
	$ids   = bga_term_product_ids( $term );
	$total = count( $ids );
	$parts = max( 1, (int) ceil( $total / BGA_PART_SIZE ) );
	$part  = isset( $_GET['part'] ) ? max( 1, min( $parts, (int) $_GET['part'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
	$slice = array_slice( $ids, ( $part - 1 ) * BGA_PART_SIZE, BGA_PART_SIZE );
	$desc  = bga_line( term_description( $term ) );
	$par   = $term->parent ? get_term( $term->parent, $term->taxonomy ) : null;
	$mdurl = bga_md_url( $url );

	$md = bga_frontmatter( array(
		'title'         => bga_line( $term->name ),
		'description'   => $desc,
		'url'           => $url,
		'type'          => BGA_TERM_TAXES[ $term->taxonomy ],
		'parent'        => ( $par && ! is_wp_error( $par ) ) ? bga_line( $par->name ) : null,
		'product_count' => $total,
		'part'          => $parts > 1 ? $part . ' of ' . $parts : null,
		'pricing'       => 'On request (project quotation)',
		'author'        => BGA_ORG['name'],
		'language'      => 'en',
	) );

	$out = array( '# ' . bga_md( $term->name ), '' );
	if ( $desc ) {
		$out[] = bga_md( $desc );
		$out[] = '';
	}
	if ( 1 === $part ) {
		$kids = get_terms( array( 'taxonomy' => $term->taxonomy, 'parent' => $term->term_id, 'hide_empty' => true, 'orderby' => 'name' ) );
		$sub  = array();
		if ( ! is_wp_error( $kids ) ) {
			foreach ( $kids as $k ) {
				$l = get_term_link( $k );
				if ( ! is_wp_error( $l ) ) {
					$sub[] = '- [' . bga_md( $k->name ) . '](' . bga_md_url( $l ) . ')';
				}
			}
		}
		if ( $sub ) {
			$out[] = '## ' . ( 'collection' === $term->taxonomy ? 'Collections' : 'Sub-categories' );
			$out[] = '';
			$out   = array_merge( $out, $sub );
			$out[] = '';
		}
	}

	$out[] = '## Products' . ( $parts > 1 ? sprintf( ' (%d–%d of %d)', ( $part - 1 ) * BGA_PART_SIZE + 1, ( $part - 1 ) * BGA_PART_SIZE + count( $slice ), $total ) : ' (' . $total . ')' );
	$out[] = '';
	if ( $slice ) {
		_prime_post_caches( $slice, true, false );
	}
	foreach ( $slice as $pid ) {
		$post = get_post( $pid );
		if ( ! $post ) {
			continue;
		}
		$bits = array_filter( array( bga_brand( $pid ), bga_meta( $pid, 'type' ) ? bga_line( bga_meta( $pid, 'type' ) ) : '' ) );
		$out[] = '- [' . bga_md( get_the_title( $post ) ) . '](' . bga_md_url( get_permalink( $post ) ) . ')' . ( $bits ? ': ' . bga_md( implode( ', ', $bits ) ) : '' );
	}
	$out[] = '';
	if ( $part < $parts ) {
		$out[] = 'Next ' . BGA_PART_SIZE . ' products: ' . $mdurl . '?part=' . ( $part + 1 );
		$out[] = '';
	}
	$out[] = 'Links go to each product\'s Markdown version, with full specifications. Prices are given by quotation: ' . home_url( BGA_ORG['contact'] );
	return $md . implode( "\n", $out ) . "\n";
}

/* ------------------------------------------------------------------ */
/* HTML -> Markdown (same converter as the shop's agent-files snippet)  */
/* ------------------------------------------------------------------ */

function bga_html_to_md( $html, $drop_heading = '' ) {
	$html = trim( (string) $html );
	if ( '' === $html || ! class_exists( 'DOMDocument' ) ) {
		return bga_line( $html );
	}
	$doc  = new DOMDocument();
	$prev = libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div id="bta-root">' . $html . '</div>', LIBXML_NOWARNING | LIBXML_NOERROR );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$root = $doc->getElementById( 'bta-root' );
	if ( ! $root ) {
		return bga_line( $html );
	}
	$blocks = array();
	bga_md_blocks( $root, $blocks, 0 );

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

const BGA_SKIP_TAGS  = array( 'script', 'style', 'noscript', 'svg', 'form', 'input', 'select', 'textarea', 'button', 'iframe', 'video', 'audio', 'template', 'head', 'nav' );
const BGA_BLOCK_TAGS = array( 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'figure', 'figcaption', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'dl', 'dt', 'dd', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'hr', 'pre' );

function bga_md_blocks( DOMNode $node, array &$blocks, $depth ) {
	$inline = '';
	foreach ( $node->childNodes as $child ) {
		if ( XML_TEXT_NODE === $child->nodeType || ! in_array( strtolower( $child->nodeName ), BGA_BLOCK_TAGS, true ) ) {
			$inline .= bga_md_inline( $child );
			continue;
		}
		if ( '' !== trim( $inline ) ) {
			$blocks[] = bga_md_squash( $inline );
		}
		$inline = '';
		$tag    = strtolower( $child->nodeName );
		if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
			$text = trim( str_replace( '**', '', bga_md_squash( bga_md_inline_children( $child ) ) ) );
			if ( '' !== $text ) {
				$blocks[] = str_repeat( '#', max( 2, (int) $m[1] ) ) . ' ' . $text;
			}
		} elseif ( 'p' === $tag || 'figcaption' === $tag || 'dt' === $tag || 'dd' === $tag ) {
			$blocks[] = bga_md_squash( bga_md_inline_children( $child ) );
		} elseif ( 'ul' === $tag || 'ol' === $tag ) {
			$items = array();
			$n     = 0;
			foreach ( $child->childNodes as $li ) {
				if ( 'li' !== strtolower( $li->nodeName ) ) {
					continue;
				}
				$text = bga_md_squash( bga_md_inline_children( $li ) );
				if ( '' !== $text ) {
					$items[] = ( 'ol' === $tag ? ( ++$n ) . '.' : '-' ) . ' ' . $text;
				}
			}
			if ( $items ) {
				$blocks[] = implode( "\n", $items );
			}
		} elseif ( 'blockquote' === $tag ) {
			$text = bga_md_squash( bga_md_inline_children( $child ) );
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
					$cells[] = bga_md_squash( bga_md_inline_children( $cell ) );
				}
			}
			$cells = array_filter( $cells, 'strlen' );
			if ( $cells ) {
				$blocks[] = implode( ' – ', $cells );
			}
		} elseif ( $depth < 60 ) {
			bga_md_blocks( $child, $blocks, $depth + 1 );
		}
	}
	if ( '' !== trim( $inline ) ) {
		$blocks[] = bga_md_squash( $inline );
	}
}

function bga_md_inline_children( DOMNode $node ) {
	$s = '';
	foreach ( $node->childNodes as $c ) {
		$s .= bga_md_inline( $c );
	}
	return $s;
}

function bga_md_inline( DOMNode $node ) {
	if ( XML_TEXT_NODE === $node->nodeType ) {
		return str_replace( array( '[', ']' ), array( '(', ')' ), $node->nodeValue );
	}
	if ( XML_ELEMENT_NODE !== $node->nodeType ) {
		return '';
	}
	/** @var DOMElement $node */
	$tag = strtolower( $node->nodeName );
	if ( in_array( $tag, BGA_SKIP_TAGS, true ) ) {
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
			$text = trim( bga_md_squash( bga_md_inline_children( $node ) ) );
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
			$t = trim( bga_md_inline_children( $node ) );
			return '' === $t ? '' : ' **' . $t . '** ';
		case 'em':
		case 'i':
			$t = trim( bga_md_inline_children( $node ) );
			return '' === $t ? '' : ' *' . $t . '* ';
		case 'code':
			return '`' . trim( $node->textContent ) . '`';
		case 'span':
			if ( $node->hasAttribute( 'data-to-value' ) ) { // Elementor counter.
				return $node->getAttribute( 'data-to-value' );
			}
			return bga_md_inline_children( $node );
		default:
			if ( in_array( $tag, BGA_BLOCK_TAGS, true ) ) { // Block inside inline: flatten.
				return ' ' . bga_md_inline_children( $node ) . ' ';
			}
			return bga_md_inline_children( $node );
	}
}

function bga_md_squash( $s ) {
	$s = html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
	$s = str_replace( "\xC2\xA0", ' ', $s );
	$lines = array_map( function ( $l ) {
		return trim( preg_replace( '/[ \t\r]+/u', ' ', $l ) );
	}, explode( "\n", $s ) );
	$s = implode( "  \n", array_filter( $lines, 'strlen' ) );
	$s = preg_replace( '/\*\*\s*\*\*/', '', $s );
	return trim( preg_replace( '/ +([,.;:!?])/', '$1', $s ) );
}
