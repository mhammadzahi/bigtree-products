<?php
/**
 * BigTree Group – AI search readiness (bigtree-group.com)
 *
 * Fixes what WooCommerce's "AI shopping health" report flags, for a B2B
 * library whose prices are given by quotation only:
 *
 *  1. Prices stay private. WooCommerce published the stored prices in each
 *     product's JSON-LD offer, in the public Store API and in the UCP catalog
 *     that AI shopping agents read, although product pages show none. This
 *     removes them from those three places and from WooCommerce's product
 *     Open Graph tags. The cart / inquiry list and the authenticated REST API
 *     (wc/v3) are unchanged.
 *  2. Meta description, Open Graph and Twitter tags on the home page, regular
 *     pages, /shop/, categories, Selections/collections, brands and tags, and
 *     on products that have no `_bigtree_meta_description` yet (the "Product
 *     Meta Description + Social Tags" snippet covers the others).
 *  3. Home page JSON-LD: Organization (logo, contact, address, regions,
 *     social profiles) and WebSite with a product SearchAction.
 *  4. One <h1> per page: the product title (Elementor heading widget
 *     BGS_PRODUCT_TITLE_WIDGET in the Single Product template printed an <h2>)
 *     and a screen-reader <h1> on the home page, which had none.
 *  5. A products RSS feed at /shop/feed/ (newest 50, no prices), linked from
 *     every page. The "Disable & Remove RSS feed links" snippet still blocks
 *     every other feed.
 *
 * Install: Snippets > Add New, paste everything below "<?php", "Run snippet
 * everywhere", Save and Activate. Then clear the Cache Enabler cache.
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

const BGS_PRODUCT_TITLE_WIDGET = '1d9332d3';
const BGS_LOGO                 = '/wp-content/uploads/2025/10/alt-logo-1.png';

const BGS_HOME_DESCRIPTION = 'BigTree\'s B2B library of contract furniture, lighting, fabrics, leathers, wallcoverings and rugs for hospitality and residential projects across the GCC.';

/** Hand-written descriptions for pages whose text is mostly layout. Keyed by page slug. */
const BGS_PAGE_DESCRIPTIONS = array(
	'company-profile' => 'BigTree Group, Dubai: we source, customise and supply furniture, lighting, fabrics and finishes for hospitality, corporate and residential projects.',
	'contact-us'      => 'Contact BigTree Group, Business Bay, Dubai, for quotations, samples and trade accounts: +971 4 341 3334 or info@bigtree-group.com.',
	'all-selections'  => 'Browse every BigTree Group Selection: curated brand libraries of contract furniture, lighting, upholstery fabrics, leathers, wallcoverings and rugs.',
	'shop'            => 'Search 22,000+ contract furniture, lighting, fabric, leather, wallcovering and rug products in BigTree Group\'s B2B library. Quotes on request.',
);

const BGS_ORG = array(
	'name'      => 'BigTree Group',
	'alt_name'  => 'BigTree',
	'email'     => 'info@bigtree-group.com',
	'phone'     => '+971-4-341-3334',
	'street'    => 'Single Business Tower, Office 2703A, 27th Floor, Sheikh Zayed Road, Business Bay',
	'city'      => 'Dubai',
	'country'   => 'AE',
	'same_as'   => array(
		'https://www.linkedin.com/company/bigtreegroup/',
		'https://www.instagram.com/ilovebigtree',
		'https://www.pinterest.com/BigTreenews/',
		'https://www.facebook.com/BigTreeGroup',
	),
	'areas'     => array( 'Saudi Arabia', 'United Arab Emirates', 'Qatar', 'Kuwait', 'Bahrain', 'Oman', 'Egypt', 'Jordan', 'Iraq', 'South Africa', 'Kenya', 'Tanzania' ),
	'retail'    => 'https://shop.bigtree-group.com/',
);

function bgs_seo_plugin_active() {
	return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
}

function bgs_clean( $html ) {
	$t = wp_strip_all_tags( strip_shortcodes( (string) $html ), true );
	$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $t ) );
}

