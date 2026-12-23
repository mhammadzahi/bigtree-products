<?php
/**
 * BigTree Shop – AI & search readiness (shop.bigtree-group.com)
 *
 * Covers the gaps the WooCommerce "AI Sales Readiness" report lists, for the
 * shop. There is no SEO plugin on the shop, so this does what one would:
 *
 *  1. Home page: Organization (OnlineStore) + WebSite/SearchAction JSON-LD,
 *     with logo, contact point, address, social profiles and returns policy.
 *  2. Meta description + Open Graph / Twitter tags on the home page, regular
 *     pages, /shop/, categories, brands and collections. Products keep the
 *     "Product Meta Description + Social Tags" snippet; this one only fills
 *     in products that have no `_bigtree_meta_description` yet, and adds the
 *     product:price / product:availability preview tags to every product.
 *  3. Canonical tags on archives (WordPress prints them on single pages only).
 *  4. Product structured data: each offer gets the returns policy, UAE
 *     shipping details (rate read live from the WooCommerce UAE zone),
 *     itemCondition, plus product colour and material.
 *  5. Product title as the page's single <h1> (Elementor heading widget
 *     PRODUCT_TITLE_WIDGET in the Single Product template rendered it as <h2>,
 *     and the page had no <h1>). Its own typography is unchanged.
 *  6. A products RSS feed (/shop/feed/), linked from every page. The
 *     "Disable & Remove RSS feed links" snippet still blocks every other feed.
 *  7. Discovery for AI assistants: <link> + HTTP Link header to /llms.txt,
 *     and two generated files: /llms-full.txt (every product with price,
 *     sizes and specs) and /sitemap.md (Markdown sitemap). Both are cached
 *     for 12 hours and rebuilt when a product or term changes.
 *
 * Install: Snippets > Add New, paste everything below "<?php", "Run snippet
 * everywhere", Save and Activate. Then clear the Cache Enabler cache.
 *
 * If an SEO plugin (Yoast, Rank Math, AIOSEO, SEOPress) is activated later,
 * parts 1–3 stand down so tags are not printed twice.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

const BTS_PRODUCT_TITLE_WIDGET = '1d9332d3';
const BTS_CACHE_TTL            = 12 * HOUR_IN_SECONDS;
const BTS_CACHE_VERSION        = '2';

/** Pages that are empty or placeholder: no meta, left out of sitemap.md. */
const BTS_SKIP_PAGE_SLUGS = array( 'elementor-17775', 'help-center', 'product-care', 'resources' );

/** City whose delivery is free (the checkout rule lives in the "Customize WooCommerce Checkout Fields" snippet). */
const BTS_FREE_DELIVERY_CITY = 'Dubai';

/** Hand-written descriptions for pages that carry little text of their own. */
const BTS_PAGE_DESCRIPTIONS = array(
	'company'                   => 'About BigTree, the Dubai interiors company behind BigTree Shop: sourcing, customising and supplying furniture, rugs, fabrics and lighting.',
	'all-collections'           => 'Browse every BigTree Shop collection: Louis De Poortere Ecorugs, OSTA and Ligne Pure rugs, and Mazu illuminated planters and outdoor lights.',
	'contact-us'                => 'Contact BigTree Shop in Business Bay, Dubai, for order help, product advice and delivery questions. Call +971 4 341 3334 or email online@bigtree-group.com.',
	'shipping'                  => 'BigTree Shop delivers across the UAE in 5–10 business days, plus any product lead time. Delivery areas, timelines, charges and payment options.',
	'refund-and-returns-policy' => 'BigTree Shop returns and refunds: request a return within 7 days of delivery. Conditions for unused items, custom orders and refund timelines.',
	'terms-of-use'              => 'Terms of use for BigTree Shop, the online store of BigTree Group in Dubai, UAE.',
	'privacy-policy'            => 'How BigTree Shop collects, uses and protects your personal data when you browse and order online.',
	'shop'                      => 'Shop designer rugs by Louis De Poortere, OSTA and Ligne Pure, and illuminated Mazu planters. Prices in AED, delivered across the UAE.',
);

const BTS_HOME_DESCRIPTION = 'BigTree Shop is BigTree Group’s online store for designer rugs by Louis De Poortere, OSTA and Ligne Pure, and Mazu illuminated planters. UAE delivery.';

function bts_seo_plugin_active() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

/* ------------------------------------------------------------------ */
/* Store facts                                                          */
/* ------------------------------------------------------------------ */

