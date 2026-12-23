<?php
/**
 * BigTree – Regional FAQ (visible accordion + FAQPage JSON-LD)
 *
 * Install: WP Admin > Snippets > Add New, paste everything below the "<?php"
 * line, set "Run snippet everywhere", Save and Activate. Then add a Shortcode
 * widget with [bigtree_faq] to these Elementor templates (Theme Builder):
 *   - the Single Product template,
 *   - the Product Archive template used by collections (/collection/...).
 *
 * The shortcode prints the questions as a visible accordion AND the matching
 * FAQPage JSON-LD. Google requires FAQ markup to describe content visible on
 * the page, so the schema is never printed on its own.
 *
 * Answers come only from data the product already has (ACF fields such as
 * project, flame_retardant, durability, composition, origin,
 * minimum_order_quantity, maintenance_&_care). A question is left out when its
 * field is empty, so no page claims something its data does not support.
 *
 * Optional attributes: heading="Frequently Asked Questions" (empty = none),
 * max="6" (most questions shown).
 */

const BIGTREE_FAQ_REGION_Q = 'Saudi Arabia, the UAE or Egypt';
const BIGTREE_FAQ_REGION_A = 'Saudi Arabia (Riyadh, Jeddah, Dammam and Al Khobar), the UAE (Abu Dhabi, Dubai, Sharjah, Ajman, Umm Al Quwain, Ras Al Khaimah and Fujairah), Qatar, Kuwait, Bahrain, Oman, Egypt, Jordan, Iraq and key African markets including South Africa, Kenya and Tanzania';
// Category slugs whose products are named by colourway ("612"), so the name gets its collection in front.
const BIGTREE_FAQ_COLOURWAY_TOPS = array( 'fabrics', 'leathers', 'wallcoverings', 'floor-coverings' );
const BIGTREE_FAQ_USE_ORDER = array( 'hospitality', 'contract', 'residential', 'workplace', 'workspace', 'healthcare', 'marine (interior)', 'aviation' );

/** Meta text cleaned for an answer: entities decoded, tags stripped, lines joined, length capped. */
function bigtree_faq_text( $value, $max = 320 ) {
	if ( is_array( $value ) ) {
		$value = implode( ', ', array_filter( array_map( 'strval', $value ) ) );
	}
	$value = wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) );
	$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $value ) ), 'strlen' ) );
	$out   = '';
	foreach ( $lines as $i => $line ) {
		// "Abrasion Resistance:" + next line read as one phrase; other lines are separate items.
		$last = substr( $out, -1 );
		$sep  = 0 === $i ? '' : ( ':' === $last || '.' === $last ? ' ' : '; ' );
		$out .= $sep . $line;
	}
	$out = trim( preg_replace( '/\s+/', ' ', $out ) );
	if ( in_array( strtolower( $out ), array( '', 'n/a', 'na', '-', 'none', '0' ), true ) ) {
		return '';
	}
	if ( mb_strlen( $out ) > $max ) {
		$cut = mb_substr( $out, 0, $max );
		$pos = max( mb_strrpos( $cut, '; ' ), mb_strrpos( $cut, '. ' ) );
		$out = rtrim( $pos > $max / 2 ? mb_substr( $cut, 0, $pos ) : $cut, ' ;,.' ) . '…';
	}
	return $out;
}

/** Text ending in one full stop (or the ellipsis of a shortened value). */
function bigtree_faq_end( $text ) {
	$text = rtrim( $text, ' ;,.' );
	return preg_match( '/[…!?]$/u', $text ) ? $text : $text . '.';
}

/** "a, b and c" */
function bigtree_faq_join( $words ) {
	$words = array_values( $words );
	if ( count( $words ) < 2 ) {
		return implode( '', $words );
	}
	return implode( ', ', array_slice( $words, 0, -1 ) ) . ' and ' . end( $words );
}

/** Project uses from the `project` field or the Features attribute, best first, lower case. */
function bigtree_faq_uses( $product_id ) {
	$raw = (string) get_post_meta( $product_id, 'project', true );
	if ( '' === trim( $raw ) ) {
		$feats = wc_get_product_terms( $product_id, 'pa_features', array( 'fields' => 'names' ) );
		$raw   = is_array( $feats ) ? implode( ',', $feats ) : '';
	}
	$have = array_filter( array_map( 'strtolower', array_map( 'trim', explode( ',', html_entity_decode( $raw ) ) ) ) );
	$uses = array();
	foreach ( BIGTREE_FAQ_USE_ORDER as $u ) {
		if ( in_array( $u, $have, true ) ) {
			$uses[] = 'workspace' === $u ? 'workplace' : $u;
		}
	}
	return array_values( array_unique( $uses ) );
}