function bgs_trim( $text, $max = 158 ) {
	$text = bgs_clean( $text );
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

function bgs_is_blank( $s ) {
	$s = strtolower( trim( (string) $s ) );
	return '' === $s || in_array( $s, array( 'n/a', 'na', '-', 'none' ), true );
}

/* ------------------------------------------------------------------ */
/* 1. Keep prices private                                               */
/* ------------------------------------------------------------------ */

// Product JSON-LD: no offer (it only carried the hidden price).
add_filter( 'woocommerce_structured_data_product', function ( $markup ) {
	if ( is_array( $markup ) ) {
		unset( $markup['offers'] );
	}
	return $markup;
}, 99 );

// WooCommerce's product Open Graph tags: drop price tags.
add_filter( 'woocommerce_open_graph_tags', function ( $tags ) {
	if ( ! is_array( $tags ) ) {
		return $tags;
	}
	foreach ( $tags as $i => $group ) {
		if ( ! is_array( $group ) ) {
			continue;
		}
		foreach ( array_keys( $group ) as $property ) {
			if ( preg_match( '/^(product|og):(price|sale_price|original_price)/', (string) $property ) ) {
				unset( $group[ $property ] );
			}
		}
		if ( $group ) {
			$tags[ $i ] = $group;
		} else {
			unset( $tags[ $i ] );
		}
	}
	return array_values( $tags );
}, 99 );

/** Remove price fields from one Store API product. */
function bgs_strip_store_api_prices( $p ) {
	$was_object = is_object( $p );
	if ( $was_object ) {
		$p = (array) $p;
	}
	if ( ! is_array( $p ) ) {
		return $p;
	}
	if ( isset( $p['prices'] ) && ( is_array( $p['prices'] ) || is_object( $p['prices'] ) ) ) {
		$prices = (array) $p['prices'];
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $k ) {
			if ( array_key_exists( $k, $prices ) ) {
				$prices[ $k ] = '';
			}
		}
		$prices['price_range'] = null;
		$p['prices']           = is_object( $p['prices'] ) ? (object) $prices : $prices;
	}
	if ( isset( $p['price_html'] ) ) {
		$p['price_html'] = '';
	}
	return $was_object ? (object) $p : $p;
}

/** Remove price fields from UCP catalog data (any depth). */
function bgs_strip_ucp_prices( $data ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}
	foreach ( array( 'price', 'price_range', 'list_price', 'compare_at_price' ) as $k ) {
		unset( $data[ $k ] );
	}
	foreach ( $data as $k => $v ) {
		if ( is_array( $v ) ) {
			$data[ $k ] = bgs_strip_ucp_prices( $v );
		}
	}
	return $data;
}

// Public product catalogs: Store API product routes and the UCP catalog.
add_filter( 'rest_request_after_callbacks', function ( $response, $handler, $request ) {
	if ( ! $response instanceof WP_REST_Response || ! $request instanceof WP_REST_Request ) {
		return $response;
	}
	$route = (string) $request->get_route();
	if ( preg_match( '~^/wc/store(/v\d+)?/products(/|$)~', $route ) && ! preg_match( '~^/wc/store(/v\d+)?/products/(categories|brands|tags|attributes|reviews|collection-data)~', $route ) ) {
		$data = $response->get_data();
		if ( isset( $data['id'] ) || ( is_object( $data ) && isset( $data->id ) ) ) {
			$data = bgs_strip_store_api_prices( $data );
		} elseif ( is_array( $data ) ) {
			$data = array_map( 'bgs_strip_store_api_prices', $data );
		}
		$response->set_data( $data );
	} elseif ( preg_match( '~^/wc/store(/v\d+)?/products/collection-data~', $route ) ) {
		$data = $response->get_data();
		if ( is_array( $data ) ) {
			$data['price_range'] = null;
			$response->set_data( $data );
		}
	} elseif ( preg_match( '~^/wc/ucp/v\d+/catalog/~', $route ) ) {
		$response->set_data( bgs_strip_ucp_prices( $response->get_data() ) );
	}
	return $response;
}, 99, 3 );

/* ------------------------------------------------------------------ */
/* 2–3. Meta description, Open Graph, home JSON-LD                      */
/* ------------------------------------------------------------------ */