function bts_store() {
	static $s = null;
	if ( null !== $s ) {
		return $s;
	}
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	if ( ! $logo_id ) {
		$logo_id = (int) get_option( 'site_logo' );
	}
	$logo = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';

	$s = array(
		'name'    => get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'BigTree Shop',
		'url'     => home_url( '/' ),
		'logo'    => $logo ? $logo : home_url( '/wp-content/uploads/2025/10/BigTree_Burgundy_Pan-5115c.png' ),
		'email'   => 'online@bigtree-group.com',
		'phone'   => '+971-4-341-3334',
		'street'  => trim( get_option( 'woocommerce_store_address', '' ) . ', ' . get_option( 'woocommerce_store_address_2', '' ), ', ' ),
		'city'    => get_option( 'woocommerce_store_city', 'Dubai' ),
		'country' => 'AE',
		'same_as' => array(
			'https://www.linkedin.com/company/bigtreegroup/',
			'https://www.instagram.com/ilovebigtree',
			'https://www.pinterest.com/BigTreenews/',
			'https://www.facebook.com/BigTreeGroup',
		),
		'parent'  => array( 'name' => 'BigTree Group', 'url' => 'https://bigtree-group.com/' ),
	);
	return $s;
}

function bts_returns_url() {
	$id = (int) get_option( 'woocommerce_refund_returns_page_id' );
	$url = $id ? get_permalink( $id ) : '';
	return $url ? $url : home_url( '/refund-and-returns-policy/' );
}

/** schema.org MerchantReturnPolicy matching the Returns page. */
function bts_return_policy() {
	return array(
		'@type'                => 'MerchantReturnPolicy',
		'applicableCountry'    => 'AE',
		'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
		'merchantReturnDays'   => 7,
		'returnFees'           => 'https://schema.org/ReturnFeesCustomerResponsibility',
		'merchantReturnLink'   => bts_returns_url(),
	);
}

/**
 * Cheapest enabled flat-rate / unconditional free-shipping cost in the zone
 * that covers the UAE, or null when none. Read from WooCommerce so the schema
 * always matches checkout.
 */
function bts_uae_shipping_rate() {
	static $rate = false;
	if ( false !== $rate ) {
		return $rate;
	}
	$rate   = null;
	$cached = get_transient( 'bts_uae_ship_rate' );
	if ( false !== $cached ) {
		$rate = ( 'none' === $cached ) ? null : (float) $cached;
		return $rate;
	}
	if ( class_exists( 'WC_Shipping_Zones' ) ) {
		foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
			$codes = wp_list_pluck( (array) $zone['zone_locations'], 'code' );
			if ( ! in_array( 'AE', $codes, true ) ) {
				continue;
			}
			foreach ( (array) $zone['shipping_methods'] as $m ) {
				if ( 'yes' !== $m->enabled ) {
					continue;
				}
				if ( 'free_shipping' === $m->id && '' === (string) $m->get_option( 'requires', '' ) ) {
					$c = 0.0;
				} elseif ( 'flat_rate' === $m->id && is_numeric( $m->get_option( 'cost' ) ) ) {
					$c = (float) $m->get_option( 'cost' );
				} else {
					continue;
				}
				$rate = ( null === $rate ) ? $c : min( $rate, $c );
			}
		}
	}
	set_transient( 'bts_uae_ship_rate', null === $rate ? 'none' : (string) $rate, HOUR_IN_SECONDS );
	return $rate;
}

/** True while the checkout makes delivery to BTS_FREE_DELIVERY_CITY free. */
function bts_free_city_delivery() {
	return function_exists( 'wpdev_dynamic_shipping_cost' );
}

/** One OfferShippingDetails entry. */
function bts_shipping_entry( $rate, $region = '' ) {
	$dest = array( '@type' => 'DefinedRegion', 'addressCountry' => 'AE' );
	if ( $region ) {
		$dest['addressRegion'] = $region;
	}
	return array(
		'@type'               => 'OfferShippingDetails',
		'shippingRate'        => array(
			'@type'    => 'MonetaryAmount',
			'value'    => $rate,
			'currency' => get_woocommerce_currency(),
		),
		'shippingDestination' => $dest,
		'deliveryTime'        => array(
			'@type'       => 'ShippingDeliveryTime',
			'transitTime' => array(
				'@type'    => 'QuantitativeValue',
				'minValue' => 5,
				'maxValue' => 10,
				'unitCode' => 'DAY',
			),
		),
	);
}

/** UAE delivery (5–10 business days): free in Dubai when the checkout rule is on, the zone rate elsewhere. */
function bts_shipping_details() {
	$rate = bts_uae_shipping_rate();
	if ( null === $rate ) {
		return null;
	}
	if ( bts_free_city_delivery() && $rate > 0 ) {
		return array( bts_shipping_entry( 0, BTS_FREE_DELIVERY_CITY ), bts_shipping_entry( $rate ) );
	}
	return bts_shipping_entry( $rate );
}