/** Deepest product category and its top-level slug. */
function bigtree_faq_category( $product_id ) {
	$terms = get_the_terms( $product_id, 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return array( null, '' );
	}
	$best  = null;
	$chain = array();
	foreach ( $terms as $t ) {
		$anc = get_ancestors( $t->term_id, 'product_cat', 'taxonomy' );
		if ( null === $best || count( $anc ) >= count( $chain ) ) {
			$best  = $t;
			$chain = $anc;
		}
	}
	$top = $chain ? get_term( end( $chain ), 'product_cat' ) : $best;
	return array( $best, $top && ! is_wp_error( $top ) ? $top->slug : '' );
}

/** The product's leaf collection term, or null. */
function bigtree_faq_collection( $product_id ) {
	$terms = taxonomy_exists( 'collection' ) ? get_the_terms( $product_id, 'collection' ) : false;
	if ( ! $terms || is_wp_error( $terms ) ) {
		return null;
	}
	$parents = wp_list_pluck( $terms, 'parent' );
	foreach ( $terms as $t ) {
		if ( ! in_array( $t->term_id, $parents, true ) ) {
			return $t;
		}
	}
	return $terms[0];
}

/** Display name: "612" becomes "Napoli 612" (or "Tony Veludo 44") for colourway products. */
function bigtree_faq_product_name( $product_id ) {
	$name = html_entity_decode( get_the_title( $product_id ), ENT_QUOTES, 'UTF-8' );
	list( $cat, $top ) = bigtree_faq_category( $product_id );
	$colourway = in_array( $top, BIGTREE_FAQ_COLOURWAY_TOPS, true );
	if ( ! $colourway && $cat ) {
		foreach ( get_ancestors( $cat->term_id, 'product_cat', 'taxonomy' ) as $aid ) {
			$a = get_term( $aid, 'product_cat' );
			if ( $a && ! is_wp_error( $a ) && 'Finishes' === $a->name ) {
				$colourway = true;
			}
		}
	}
	if ( $colourway && str_word_count( $name ) <= 3 ) {
		$coll   = bigtree_faq_collection( $product_id );
		$prefix = $coll ? preg_replace( '/\s+Collection$/i', '', html_entity_decode( $coll->name, ENT_QUOTES, 'UTF-8' ) ) : bigtree_faq_text( get_post_meta( $product_id, 'brand', true ), 60 );
		if ( $prefix && false === stripos( $name, $prefix ) ) {
			$name = $prefix . ' ' . $name;
		}
	}
	return $name;
}

/** [ [question, answer], ... ] for one product. */
function bigtree_faq_product_items( $product_id ) {
	$name  = bigtree_faq_product_name( $product_id );
	$uses  = bigtree_faq_uses( $product_id );
	$fr    = bigtree_faq_text( get_post_meta( $product_id, 'flame_retardant', true ), 260 );
	$dur   = bigtree_faq_text( get_post_meta( $product_id, 'durability', true ), 160 );
	$comp  = bigtree_faq_text( get_post_meta( $product_id, 'composition', true ), 160 );
	$wt    = bigtree_faq_text( get_post_meta( $product_id, 'weight', true ), 40 );
	$orig  = bigtree_faq_text( get_post_meta( $product_id, 'origin', true ), 60 );
	$moq   = bigtree_faq_text( get_post_meta( $product_id, 'minimum_order_quantity', true ), 60 );
	$care  = bigtree_faq_text( get_post_meta( $product_id, 'maintenance_&_care', true ), 300 );
	$items = array();

	$sectors = $uses ? bigtree_faq_join( array_slice( $uses, 0, 3 ) ) : 'commercial, hospitality and residential';
	$items[] = array(
		sprintf( 'Can %s be specified and delivered to projects in %s?', $name, BIGTREE_FAQ_REGION_Q ),
		sprintf( 'Yes. BigTree Group supplies %s to %s projects across %s. Contact our team for a quotation and delivery schedule.', $name, $sectors, BIGTREE_FAQ_REGION_A ),
	);

	$contract = array_intersect( $uses, array( 'hospitality', 'contract', 'workplace', 'healthcare' ) );
	if ( $contract ) {
		$a = sprintf( 'Yes. %s is specified for %s projects.', $name, bigtree_faq_join( $uses ) );
		if ( $dur ) {
			$a .= ' Durability: ' . bigtree_faq_end( $dur );
		}
		$items[] = array( sprintf( 'Is %s suitable for contract or hospitality use?', $name ), $a );
	}

	if ( $fr ) {
		$items[] = array(
			sprintf( 'Is %s flame retardant?', $name ),
			sprintf( '%s has the following fire ratings: %s', $name, bigtree_faq_end( $fr ) ),
		);
	}

	if ( $comp ) {
		$items[] = array(
			sprintf( 'What is %s made of?', $name ),
			'Composition: ' . bigtree_faq_end( $comp ) . ( $wt ? ' Weight: ' . bigtree_faq_end( $wt ) : '' ),
		);
	}

	if ( $orig ) {
		$items[] = array( sprintf( 'Where is %s made?', $name ), sprintf( '%s is made in %s', $name, bigtree_faq_end( $orig ) ) );
	}

	if ( $moq ) {
		$items[] = array(
			sprintf( 'What is the minimum order quantity for %s?', $name ),
			sprintf( 'The minimum order for %s is %s Larger project quantities are quoted on request.', $name, bigtree_faq_end( $moq ) ),
		);
	}

	if ( $care ) {
		$items[] = array( sprintf( 'How should %s be cleaned and maintained?', $name ), bigtree_faq_end( $care ) );
	}

	return $items;
}