function bgs_logo() {
	return home_url( BGS_LOGO );
}

function bgs_term_image( WP_Term $term ) {
	$thumb = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
	$url   = $thumb ? wp_get_attachment_image_url( $thumb, 'large' ) : '';
	return $url ? $url : bgs_logo();
}

/** Fallback description for a product without `_bigtree_meta_description`. */
function bgs_product_description( WC_Product $p ) {
	$name  = bgs_clean( $p->get_name() );
	$brand = wp_get_post_terms( $p->get_id(), 'product_brand', array( 'fields' => 'names' ) );
	$brand = ( ! is_wp_error( $brand ) && $brand ) ? bgs_clean( $brand[0] ) : bgs_clean( get_post_meta( $p->get_id(), 'brand', true ) );
	$cat   = '';
	$cats  = wp_get_post_terms( $p->get_id(), 'product_cat' );
	if ( ! is_wp_error( $cats ) && $cats ) {
		usort( $cats, function ( $a, $b ) {
			return count( get_ancestors( $b->term_id, 'product_cat' ) ) - count( get_ancestors( $a->term_id, 'product_cat' ) );
		} );
		$cat = bgs_clean( $cats[0]->name );
	}
	$bits = array();
	foreach ( array( 'composition', 'size', 'color' ) as $k ) {
		$v = bgs_clean( get_post_meta( $p->get_id(), $k, true ) );
		if ( ! bgs_is_blank( $v ) && mb_strlen( $v ) <= 40 ) {
			$bits[] = $v;
		}
	}
	$desc = 'Specify ' . $name . ( $brand && ! bgs_is_blank( $brand ) ? ' by ' . $brand : '' ) . ( $cat ? ' from our ' . $cat . ' range' : '' ) . '.';
	if ( $bits ) {
		$desc .= ' ' . implode( ', ', $bits ) . '.';
	}
	return $desc . ' Specifications online; request a trade quote.';
}

/** desc, title, url, image, type for the current request, or null. */
function bgs_head_context() {
	if ( is_front_page() ) {
		return array( 'desc' => BGS_HOME_DESCRIPTION, 'title' => BGS_ORG['name'] . ' – Realizing Interiors', 'url' => home_url( '/' ), 'image' => bgs_logo(), 'type' => 'website' );
	}
	if ( function_exists( 'is_shop' ) && is_shop() ) {
		return array( 'desc' => BGS_PAGE_DESCRIPTIONS['shop'], 'title' => 'Shop – ' . BGS_ORG['name'], 'url' => get_permalink( wc_get_page_id( 'shop' ) ), 'image' => bgs_logo(), 'type' => 'website' );
	}
	if ( is_tax( array( 'product_cat', 'product_tag', 'product_brand', 'collection' ) ) ) {
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term ) {
			return null;
		}
		$desc = bgs_clean( term_description( $term ) );
		if ( mb_strlen( $desc ) < 50 ) {
			$name = bgs_clean( $term->name );
			switch ( $term->taxonomy ) {
				case 'collection':
					$label = ( false !== stripos( $name, 'selection' ) || false !== stripos( $name, 'collection' ) ) ? $name : $name . ' collection';
					$desc  = sprintf( 'Explore the %s at BigTree Group: products for hospitality, contract and residential projects, with full specifications. Request a trade quote.', $label );
					break;
				case 'product_brand':
					$desc = sprintf( 'Specify %s products from BigTree Group\'s B2B library, with full specifications, for projects across the GCC. Request a trade quote.', $name );
					break;
				default:
					$desc = sprintf( 'Browse %s at BigTree Group: specifications, colours and finishes for hospitality, contract and residential projects across the GCC. Request a trade quote.', $name );
			}
		}
		$link = get_term_link( $term );
		return array( 'desc' => $desc, 'title' => bgs_clean( $term->name ) . ' – ' . BGS_ORG['name'], 'url' => is_wp_error( $link ) ? '' : $link, 'image' => bgs_term_image( $term ), 'type' => 'website' );
	}
	if ( is_singular( 'product' ) ) {
		$id = get_queried_object_id();
		if ( '' !== trim( (string) get_post_meta( $id, '_bigtree_meta_description', true ) ) ) {
			return null; // The "Product Meta Description + Social Tags" snippet prints these.
		}
		$p = wc_get_product( $id );
		if ( ! $p ) {
			return null;
		}
		$img = get_the_post_thumbnail_url( $id, 'large' );
		return array( 'desc' => bgs_product_description( $p ), 'title' => bgs_clean( $p->get_name() ), 'url' => get_permalink( $id ), 'image' => $img ? $img : bgs_logo(), 'type' => 'product' );
	}
	if ( is_page() ) {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return null;
		}
		$skip = array_map( 'intval', array( get_option( 'woocommerce_cart_page_id' ), get_option( 'woocommerce_checkout_page_id' ), get_option( 'woocommerce_myaccount_page_id' ) ) );
		if ( in_array( (int) $post->ID, $skip, true ) ) {
			return null;
		}
		$desc = isset( BGS_PAGE_DESCRIPTIONS[ $post->post_name ] ) ? BGS_PAGE_DESCRIPTIONS[ $post->post_name ] : bgs_clean( $post->post_excerpt ? $post->post_excerpt : $post->post_content );
		if ( mb_strlen( $desc ) < 60 ) {
			return null;
		}
		$img = get_the_post_thumbnail_url( $post, 'large' );
		return array( 'desc' => $desc, 'title' => bgs_clean( get_the_title( $post ) ) . ' – ' . BGS_ORG['name'], 'url' => get_permalink( $post ), 'image' => $img ? $img : bgs_logo(), 'type' => 'website' );
	}
	return null;
}