/** Delivery charge in words, for the generated text files. */
function bts_delivery_charge_text() {
	$rate = bts_uae_shipping_rate();
	$cur  = get_woocommerce_currency();
	if ( null === $rate ) {
		return '';
	}
	if ( $rate <= 0 ) {
		return 'Free delivery.';
	}
	$amount = $cur . ' ' . wc_format_decimal( $rate, 0 );
	return bts_free_city_delivery()
		? 'Delivery is included in the price within ' . BTS_FREE_DELIVERY_CITY . ' city; other areas of the UAE pay a flat ' . $amount . ' per order at checkout.'
		: 'Delivery charge at checkout: ' . $amount . '.';
}

/* ------------------------------------------------------------------ */
/* Small helpers                                                        */
/* ------------------------------------------------------------------ */

function bts_clean( $html ) {
	$t = wp_strip_all_tags( strip_shortcodes( (string) $html ), true );
	$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $t ) );
}

function bts_trim( $text, $max = 158 ) {
	$text = bts_clean( $text );
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $max - 1 );
	$sp  = mb_strrpos( $cut, ' ' );
	if ( false !== $sp && $sp > $max * 0.6 ) {
		$cut = mb_substr( $cut, 0, $sp );
	}
	return rtrim( $cut, " ,;:.–-" ) . '…';
}

function bts_list( array $items ) {
	$items = array_values( array_unique( array_filter( $items ) ) );
	$n     = count( $items );
	if ( $n < 2 ) {
		return $n ? $items[0] : '';
	}
	return implode( ', ', array_slice( $items, 0, -1 ) ) . ' and ' . $items[ $n - 1 ];
}

/** Product meta value, or '' for blanks and "n/a". */
function bts_meta( $id, $key ) {
	$v = get_post_meta( $id, $key, true );
	if ( is_array( $v ) ) {
		$v = implode( ', ', array_filter( array_map( 'strval', $v ) ) );
	}
	$v = bts_clean( $v );
	return ( '' === $v || in_array( strtolower( $v ), array( 'n/a', 'na', '-', 'none' ), true ) ) ? '' : $v;
}