/** Facts about a collection's products, cached for a day. */
function bigtree_faq_collection_stats( $term ) {
	$key   = 'bt_faq_coll_v1_' . $term->term_id;
	$stats = get_transient( $key );
	if ( false !== $stats ) {
		return $stats;
	}
	$q   = new WP_Query( array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => 200,
		'fields'         => 'ids',
		'tax_query'      => array( array( 'taxonomy' => $term->taxonomy, 'terms' => $term->term_id, 'include_children' => true ) ),
	) );
	$ids = $q->posts;
	update_meta_cache( 'post', $ids );
	update_object_term_cache( $ids, 'product' );

	$cats = $brands = $uses = array();
	$fr   = 0;
	foreach ( $ids as $pid ) {
		list( $cat ) = bigtree_faq_category( $pid );
		if ( $cat ) {
			$n          = html_entity_decode( $cat->name, ENT_QUOTES, 'UTF-8' );
			$cats[ $n ] = ( isset( $cats[ $n ] ) ? $cats[ $n ] : 0 ) + 1;
		}
		$b = bigtree_faq_text( get_post_meta( $pid, 'brand', true ), 60 );
		if ( $b ) {
			$brands[ $b ] = ( isset( $brands[ $b ] ) ? $brands[ $b ] : 0 ) + 1;
		}
		foreach ( bigtree_faq_uses( $pid ) as $u ) {
			$uses[ $u ] = ( isset( $uses[ $u ] ) ? $uses[ $u ] : 0 ) + 1;
		}
		if ( bigtree_faq_text( get_post_meta( $pid, 'flame_retardant', true ) ) ) {
			$fr++;
		}
	}
	arsort( $cats );
	arsort( $brands );
	$n         = count( $ids );
	$majority  = array_keys( array_filter( $uses, function ( $c ) use ( $n ) { return $c * 2 >= $n; } ) );
	$use_order = array_values( array_intersect( array_map( function ( $u ) { return 'workspace' === $u ? 'workplace' : $u; }, BIGTREE_FAQ_USE_ORDER ), $majority ) );
	$stats     = array(
		'total'  => (int) $q->found_posts,
		'cats'   => array_slice( array_keys( $cats ), 0, 3 ),
		'brands' => array_slice( array_keys( $brands ), 0, 2 ),
		'uses'   => array_values( array_unique( $use_order ) ),
		'all_fr' => $n > 0 && $fr === $n,
	);
	set_transient( $key, $stats, DAY_IN_SECONDS );
	return $stats;
}