// Hello Elementor prints its own description from the excerpt; keep one.
add_action( 'wp', function () {
	if ( ! is_admin() && ! bgs_seo_plugin_active() ) {
		remove_action( 'wp_head', 'hello_elementor_add_description_meta_tag' );
	}
} );

add_action( 'wp_head', function () {
	if ( is_admin() || bgs_seo_plugin_active() ) {
		return;
	}
	try {
		$ctx = bgs_head_context();
		if ( $ctx ) {
			$desc = bgs_trim( $ctx['desc'] );
			echo "<!-- BigTree AI search meta -->\n";
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
			printf( '<meta property="og:type" content="%s" />' . "\n", esc_attr( $ctx['type'] ) );
			printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( BGS_ORG['name'] ) );
			echo '<meta property="og:locale" content="en_US" />' . "\n";
			printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $ctx['title'] ) );
			printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
			if ( $ctx['url'] ) {
				printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $ctx['url'] ) );
			}
			printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $ctx['image'] ) );
			echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
			printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $ctx['title'] ) );
			printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( $desc ) );
		}
		if ( is_front_page() ) {
			echo '<script type="application/ld+json">' . wp_json_encode( bgs_home_graph(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
		}
	} catch ( Throwable $e ) {
		return;
	}
}, 3 );