/** Visible, published product ids in a term (children included). Cached. */
function bts_term_stats( WP_Term $term ) {
	$key  = 'bts_ts_' . BTS_CACHE_VERSION . '_' . $term->term_id;
	$data = get_transient( $key );
	if ( is_array( $data ) ) {
		return $data;
	}
	$ids = get_posts( array(
		'post_type'        => 'product',
		'post_status'      => 'publish',
		'fields'           => 'ids',
		'posts_per_page'   => -1,
		'no_found_rows'    => true,
		'suppress_filters' => true,
		'tax_query'        => array(
			array( 'taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => true ),
			array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' ),
		),
	) );
	$brands = $ids ? wp_get_object_terms( $ids, 'product_brand', array( 'fields' => 'names' ) ) : array();
	$image  = '';
	$thumb  = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
	if ( $thumb ) {
		$image = (string) wp_get_attachment_image_url( $thumb, 'large' );
	}
	if ( ! $image && $ids ) {
		$image = (string) get_the_post_thumbnail_url( $ids[0], 'large' );
	}
	$data = array(
		'count'  => count( $ids ),
		'brands' => is_wp_error( $brands ) ? array() : array_values( array_unique( $brands ) ),
		'image'  => $image,
	);
	set_transient( $key, $data, BTS_CACHE_TTL );
	return $data;
}

/* ------------------------------------------------------------------ */
/* 1–3. Head tags: meta description, Open Graph, canonical, JSON-LD     */
/* ------------------------------------------------------------------ */

/** Clean canonical URL for an archive, or ''. */
function bts_archive_canonical() {
	if ( is_singular() || is_search() || is_404() || is_feed() || is_preview() ) {
		return '';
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
	}
	if ( ! $url || is_wp_error( $url ) ) {
		return '';
	}
	$paged = max( 1, (int) get_query_var( 'paged' ) );
	if ( $paged > 1 && empty( $_GET ) ) {
		$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
	}
	return $url;
}

/**
 * What to print for the current request: description, title, url, image, type.
 * Returns null where nothing should be printed.
 */
function bts_head_context() {
	$store = bts_store();

	if ( is_front_page() ) {
		return array(
			'desc'  => BTS_HOME_DESCRIPTION,
			'title' => $store['name'],
			'url'   => home_url( '/' ),
			'image' => $store['logo'],
			'type'  => 'website',
		);
	}

	if ( function_exists( 'is_shop' ) && is_shop() ) {
		return array(
			'desc'  => BTS_PAGE_DESCRIPTIONS['shop'],
			'title' => 'Shop – ' . $store['name'],
			'url'   => bts_archive_canonical(),
			'image' => $store['logo'],
			'type'  => 'website',
		);
	}

	if ( is_tax( array( 'product_cat', 'product_tag', 'product_brand', 'collection' ) ) ) {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return null;
		}
		$st     = bts_term_stats( $term );
		$brands = bts_list( $st['brands'] );
		$n      = $st['count'];
		$desc   = bts_clean( term_description( $term ) );
		if ( '' === $desc ) {
			$what = $n ? sprintf( _n( '%d design', '%d designs', $n ), $n ) : 'designs';
			switch ( $term->taxonomy ) {
				case 'product_brand':
					$desc = sprintf( 'Shop %s by %s at BigTree Shop, the online store of BigTree Group. Prices in AED, delivered across the UAE.', $what, $term->name );
					break;
				case 'collection':
					$desc = $brands
						? sprintf( 'Explore the %s collection by %s at BigTree Shop: %s with prices in AED and delivery across the UAE.', $term->name, $brands, $what )
						: sprintf( 'Explore the %s collection at BigTree Shop: %s with prices in AED and delivery across the UAE.', $term->name, $what );
					break;
				default:
					$desc = $brands
						? sprintf( 'Shop %s at BigTree Shop: %s by %s. Prices in AED, delivered across the UAE.', $term->name, $what, $brands )
						: sprintf( 'Shop %s at BigTree Shop. Prices in AED, delivered across the UAE.', $term->name );
			}
		}
		return array(
			'desc'  => $desc,
			'title' => $term->name . ' – ' . $store['name'],
			'url'   => bts_archive_canonical(),
			'image' => $st['image'] ? $st['image'] : $store['logo'],
			'type'  => 'website',
		);
	}

	if ( is_page() ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || in_array( $post->post_name, BTS_SKIP_PAGE_SLUGS, true ) ) {
			return null;
		}
		$wc_pages = array_map( 'intval', array(
			get_option( 'woocommerce_cart_page_id' ),
			get_option( 'woocommerce_checkout_page_id' ),
			get_option( 'woocommerce_myaccount_page_id' ),
		) );
		if ( in_array( (int) $post->ID, $wc_pages, true ) ) {
			return null;
		}
		$desc = isset( BTS_PAGE_DESCRIPTIONS[ $post->post_name ] ) ? BTS_PAGE_DESCRIPTIONS[ $post->post_name ] : '';
		if ( '' === $desc ) {
			$desc = bts_clean( $post->post_excerpt ? $post->post_excerpt : $post->post_content );
			if ( mb_strlen( $desc ) < 60 ) {
				return null;
			}
		}
		$img = get_the_post_thumbnail_url( $post, 'large' );
		return array(
			'desc'  => $desc,
			'title' => get_the_title( $post ) . ' – ' . $store['name'],
			'url'   => get_permalink( $post ),
			'image' => $img ? $img : $store['logo'],
			'type'  => 'website',
		);
	}

	return null;
}

add_action( 'wp_head', function () {
	if ( bts_seo_plugin_active() || is_admin() ) {
		return;
	}
	try {
		$canonical = bts_archive_canonical();
		if ( $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
		}

		$ctx = bts_head_context();
		if ( $ctx ) {
			$desc = bts_trim( $ctx['desc'] );
			echo "<!-- BigTree Shop meta -->\n";
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
			printf( '<meta property="og:type" content="%s" />' . "\n", esc_attr( $ctx['type'] ) );
			printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( bts_store()['name'] ) );
			printf( '<meta property="og:locale" content="en_US" />' . "\n" );
			printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $ctx['title'] ) );
			printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
			if ( $ctx['url'] ) {
				printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $ctx['url'] ) );
			}
			if ( $ctx['image'] ) {
				printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $ctx['image'] ) );
			}
			printf( '<meta name="twitter:card" content="summary_large_image" />' . "\n" );
			printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $ctx['title'] ) );
			printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( $desc ) );
		}

		if ( is_front_page() ) {
			bts_print_jsonld( bts_home_graph() );
		}
	} catch ( Throwable $e ) {
		return;
	}
}, 2 );

function bts_print_jsonld( $data ) {
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
}