/** [ [question, answer], ... ] for a collection page. */
function bigtree_faq_collection_items( $term ) {
	$s = bigtree_faq_collection_stats( $term );
	if ( ! $s['total'] ) {
		return array();
	}
	$name  = 'the ' . preg_replace( '/\s+Collection$/i', '', html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) ) . ' collection';
	$Name  = ucfirst( $name );
	$items = array();

	$sectors = $s['uses'] ? bigtree_faq_join( array_slice( $s['uses'], 0, 3 ) ) : 'commercial, hospitality and residential';
	$items[] = array(
		sprintf( 'Can %s be specified and delivered to projects in %s?', $name, BIGTREE_FAQ_REGION_Q ),
		sprintf( 'Yes. BigTree Group supplies %s to %s projects across %s. Contact our team for a quotation and delivery schedule.', $name, $sectors, BIGTREE_FAQ_REGION_A ),
	);

	$a = sprintf( '%s includes %d %s', $Name, $s['total'], 1 === $s['total'] ? 'product' : 'products' );
	if ( $s['brands'] ) {
		$a .= ' by ' . bigtree_faq_join( $s['brands'] );
	}
	if ( $s['cats'] ) {
		$a .= sprintf( ', in the %s %s', bigtree_faq_join( $s['cats'] ), count( $s['cats'] ) > 1 ? 'categories' : 'category' );
	}
	$items[] = array( sprintf( 'What does %s include?', $name ), $a . '.' );

	if ( array_intersect( $s['uses'], array( 'hospitality', 'contract', 'workplace', 'healthcare' ) ) ) {
		$items[] = array(
			sprintf( 'Is %s suitable for hospitality and contract projects?', $name ),
			sprintf( 'Yes. Most products in %s are specified for %s projects. Each product page lists its own ratings and test results.', $name, bigtree_faq_join( $s['uses'] ) ),
		);
	}

	if ( $s['all_fr'] ) {
		$items[] = array(
			sprintf( 'Are the products in %s flame retardant?', $name ),
			sprintf( 'Yes. Every product in %s has a fire rating. The standards for each one are listed on its product page.', $name ),
		);
	}
	return $items;
}

add_shortcode( 'bigtree_faq', function ( $atts ) {
	$atts = shortcode_atts( array( 'heading' => 'Frequently Asked Questions', 'max' => 6 ), $atts, 'bigtree_faq' );

	if ( is_singular( 'product' ) ) {
		$items = bigtree_faq_product_items( get_queried_object_id() );
	} elseif ( is_tax( 'collection' ) ) {
		$items = bigtree_faq_collection_items( get_queried_object() );
	} else {
		return '';
	}
	$items = array_slice( $items, 0, max( 1, (int) $atts['max'] ) );
	if ( ! $items ) {
		return '';
	}

	// JSON-LD built from exactly the questions and answers shown below.
	$schema = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'mainEntity' => array_map( function ( $qa ) {
			return array(
				'@type'          => 'Question',
				'name'           => $qa[0],
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $qa[1] ),
			);
		}, $items ),
	);

	$out  = bigtree_faq_styles();
	$out .= '<section class="bigtree-faq">';
	$out .= '<span class="bigtree-faq__eyebrow">FAQ</span>';
	if ( '' !== $atts['heading'] ) {
		$out .= '<h3 class="bigtree-faq__title">' . esc_html( $atts['heading'] ) . '</h3>';
	}
	$out .= '<div class="bigtree-faq__list">';
	foreach ( $items as $i => $qa ) {
		$out .= '<details class="bigtree-faq__item"' . ( 0 === $i ? ' open' : '' ) . '>';
		$out .= '<summary class="bigtree-faq__q"><span>' . esc_html( $qa[0] ) . '</span><span class="bigtree-faq__icon" aria-hidden="true"></span></summary>';
		$out .= '<div class="bigtree-faq__a"><p>' . esc_html( $qa[1] ) . '</p></div>';
		$out .= '</details>';
	}
	$out .= '</div></section>';
	$out .= '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>';
	return $out;
} );