function bgs_home_graph() {
	$o    = BGS_ORG;
	$home = home_url( '/' );
	$addr = array(
		'@type'           => 'PostalAddress',
		'streetAddress'   => $o['street'],
		'addressLocality' => $o['city'],
		'addressCountry'  => $o['country'],
	);
	$areas = array_map( function ( $c ) {
		return array( '@type' => 'Country', 'name' => $c );
	}, $o['areas'] );
	return array(
		'@context' => 'https://schema.org',
		'@graph'   => array(
			array(
				'@type'         => 'Organization',
				'@id'           => $home . '#organization',
				'name'          => $o['name'],
				'alternateName' => $o['alt_name'],
				'url'           => $home,
				'logo'          => array( '@type' => 'ImageObject', 'url' => bgs_logo() ),
				'image'         => bgs_logo(),
				'description'   => BGS_HOME_DESCRIPTION,
				'email'         => $o['email'],
				'telephone'     => $o['phone'],
				'address'       => $addr,
				'areaServed'    => $areas,
				'knowsAbout'    => array( 'Contract furniture', 'Hospitality furniture', 'Outdoor furniture', 'Architectural lighting', 'Upholstery fabrics', 'Upholstery leather', 'Wallcoverings', 'Rugs and carpets', 'Fine art' ),
				'contactPoint'  => array(
					array(
						'@type'             => 'ContactPoint',
						'contactType'       => 'sales',
						'email'             => $o['email'],
						'telephone'         => $o['phone'],
						'areaServed'        => array( 'SA', 'AE', 'QA', 'KW', 'BH', 'OM', 'EG', 'JO', 'IQ', 'ZA', 'KE', 'TZ' ),
						'availableLanguage' => array( 'English', 'Arabic' ),
						'hoursAvailable'    => array(
							'@type'     => 'OpeningHoursSpecification',
							'dayOfWeek' => array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ),
							'opens'     => '09:00',
							'closes'    => '19:00',
						),
					),
				),
				'sameAs'        => $o['same_as'],
				'subOrganization' => array( '@type' => 'OnlineStore', 'name' => 'BigTree Shop', 'url' => $o['retail'] ),
			),
			array(
				'@type'           => 'WebSite',
				'@id'             => $home . '#website',
				'url'             => $home,
				'name'            => $o['name'],
				'inLanguage'      => 'en',
				'publisher'       => array( '@id' => $home . '#organization' ),
				'potentialAction' => array(
					'@type'       => 'SearchAction',
					'target'      => array( '@type' => 'EntryPoint', 'urlTemplate' => home_url( '/?s={search_term_string}&post_type=product' ) ),
					'query-input' => 'required name=search_term_string',
				),
			),
		),
	);
}

/* ------------------------------------------------------------------ */
/* 4. One <h1> per page                                                 */
/* ------------------------------------------------------------------ */

add_filter( 'elementor/widget/render_content', function ( $content, $widget ) {
	static $done = false;
	if ( $done || ! is_object( $widget ) || ! method_exists( $widget, 'get_id' ) ) {
		return $content;
	}
	if ( BGS_PRODUCT_TITLE_WIDGET !== $widget->get_id() || ! is_singular( 'product' ) ) {
		return $content;
	}
	$new = preg_replace( '~<h2(\s+class="elementor-heading-title[^"]*")>(.*?)</h2>~s', '<h1$1>$2</h1>', $content, 1, $count );
	if ( $count ) {
		$done = true;
		return $new;
	}
	return $content;
}, 10, 2 );

// The home page has no visible heading text to promote: give it a screen-reader <h1>.
add_action( 'wp_body_open', function () {
	if ( is_front_page() ) {
		echo '<h1 class="screen-reader-text" style="position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0">' . esc_html( BGS_ORG['name'] . ' – B2B sourcing library for contract furniture, lighting, fabrics, leathers and wallcoverings' ) . '</h1>' . "\n";
	}
} );

/* ------------------------------------------------------------------ */
/* 5. Products feed                                                     */
/* ------------------------------------------------------------------ */

function bgs_is_product_feed() {
	return is_feed() && is_post_type_archive( 'product' ) && ! is_comment_feed();
}

// Let /shop/feed/ through the "Disable & Remove RSS feed links" snippet.
add_action( 'template_redirect', function () {
	if ( ! bgs_is_product_feed() || ! function_exists( 'bigtree_disable_feeds' ) ) {
		return;
	}
	foreach ( array( 'do_feed', 'do_feed_rdf', 'do_feed_rss', 'do_feed_rss2', 'do_feed_atom' ) as $hook ) {
		remove_action( $hook, 'bigtree_disable_feeds', 1 );
	}
}, 0 );

add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_feed() || ! $q->is_post_type_archive( 'product' ) ) {
		return;
	}
	$q->set( 'posts_per_rss', 50 );
	$q->set( 'post_status', 'publish' );
	$q->set( 'orderby', 'date' );
	$q->set( 'order', 'DESC' );
	$tax   = (array) $q->get( 'tax_query' );
	$tax[] = array( 'taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => array( 'exclude-from-catalog' ), 'operator' => 'NOT IN' );
	$q->set( 'tax_query', $tax );
} );

add_action( 'wp_head', function () {
	$feed = get_post_type_archive_feed_link( 'product' );
	if ( $feed ) {
		printf( '<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n", esc_attr( BGS_ORG['name'] . ' – New Products' ), esc_url( $feed ) );
	}
}, 4 );