function bts_home_graph() {
	$s   = bts_store();
	$org = array(
		'@type'                   => array( 'Organization', 'OnlineStore' ),
		'@id'                     => $s['url'] . '#organization',
		'name'                    => $s['name'],
		'url'                     => $s['url'],
		'description'             => BTS_HOME_DESCRIPTION,
		'logo'                    => array( '@type' => 'ImageObject', 'url' => $s['logo'] ),
		'image'                   => $s['logo'],
		'email'                   => $s['email'],
		'telephone'               => $s['phone'],
		'address'                 => array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $s['street'],
			'addressLocality' => $s['city'],
			'addressCountry'  => $s['country'],
		),
		'contactPoint'            => array(
			'@type'             => 'ContactPoint',
			'contactType'       => 'customer service',
			'email'             => $s['email'],
			'telephone'         => $s['phone'],
			'areaServed'        => 'AE',
			'availableLanguage' => 'English',
			'hoursAvailable'    => array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ),
				'opens'     => '09:00',
				'closes'    => '19:00',
			),
		),
		'areaServed'              => array( '@type' => 'Country', 'name' => 'United Arab Emirates' ),
		'hasMerchantReturnPolicy' => bts_return_policy(),
		'sameAs'                  => $s['same_as'],
		'parentOrganization'      => array(
			'@type' => 'Organization',
			'name'  => $s['parent']['name'],
			'url'   => $s['parent']['url'],
		),
	);
	$site = array(
		'@type'           => 'WebSite',
		'@id'             => $s['url'] . '#website',
		'name'            => $s['name'],
		'url'             => $s['url'],
		'inLanguage'      => 'en-US',
		'publisher'       => array( '@id' => $s['url'] . '#organization' ),
		'potentialAction' => array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => home_url( '/?s={search_term_string}&post_type=product' ),
			),
			'query-input' => 'required name=search_term_string',
		),
	);
	return array( '@context' => 'https://schema.org', '@graph' => array( $org, $site ) );
}

/* Products: fallback description + product preview tags. */
add_action( 'wp_head', function () {
	if ( bts_seo_plugin_active() || ! is_singular( 'product' ) || ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	try {
		$id      = get_queried_object_id();
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return;
		}
		// The "Product Meta Description + Social Tags" snippet covers products with this meta.
		if ( '' === trim( (string) get_post_meta( $id, '_bigtree_meta_description', true ) ) ) {
			$desc = bts_trim( $product->get_short_description() ? $product->get_short_description() : $product->get_description() );
			if ( '' !== $desc ) {
				$title = wp_strip_all_tags( get_the_title( $id ) );
				$image = get_the_post_thumbnail_url( $id, 'large' );
				echo "<!-- BigTree Shop product meta (fallback) -->\n";
				printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
				printf( '<meta property="og:type" content="product" />' . "\n" );
				printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( bts_store()['name'] ) );
				printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
				printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
				printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( get_permalink( $id ) ) );
				if ( $image ) {
					printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
				}
				printf( '<meta name="twitter:card" content="summary_large_image" />' . "\n" );
			}
		}

		$price = $product->is_type( 'variable' ) ? $product->get_variation_price( 'min', false ) : $product->get_price();
		if ( '' !== (string) $price && (float) $price > 0 ) {
			printf( '<meta property="product:price:amount" content="%s" />' . "\n", esc_attr( wc_format_decimal( $price, 2 ) ) );
			printf( '<meta property="product:price:currency" content="%s" />' . "\n", esc_attr( get_woocommerce_currency() ) );
		}
		printf( '<meta property="product:availability" content="%s" />' . "\n", $product->is_in_stock() ? 'in stock' : 'out of stock' );
		printf( '<meta property="product:condition" content="new" />' . "\n" );
		if ( $product->get_sku() ) {
			printf( '<meta property="product:retailer_item_id" content="%s" />' . "\n", esc_attr( $product->get_sku() ) );
		}
		$brands = wp_get_post_terms( $id, 'product_brand', array( 'fields' => 'names' ) );
		if ( ! is_wp_error( $brands ) && $brands ) {
			printf( '<meta property="product:brand" content="%s" />' . "\n", esc_attr( $brands[0] ) );
		}
	} catch ( Throwable $e ) {
		return;
	}
}, 3 );

/* ------------------------------------------------------------------ */
/* 4. Product structured data                                           */
/* ------------------------------------------------------------------ */

add_filter( 'woocommerce_structured_data_product', function ( $markup, $product ) {
	try {
		if ( ! empty( $markup['offers'] ) && is_array( $markup['offers'] ) ) {
			$returns  = bts_return_policy();
			$shipping = bts_shipping_details();
			foreach ( $markup['offers'] as $i => $offer ) {
				if ( ! is_array( $offer ) ) {
					continue;
				}
				$markup['offers'][ $i ]['itemCondition']           = 'https://schema.org/NewCondition';
				$markup['offers'][ $i ]['hasMerchantReturnPolicy'] = $returns;
				if ( $shipping ) {
					$markup['offers'][ $i ]['shippingDetails'] = $shipping;
				}
			}
		}
		if ( $product instanceof WC_Product ) {
			$color = $product->get_attribute( 'pa_color' );
			if ( $color && empty( $markup['color'] ) ) {
				$markup['color'] = $color;
			}
			$material = $product->get_attribute( 'pa_composition' );
			if ( $material && empty( $markup['material'] ) ) {
				$markup['material'] = $material;
			}
		}
	} catch ( Throwable $e ) {
		return $markup;
	}
	return $markup;
}, 20, 2 );