/** Styles, printed once per page. Same tokens as the Pairs Well With block. */
function bigtree_faq_styles() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	return <<<'CSS'
<style id="bigtree-faq-css">
.bigtree-faq {
  --btf-brand: #562b45;
  --btf-brand-ink: #3d1e31;
  --btf-accent: #f4edf1;
  --btf-accent-line: #e4d3de;
  --btf-ink: #1d2430;
  --btf-ink-soft: #5b6472;
  --btf-line: #e4e7ec;
  --btf-radius: 12px;
  --btf-shadow: 0 1px 2px rgba(16,24,40,.06), 0 1px 3px rgba(16,24,40,.1);
  position: relative;
  box-sizing: border-box;
  margin: 2.5rem 0 1.5rem;
  padding: 1.75rem 2rem 1.5rem 2.25rem;
  background: #ffffff;
  border: 1px solid var(--btf-line);
  border-radius: var(--btf-radius);
  box-shadow: var(--btf-shadow);
  overflow: hidden;
}
.bigtree-faq::before {
  content: "";
  position: absolute; inset: 0 auto 0 0; width: 4px;
  background: linear-gradient(180deg, var(--btf-brand) 0%, var(--btf-brand-ink) 100%);
}
.bigtree-faq .bigtree-faq__eyebrow {
  display: inline-block;
  margin: 0 0 .55rem;
  padding: .2rem .6rem;
  font-size: .7rem; font-weight: 700; line-height: 1.4;
  letter-spacing: .08em; text-transform: uppercase;
  color: var(--btf-brand-ink);
  background: var(--btf-accent);
  border: 1px solid var(--btf-accent-line);
  border-radius: 999px;
}
.bigtree-faq .bigtree-faq__title {
  margin: 0 0 1rem;
  font-size: 1.4rem; font-weight: 700; line-height: 1.25; letter-spacing: -.01em;
  color: var(--btf-ink);
}
.bigtree-faq .bigtree-faq__list { border-top: 1px solid var(--btf-line); }
.bigtree-faq .bigtree-faq__item { border-bottom: 1px solid var(--btf-line); }
.bigtree-faq .bigtree-faq__q {
  display: flex; align-items: center; justify-content: space-between; gap: 1rem;
  padding: 1rem .25rem;
  font-size: 1rem; font-weight: 600; line-height: 1.45;
  color: var(--btf-ink);
  cursor: pointer;
  list-style: none;
  transition: color .15s ease;
}
.bigtree-faq .bigtree-faq__q::-webkit-details-marker { display: none; }
.bigtree-faq .bigtree-faq__q:hover { color: var(--btf-brand); }
.bigtree-faq .bigtree-faq__q:focus-visible { outline: 2px solid var(--btf-brand); outline-offset: 2px; border-radius: 6px; }
.bigtree-faq .bigtree-faq__icon {
  position: relative; flex: none;
  width: 28px; height: 28px;
  border-radius: 999px;
  background: var(--btf-accent);
  border: 1px solid var(--btf-accent-line);
  transition: background .2s ease, transform .25s ease;
}
.bigtree-faq .bigtree-faq__icon::before,
.bigtree-faq .bigtree-faq__icon::after {
  content: "";
  position: absolute; top: 50%; left: 50%;
  width: 10px; height: 2px; margin: -1px 0 0 -5px;
  background: var(--btf-brand-ink);
  border-radius: 2px;
  transition: transform .25s ease, background .2s ease;
}
.bigtree-faq .bigtree-faq__icon::after { transform: rotate(90deg); }
.bigtree-faq .bigtree-faq__item[open] .bigtree-faq__icon { background: var(--btf-brand); border-color: var(--btf-brand); }
.bigtree-faq .bigtree-faq__item[open] .bigtree-faq__icon::before,
.bigtree-faq .bigtree-faq__item[open] .bigtree-faq__icon::after { background: #ffffff; }
.bigtree-faq .bigtree-faq__item[open] .bigtree-faq__icon::after { transform: rotate(0deg); }
.bigtree-faq .bigtree-faq__item[open] .bigtree-faq__q { color: var(--btf-brand-ink); }
.bigtree-faq .bigtree-faq__a { padding: 0 3rem 1.1rem .25rem; }
.bigtree-faq .bigtree-faq__a p {
  margin: 0;
  max-width: 80ch;
  font-size: .95rem; line-height: 1.75;
  color: var(--btf-ink-soft);
}
.bigtree-faq .bigtree-faq__item[open] .bigtree-faq__a { animation: bigtree-faq-in .2s ease-out; }
@keyframes bigtree-faq-in { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
@media (max-width: 560px) {
  .bigtree-faq { margin: 1.75rem 0 1rem; padding: 1.25rem 1.25rem 1rem 1.5rem; }
  .bigtree-faq .bigtree-faq__title { font-size: 1.15rem; }
  .bigtree-faq .bigtree-faq__q { font-size: .95rem; }
  .bigtree-faq .bigtree-faq__a { padding-right: .25rem; }
}
@media (prefers-reduced-motion: reduce) {
  .bigtree-faq, .bigtree-faq * { transition: none !important; animation: none !important; }
}
</style>
CSS;
}