/* ------------------------------------------------------------------ */
/* 5. Product title as <h1>                                             */
/* ------------------------------------------------------------------ */

add_filter( 'elementor/widget/render_content', function ( $content, $widget ) {
	static $done = false;
	if ( $done || ! is_object( $widget ) || ! method_exists( $widget, 'get_id' ) ) {
		return $content;
	}
	if ( BTS_PRODUCT_TITLE_WIDGET !== $widget->get_id() || ! is_singular( 'product' ) ) {
		return $content;
	}
	$new = preg_replace( '~<h2(\s+class="elementor-heading-title[^"]*")>(.*?)</h2>~s', '<h1$1>$2</h1>', $content, 1, $count );
	if ( $count ) {
		$done = true;
		return $new;
	}
	return $content;
}, 10, 2 );

/* ------------------------------------------------------------------ */
/* 6. Products RSS feed                                                 */
/* ------------------------------------------------------------------ */

function bts_is_product_feed() {
	return is_feed() && is_post_type_archive( 'product' ) && ! is_comment_feed();
}

// Let /shop/feed/ through the "Disable & Remove RSS feed links" snippet.
add_action( 'template_redirect', function () {
	if ( ! bts_is_product_feed() || ! function_exists( 'bigtree_disable_feeds' ) ) {
		return;
	}
	foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom' ) as $hook ) {
		remove_action( $hook, 'bigtree_disable_feeds', 1 );
	}
}, 0 );

// Newest 50 visible products in the feed.
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_feed() || ! $q->is_post_type_archive( 'product' ) ) {
		return;
	}
	$q->set( 'posts_per_rss', 50 );
	$q->set( 'post_status', 'publish' );
	$tax   = (array) $q->get( 'tax_query' );
	$tax[] = array(
		'taxonomy' => 'product_visibility',
		'field'    => 'name',
		'terms'    => array( 'exclude-from-catalog' ),
		'operator' => 'NOT IN',
	);
	$q->set( 'tax_query', $tax );
} );

add_action( 'wp_head', function () {
	$feed = get_post_type_archive_feed_link( 'product' );
	if ( $feed ) {
		printf( '<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n", esc_attr( bts_store()['name'] . ' – New Products' ), esc_url( $feed ) );
	}
	printf( '<link rel="alternate" type="text/plain" title="llms.txt" href="%s" />' . "\n", esc_url( home_url( '/llms.txt' ) ) );
}, 4 );

/* ------------------------------------------------------------------ */
/* 7. llms.txt Link header, /llms-full.txt, /sitemap.md                 */
/* ------------------------------------------------------------------ */

add_action( 'send_headers', function () {
	if ( is_admin() || headers_sent() ) {
		return;
	}
	header( 'Link: <' . esc_url_raw( home_url( '/llms.txt' ) ) . '>; rel="describedby"; type="text/plain"', false );
	header( 'Link: <' . esc_url_raw( home_url( '/sitemap_index.xml' ) ) . '>; rel="sitemap"; type="application/xml"', false );
} );

add_action( 'parse_request', function () {
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	$base = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( $base && 0 === strpos( $path, $base . '/' ) ) {
		$path = substr( $path, strlen( $base ) + 1 );
	}
	if ( 'llms-full.txt' !== $path && 'sitemap.md' !== $path ) {
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	add_filter( 'cache_enabler_bypass_cache', '__return_true' );

	try {
		$body = ( 'llms-full.txt' === $path ) ? bts_cached( 'llms_full', 'bts_build_llms_full' ) : bts_cached( 'sitemap_md', 'bts_build_sitemap_md' );
	} catch ( Throwable $e ) {
		status_header( 503 );
		header( 'Retry-After: 300' );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: ' . ( 'sitemap.md' === $path ? 'text/markdown' : 'text/plain' ) . '; charset=utf-8' );
	header( 'X-Robots-Tag: noindex, follow' );
	header( 'Cache-Control: public, max-age=3600' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text built from escaped data.
	exit;
}, 0 );

function bts_cached( $name, $builder ) {
	$key  = 'bts_' . $name . '_' . BTS_CACHE_VERSION;
	$body = get_transient( $key );
	if ( is_string( $body ) && '' !== $body ) {
		return $body;
	}
	$body = call_user_func( $builder );
	set_transient( $key, $body, BTS_CACHE_TTL );
	return $body;
}

function bts_flush_caches() {
	delete_transient( 'bts_llms_full_' . BTS_CACHE_VERSION );
	delete_transient( 'bts_sitemap_md_' . BTS_CACHE_VERSION );
}
add_action( 'woocommerce_update_product', 'bts_flush_caches' );
add_action( 'woocommerce_new_product', 'bts_flush_caches' );
add_action( 'trashed_post', 'bts_flush_caches' );
add_action( 'edited_term', function ( $term_id ) {
	bts_flush_caches();
	delete_transient( 'bts_ts_' . BTS_CACHE_VERSION . '_' . $term_id );
} );

/** All visible published products, ordered by brand then title. */
function bts_catalog_products() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	$products = wc_get_products( array(
		'status'     => 'publish',
		'visibility' => 'catalog',
		'limit'      => -1,
		'orderby'    => 'title',
		'order'      => 'ASC',
	) );
	$rows = array();
	foreach ( $products as $p ) {
		$brand  = wp_get_post_terms( $p->get_id(), 'product_brand', array( 'fields' => 'names' ) );
		$rows[] = array(
			'p'     => $p,
			'brand' => ( ! is_wp_error( $brand ) && $brand ) ? $brand[0] : 'Other',
		);
	}
	usort( $rows, function ( $a, $b ) {
		return strcasecmp( $a['brand'], $b['brand'] ) ?: strnatcasecmp( $a['p']->get_name(), $b['p']->get_name() );
	} );
	return $rows;
}

/** Deepest collection of a product as "Family > Collection", and its leaf name. */
function bts_product_collection( $id ) {
	$terms = wp_get_post_terms( $id, 'collection' );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return array( '', '' );
	}
	$best = null;
	$best_depth = -1;
	foreach ( $terms as $t ) {
		$depth = count( get_ancestors( $t->term_id, 'collection', 'taxonomy' ) );
		if ( $depth > $best_depth ) {
			$best = $t;
			$best_depth = $depth;
		}
	}
	$names = array();
	foreach ( array_reverse( get_ancestors( $best->term_id, 'collection', 'taxonomy' ) ) as $aid ) {
		$a = get_term( $aid, 'collection' );
		if ( $a && ! is_wp_error( $a ) ) {
			$names[] = $a->name;
		}
	}
	$names[] = $best->name;
	return array( implode( ' > ', $names ), $best->name );
}

function bts_md( $s ) {
	return str_replace( array( '[', ']' ), array( '(', ')' ), bts_clean( $s ) );
}

function bts_build_llms_full() {
	$s      = bts_store();
	$rows   = bts_catalog_products();
	$cur    = get_woocommerce_currency();
	$out    = array();
	$out[]  = '# ' . $s['name'] . ' – Full Product Catalog';
	$out[]  = '';
	$out[]  = '> Every product currently listed on ' . untrailingslashit( $s['url'] ) . ', with prices, sizes and specifications. ' . $s['name'] . ' is the online store of BigTree Group (Dubai). Prices are in ' . $cur . ', excluding VAT. Delivery is to addresses in the United Arab Emirates only.';
	$out[]  = '';
	$out[]  = 'Generated ' . gmdate( 'Y-m-d' ) . ' from the live catalog: ' . count( $rows ) . ' products. Summary and key links: ' . home_url( '/llms.txt' ) . '.';
	$out[]  = '';
	$out[]  = '## Store Terms';
	$out[]  = '- Delivery: United Arab Emirates only, 5–10 business days plus any product lead time. ' . bts_delivery_charge_text();
	$out[]  = '- Payment: credit and debit card.';
	$out[]  = '- Returns: request within 7 days of delivery; unused items in original packaging; custom and made-to-order items are not returnable. Policy: ' . bts_returns_url();
	$out[]  = '- Contact: ' . $s['email'] . ', ' . $s['phone'] . ', ' . $s['street'] . ', ' . $s['city'] . '.';
	$out[]  = '';

	$current = null;
	foreach ( $rows as $row ) {
		$p  = $row['p'];
		$id = $p->get_id();
		if ( $row['brand'] !== $current ) {
			$current = $row['brand'];
			$out[]   = '## ' . bts_md( $current );
			$out[]   = '';
		}
		list( $coll_path, $coll ) = bts_product_collection( $id );
		$name = bts_md( $p->get_name() );
		if ( $coll && false === stripos( $name, $coll ) ) {
			$name = bts_md( $coll ) . ' – ' . $name;
		}
		$out[] = '### [' . $name . '](' . get_permalink( $id ) . ')';

		$facts = array();
		if ( $coll_path ) {
			$facts[] = 'Collection: ' . bts_md( $coll_path );
		}
		if ( $p->is_type( 'variable' ) ) {
			$min = $p->get_variation_price( 'min', false );
			$max = $p->get_variation_price( 'max', false );
		} else {
			$min = $max = $p->get_price();
		}
		if ( '' !== (string) $min && (float) $min > 0 ) {
			$facts[] = 'Price: ' . $cur . ' ' . wc_format_decimal( $min, 0 ) . ( (float) $max > (float) $min ? '–' . wc_format_decimal( $max, 0 ) : '' ) . ' (excl. VAT)';
		}
		$facts[] = 'Availability: ' . ( $p->is_in_stock() ? 'in stock' : 'out of stock' );
		$map = array(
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
		foreach ( $map as $label => $val ) {
			$val = bts_md( $val );
			if ( '' !== $val ) {
				$facts[] = $label . ': ' . $val;
			}
		}
		foreach ( $facts as $f ) {
			$out[] = '- ' . $f;
		}
		$about = bts_trim( $p->get_short_description() ? $p->get_short_description() : $p->get_description(), 320 );
		if ( '' !== $about ) {
			$out[] = '- About: ' . bts_md( $about );
		}
		$out[] = '';
	}
	return implode( "\n", $out ) . "\n";
}

/** Non-empty terms of a taxonomy as nested Markdown list lines. */
function bts_term_tree_md( $taxonomy ) {
	$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return array();
	}
	$kids = array();
	foreach ( $terms as $t ) {
		$kids[ (int) $t->parent ][] = $t;
	}
	$lines = array();
	$walk  = function ( $parent, $depth ) use ( &$walk, &$kids, &$lines ) {
		if ( empty( $kids[ $parent ] ) ) {
			return;
		}
		usort( $kids[ $parent ], function ( $a, $b ) {
			return strnatcasecmp( $a->name, $b->name );
		} );
		foreach ( $kids[ $parent ] as $t ) {
			$st = bts_term_stats( $t );
			if ( ! $st['count'] ) {
				continue;
			}
			$link = get_term_link( $t );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$lines[] = str_repeat( '  ', $depth ) . '- [' . bts_md( $t->name ) . '](' . $link . '): ' . $st['count'] . ( 1 === $st['count'] ? ' product' : ' products' );
			$walk( (int) $t->term_id, $depth + 1 );
		}
	};
	$walk( 0, 0 );
	return $lines;
}

function bts_build_sitemap_md() {
	$s     = bts_store();
	$out   = array( '# ' . $s['name'] . ' – Sitemap', '', '> Every public page of ' . untrailingslashit( $s['url'] ) . ' in one Markdown file. Summary: ' . home_url( '/llms.txt' ) . '. Full product details: ' . home_url( '/llms-full.txt' ) . '.', '' );

	$out[] = '## Pages';
	$skip  = array_map( 'intval', array(
		get_option( 'woocommerce_cart_page_id' ),
		get_option( 'woocommerce_checkout_page_id' ),
		get_option( 'woocommerce_myaccount_page_id' ),
	) );
	$pages = get_pages( array( 'post_status' => 'publish', 'sort_column' => 'menu_order,post_title' ) );
	foreach ( $pages as $pg ) {
		if ( in_array( (int) $pg->ID, $skip, true ) || in_array( $pg->post_name, BTS_SKIP_PAGE_SLUGS, true ) ) {
			continue;
		}
		$title = (int) get_option( 'page_on_front' ) === (int) $pg->ID ? 'Home' : get_the_title( $pg );
		$out[] = '- [' . bts_md( $title ) . '](' . get_permalink( $pg ) . ')';
	}
	$out[] = '';

	foreach ( array( 'product_brand' => 'Brands', 'product_cat' => 'Categories', 'collection' => 'Collections' ) as $tax => $label ) {
		if ( ! taxonomy_exists( $tax ) ) {
			continue;
		}
		$lines = bts_term_tree_md( $tax );
		if ( $lines ) {
			$out[] = '## ' . $label;
			$out   = array_merge( $out, $lines );
			$out[] = '';
		}
	}

	$out[]   = '## Products';
	$current = null;
	foreach ( bts_catalog_products() as $row ) {
		if ( $row['brand'] !== $current ) {
			$current = $row['brand'];
			$out[]   = '';
			$out[]   = '### ' . bts_md( $current );
		}
		list( , $coll ) = bts_product_collection( $row['p']->get_id() );
		$name = bts_md( $row['p']->get_name() );
		if ( $coll && false === stripos( $name, $coll ) ) {
			$name = bts_md( $coll ) . ' – ' . $name;
		}
		$out[] = '- [' . $name . '](' . get_permalink( $row['p']->get_id() ) . ')';
	}
	return implode( "\n", $out ) . "\n";
}
