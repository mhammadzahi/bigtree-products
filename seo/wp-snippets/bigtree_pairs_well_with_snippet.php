<?php
/**
 * BigTree – "Pairs Well With" internal links
 *
 * Install: WP Admin > Snippets > Add New, paste everything below the "<?php"
 * line, set "Run snippet everywhere", Save and Activate. Then add a Shortcode
 * widget with [bigtree_pairs_well_with] near the bottom of these Elementor
 * templates (Templates > Theme Builder):
 *   - the Single Product template,
 *   - the Product Archive template(s) used by product categories and by
 *     collections (/collection/...).
 *
 * What it prints: a short paragraph that links to 1–3 complementary product
 * categories, e.g. on a dining table: "Looking for complementary pieces? Pair
 * this table with our Dining Chairs, or explore Velvet upholstery and
 * Pendants." On a product it also links to the product's own collection.
 *
 * How the context is found:
 *   - product page: the product's deepest category;
 *   - category page: that category;
 *   - collection page: the most common category among its products (cached
 *     for a day).
 * Then the category and its parents are looked up in BIGTREE_PAIRS, closest
 * first. Edit BIGTREE_PAIRS to change the pairings; slugs are WooCommerce
 * product-category slugs. Missing slugs are skipped silently.
 *
 * Optional shortcode attribute: heading="Pairs Well With" (empty = no heading).
 */

// slug => [ kind, noun, plural, [ target slug => link text (null = category name) ] ]
// kind picks the wording: pair (furniture, objects), upholster (fabrics,
// leathers), dress (curtain fabrics), light (lighting), surface (walls, floors).
const BIGTREE_PAIRS = array(
	// ---- Furniture
	'dining-tables'           => array( 'pair', 'table', 'tables', array( 'dining-chairs' => null, 'velvet-fabrics' => 'Velvet upholstery', 'pendants' => null ) ),
	'dining-chairs'           => array( 'pair', 'chair', 'chairs', array( 'dining-tables' => null, 'velvet-fabrics' => 'Velvet upholstery', 'pendants' => null ) ),
	'lounge-tables'           => array( 'pair', 'table', 'tables', array( 'sofas' => null, 'lounge-chairs' => null, 'table-lamps' => null ) ),
	'sofas'                   => array( 'pair', 'sofa', 'sofas', array( 'lounge-tables' => null, 'cushions-soft-accents' => 'Cushions', 'area-rugs-rugs-floor-covering' => 'Area Rugs' ) ),
	'lounge-chairs'           => array( 'pair', 'chair', 'chairs', array( 'lounge-tables' => null, 'floor-lamps' => null, 'boucle-fabrics' => 'Bouclé upholstery' ) ),
	'stools'                  => array( 'pair', 'stool', 'stools', array( 'pendants' => null, 'restaurant-bar' => 'Restaurant & Bar accessories', 'leathers' => 'Leathers' ) ),
	'seating'                 => array( 'pair', 'piece', 'pieces', array( 'tables' => null, 'velvet-fabrics' => 'Velvet upholstery', 'floor-lamps' => null ) ),
	'tables'                  => array( 'pair', 'table', 'tables', array( 'seating' => null, 'pendants' => null, 'table-accents' => 'Table Accents' ) ),
	'bathroom-fixtures'       => array( 'pair', 'fixture', 'fixtures', array( 'bath-accessories' => null, 'tiles-wall-cladding' => 'Wall Tiles', 'wall-lights' => null ) ),
	'entertainment-furniture' => array( 'pair', 'table', 'tables', array( 'lounge-chairs' => null, 'stools' => null, 'pendants' => null ) ),
	'storage'                 => array( 'pair', 'piece', 'pieces', array( 'vases-decoratives' => 'Vases', 'table-lamps' => null, 'wall-arts' => 'Wall Art' ) ),
	'bedroom'                 => array( 'pair', 'piece', 'pieces', array( 'bedding-sets-bed-and-baths' => 'Bedding Sets', 'table-lamps' => null, 'velvet-fabrics' => 'Velvet upholstery' ) ),
	'desks-furniture'         => array( 'pair', 'desk', 'desks', array( 'lounge-chairs' => null, 'table-lamps' => null, 'storage' => null ) ),
	'furniture'               => array( 'pair', 'piece', 'pieces', array( 'lighting' => null, 'floor-coverings' => null, 'fabrics' => null ) ),

	// ---- Outdoor
	'dining-chairs-seating-outdoor-2' => array( 'pair', 'chair', 'chairs', array( 'dining-tables-tables-outdoor-2' => 'Outdoor Dining Tables', 'parasols' => null, 'outdoor-fabrics' => 'Outdoor Fabrics' ) ),
	'seating-outdoor-2'               => array( 'pair', 'piece', 'pieces', array( 'lounge-tables-tables-outdoor-2' => 'Outdoor Lounge Tables', 'outdoor-fabrics' => 'Outdoor Fabrics', 'lighting-outdoor-2' => 'Outdoor Lighting' ) ),
	'dining-tables-tables-outdoor-2'  => array( 'pair', 'table', 'tables', array( 'dining-chairs-seating-outdoor-2' => 'Outdoor Dining Chairs', 'parasols' => null, 'lighting-outdoor-2' => 'Outdoor Lighting' ) ),
	'lounge-tables-tables-outdoor-2'  => array( 'pair', 'table', 'tables', array( 'sofas-seating-outdoor-2' => 'Outdoor Sofas', 'lounge-chairs-seating-outdoor-2' => 'Outdoor Lounge Chairs', 'rechargeable-lights-lighting-outdoor-2' => 'Rechargeable Lights' ) ),
	'tables-outdoor-2'                => array( 'pair', 'table', 'tables', array( 'seating-outdoor-2' => 'Outdoor Seating', 'parasols' => null, 'lighting-outdoor-2' => 'Outdoor Lighting' ) ),
	'lighting-outdoor-2'              => array( 'light', 'light', 'lights', array( 'seating-outdoor-2' => 'Outdoor Seating', 'architectural-planters-floor-lamps-outdoor-2' => 'Architectural Planters', 'tables-outdoor-2' => 'Outdoor Tables' ) ),
	'parasols'                        => array( 'pair', 'parasol', 'parasols', array( 'seating-outdoor-2' => 'Outdoor Seating', 'tables-outdoor-2' => 'Outdoor Tables', 'outdoor-fabrics' => 'Outdoor Fabrics' ) ),
	'outdoor-2'                       => array( 'pair', 'piece', 'pieces', array( 'seating-outdoor-2' => 'Outdoor Seating', 'lighting-outdoor-2' => 'Outdoor Lighting', 'outdoor-fabrics' => 'Outdoor Fabrics' ) ),
	// Furniture > Outdoor (some products sit in both outdoor trees)
	'outdoor-furniture'               => array( 'pair', 'piece', 'pieces', array( 'tables-outdoor-2' => 'Outdoor Tables', 'parasols' => null, 'lighting-outdoor-2' => 'Outdoor Lighting' ) ),

	// ---- Lighting
	'pendants'      => array( 'light', 'pendant', 'pendants', array( 'dining-tables' => null, 'dining-chairs' => null, 'wall-lights' => null ) ),
	'table-lamps'   => array( 'light', 'lamp', 'lamps', array( 'lounge-tables' => null, 'sofas' => null, 'lampshades' => null ) ),
	'floor-lamps'   => array( 'light', 'lamp', 'lamps', array( 'sofas' => null, 'lounge-chairs' => null, 'area-rugs-rugs-floor-covering' => 'Area Rugs' ) ),
	'wall-lights'   => array( 'light', 'light', 'lights', array( 'wallcoverings' => null, 'wall-arts' => 'Wall Art', 'pendants' => null ) ),
	'bollard-lights' => array( 'light', 'light', 'lights', array( 'seating-outdoor-2' => 'Outdoor Seating', 'architectural-planters-floor-lamps-outdoor-2' => 'Architectural Planters', 'parasols' => null ) ),
	'flood-lights'  => array( 'light', 'light', 'lights', array( 'seating-outdoor-2' => 'Outdoor Seating', 'bollard-lights' => null, 'wall-lights' => null ) ),
	'lighting'      => array( 'light', 'light', 'lights', array( 'seating' => null, 'wallcoverings' => null, 'area-rugs-rugs-floor-covering' => 'Area Rugs' ) ),

	// ---- Fabrics and leathers
	'drapery-fabrics'           => array( 'dress', 'fabric', 'fabrics', array( 'voiles' => 'Sheer Voiles', 'trimmings' => null, 'textiles' => 'Textile Wallcoverings' ) ),
	'voiles'                    => array( 'dress', 'sheer', 'sheers', array( 'drapery-fabrics' => 'Drapery Fabrics', 'trimmings' => null, 'textiles' => 'Textile Wallcoverings' ) ),
	'trimmings'                 => array( 'upholster', 'trimming', 'trimmings', array( 'drapery-fabrics' => 'Drapery Fabrics', 'velvet-fabrics' => 'Velvets', 'cushions-soft-accents' => 'Cushions' ) ),
	'decorative-accessories-2'  => array( 'upholster', 'accessory', 'accessories', array( 'trimmings' => null, 'velvet-fabrics' => 'Velvets', 'sofas' => null ) ),
	'outdoor-fabrics'           => array( 'upholster', 'fabric', 'fabrics', array( 'sofas-seating-outdoor-2' => 'Outdoor Sofas', 'lounge-chairs-seating-outdoor-2' => 'Outdoor Lounge Chairs', 'parasols' => null ) ),
	'faux-leather-fabrics'      => array( 'upholster', 'faux leather', 'faux leathers', array( 'dining-chairs' => null, 'stools' => null, 'leathers' => 'Natural Leathers' ) ),
	'fabrics'                   => array( 'upholster', 'fabric', 'fabrics', array( 'sofas' => null, 'lounge-chairs' => null, 'trimmings' => null ) ),
	'leathers'                  => array( 'upholster', 'leather', 'leathers', array( 'sofas' => null, 'lounge-chairs' => null, 'stools' => null ) ),

	// ---- Walls and floors
	'wallcoverings'   => array( 'surface', 'wallcovering', 'wallcoverings', array( 'wall-lights' => null, 'wall-arts' => 'Wall Art', 'drapery-fabrics' => 'Drapery Fabrics' ) ),
	'floor-coverings' => array( 'surface', 'rug', 'rugs', array( 'sofas' => null, 'lounge-tables' => null, 'floor-lamps' => null ) ),

	// ---- Objects
	'guestroom'                  => array( 'pair', 'piece', 'pieces', array( 'bedding-sets-bed-and-baths' => 'Bedding Sets', 'bath-accessories' => null, 'bathroom-fixtures' => 'Bathroom Fixtures' ) ),
	'restaurant-bar'             => array( 'pair', 'piece', 'pieces', array( 'tableware' => null, 'dining-tables' => null, 'stools' => null ) ),
	'bedding-sets-bed-and-baths' => array( 'pair', 'set', 'sets', array( 'cushions-soft-accents' => 'Cushions', 'bath-accessories' => null, 'table-lamps' => null ) ),
	'bath-accessories'           => array( 'pair', 'piece', 'pieces', array( 'bathroom-fixtures' => 'Bathroom Fixtures', 'bedding-sets-bed-and-baths' => 'Bedding Sets', 'guestroom' => 'Guestroom amenities' ) ),
	'bed-and-baths'              => array( 'pair', 'piece', 'pieces', array( 'bathroom-fixtures' => 'Bathroom Fixtures', 'cushions-soft-accents' => 'Cushions', 'table-lamps' => null ) ),
	'tableware'                  => array( 'pair', 'piece', 'pieces', array( 'dining-tables' => null, 'centerpieces-decoratives' => 'Centerpieces', 'restaurant-bar' => 'Restaurant & Bar accessories' ) ),
	'fine-arts'                  => array( 'pair', 'piece', 'pieces', array( 'wall-lights' => null, 'wallcoverings' => null, 'sculptures-fine-arts' => 'Sculptures' ) ),
	'soft-accents'               => array( 'pair', 'piece', 'pieces', array( 'sofas' => null, 'lounge-chairs' => null, 'velvet-fabrics' => 'Velvets' ) ),
	'decoratives'                => array( 'pair', 'piece', 'pieces', array( 'lounge-tables' => null, 'wall-arts' => 'Wall Art', 'table-lamps' => null ) ),
	'objects'                    => array( 'pair', 'piece', 'pieces', array( 'decoratives' => null, 'fine-arts' => null, 'lighting' => null ) ),
);

/**
 * Sentence parts per kind: [ opener, first-link clause, more-links clause ].
 * %1$s = noun ("this table" / "these tables"), %2$s = first link,
 * %3$s = remaining links joined with "and".
 */
function bigtree_pairs_wording( $kind ) {
	$w = array(
		'pair'      => array(
			array( 'Looking for complementary pieces?', 'Pair %1$s with our %2$s', ', or explore %3$s.' ),
			array( 'Complete the space.', 'Pair %1$s with our %2$s', ', and discover %3$s.' ),
			array( 'Designing the full room?', 'Combine %1$s with our %2$s', ', or browse %3$s.' ),
		),
		'upholster' => array(
			array( 'Planning upholstery?', 'Specify %1$s on our %2$s', ', or finish the scheme with %3$s.' ),
			array( 'Ready to upholster?', 'Use %1$s on our %2$s', ', and complete it with %3$s.' ),
		),
		'dress'     => array(
			array( 'Dressing the windows?', 'Layer %1$s with our %2$s', ', and finish with %3$s.' ),
			array( 'Complete the window scheme.', 'Combine %1$s with our %2$s', ', or explore %3$s.' ),
		),
		'light'     => array(
			array( 'Lighting a complete scheme?', 'Pair %1$s with our %2$s', ', or explore %3$s.' ),
			array( 'Complete the space.', 'Set %1$s alongside our %2$s', ', and discover %3$s.' ),
		),
		'surface'   => array(
			array( 'Finishing the room?', 'Pair %1$s with our %2$s', ', or explore %3$s.' ),
			array( 'Build the full scheme.', 'Combine %1$s with our %2$s', ', and discover %3$s.' ),
		),
	);
	return isset( $w[ $kind ] ) ? $w[ $kind ] : $w['pair'];
}

/** The deepest product_cat of a product (most ancestors wins). */
function bigtree_pairs_deepest_cat( $product_id ) {
	$terms = get_the_terms( $product_id, 'product_cat' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return null;
	}
	$best = null;
	$depth = -1;
	foreach ( $terms as $t ) {
		$d = count( get_ancestors( $t->term_id, 'product_cat', 'taxonomy' ) );
		if ( $d > $depth ) {
			$best  = $t;
			$depth = $d;
		}
	}
	return $best;
}

/** Most common deepest category among a collection's products, cached a day. */
function bigtree_pairs_collection_cat( $term ) {
	$key    = 'bt_pairs_coll_' . $term->term_id;
	$cat_id = get_transient( $key );
	if ( false === $cat_id ) {
		$ids    = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 60,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tax_query'      => array( array( 'taxonomy' => $term->taxonomy, 'terms' => $term->term_id ) ),
		) );
		$counts = array();
		foreach ( $ids as $pid ) {
			$c = bigtree_pairs_deepest_cat( $pid );
			if ( $c ) {
				$counts[ $c->term_id ] = ( isset( $counts[ $c->term_id ] ) ? $counts[ $c->term_id ] : 0 ) + 1;
			}
		}
		arsort( $counts );
		$cat_id = $counts ? (int) key( $counts ) : 0;
		set_transient( $key, $cat_id, DAY_IN_SECONDS );
	}
	return $cat_id ? get_term( $cat_id, 'product_cat' ) : null;
}

/** The product's own collection (deepest term), for a link to its collection page. */
function bigtree_pairs_product_collection( $product_id ) {
	if ( ! taxonomy_exists( 'collection' ) ) {
		return null;
	}
	$terms = get_the_terms( $product_id, 'collection' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return null;
	}
	$parents = wp_list_pluck( $terms, 'parent' );
	foreach ( $terms as $t ) {
		if ( ! in_array( $t->term_id, $parents, true ) ) {
			return $t; // a leaf: no other assigned term has it as parent
		}
	}
	return $terms[0];
}

add_shortcode( 'bigtree_pairs_well_with', function ( $atts ) {
	$atts = shortcode_atts( array( 'heading' => 'Pairs Well With' ), $atts, 'bigtree_pairs_well_with' );

	$cat        = null;
	$on_product = false;
	$object_id  = 0;
	$collection = null;

	if ( is_singular( 'product' ) ) {
		$object_id  = get_queried_object_id();
		$cat        = bigtree_pairs_deepest_cat( $object_id );
		$collection = bigtree_pairs_product_collection( $object_id );
		$on_product = true;
	} elseif ( is_tax( 'product_cat' ) ) {
		$cat       = get_queried_object();
		$object_id = $cat->term_id;
	} elseif ( is_tax( 'collection' ) ) {
		$term      = get_queried_object();
		$cat       = bigtree_pairs_collection_cat( $term );
		$object_id = $term->term_id;
	}
	if ( ! $cat ) {
		return '';
	}

	// The category and its parents, closest first; the first one with a rule wins.
	$chain = array_merge( array( $cat->term_id ), get_ancestors( $cat->term_id, 'product_cat', 'taxonomy' ) );
	$rule  = null;
	foreach ( $chain as $tid ) {
		$t = get_term( $tid, 'product_cat' );
		if ( $t && ! is_wp_error( $t ) && isset( BIGTREE_PAIRS[ $t->slug ] ) ) {
			$rule = BIGTREE_PAIRS[ $t->slug ];
			break;
		}
	}
	if ( ! $rule ) {
		return '';
	}
	list( $kind, $noun, $plural, $targets ) = $rule;

	$links = array();
	foreach ( $targets as $slug => $label ) {
		$t = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $t || in_array( $t->term_id, $chain, true ) ) {
			continue; // missing, or the page's own category or a parent of it
		}
		$url = get_term_link( $t );
		if ( is_wp_error( $url ) ) {
			continue;
		}
		$text    = null === $label ? html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) : $label;
		$links[] = sprintf( '<a class="bigtree-pairs__link" href="%s">%s</a>', esc_url( $url ), esc_html( $text ) );
	}
	if ( ! $links ) {
		return '';
	}

	// Pick a wording variant by page id, so each page is stable but pages differ.
	$variants = bigtree_pairs_wording( $kind );
	list( $opener, $first, $more ) = $variants[ crc32( (string) $object_id ) % count( $variants ) ];
	$subject  = $on_product ? 'this ' . $noun : 'these ' . $plural;
	$rest     = array_slice( $links, 1 );
	$rest_txt = count( $rest ) > 1 ? implode( ', ', array_slice( $rest, 0, -1 ) ) . ' and ' . end( $rest ) : implode( '', $rest );

	$sentence = $opener . ' ' . sprintf( $first, esc_html( $subject ), $links[0], $rest_txt );
	$sentence .= $rest ? sprintf( $more, '', '', $rest_txt ) : '.';

	$cta = '';
	if ( $collection ) {
		$url = get_term_link( $collection );
		if ( ! is_wp_error( $url ) ) {
			$name = html_entity_decode( $collection->name, ENT_QUOTES, 'UTF-8' );
			$cta  = sprintf(
				'<a class="bigtree-pairs__cta" href="%s">See the full %s collection<span class="bigtree-pairs__arrow" aria-hidden="true">&rarr;</span></a>',
				esc_url( $url ),
				esc_html( $name )
			);
		}
	}

	$out = bigtree_pairs_styles();
	$out .= '<nav class="bigtree-pairs" aria-label="' . esc_attr( $atts['heading'] ? $atts['heading'] : 'Pairs well with' ) . '">';
	$out .= '<span class="bigtree-pairs__eyebrow">Curated pairings</span>';
	if ( '' !== $atts['heading'] ) {
		$out .= '<h3 class="bigtree-pairs__title">' . esc_html( $atts['heading'] ) . '</h3>';
	}
	$out .= '<p class="bigtree-pairs__text">' . $sentence . '</p>' . $cta . '</nav>';
	return $out;
} );

/**
 * Styles, printed once per page with the first block. Colours, radius and
 * shadow follow the BigTree staff catalog theme (static/css/style.css).
 * Selectors use two classes so they win over Elementor's kit styles
 * (".elementor-kit-N a", ".elementor-kit-N h3") without !important.
 */
function bigtree_pairs_styles() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	return <<<'CSS'
<style id="bigtree-pairs-css">
.bigtree-pairs {
  --btp-brand: #562b45;
  --btp-brand-ink: #3d1e31;
  --btp-accent: #f4edf1;
  --btp-accent-line: #e4d3de;
  --btp-ink: #1d2430;
  --btp-ink-soft: #5b6472;
  --btp-line: #e4e7ec;
  --btp-radius: 12px;
  --btp-shadow: 0 1px 2px rgba(16,24,40,.06), 0 1px 3px rgba(16,24,40,.1);
  --btp-shadow-lg: 0 8px 24px rgba(16,24,40,.12);
  position: relative;
  box-sizing: border-box;
  margin: 2.5rem 0 1.5rem;
  padding: 1.75rem 2rem 1.75rem 2.25rem;
  background: linear-gradient(135deg, #ffffff 0%, #ffffff 55%, var(--btp-accent) 100%);
  border: 1px solid var(--btp-line);
  border-radius: var(--btp-radius);
  box-shadow: var(--btp-shadow);
  overflow: hidden;
  transition: box-shadow .2s ease, border-color .2s ease;
}
.bigtree-pairs:hover { box-shadow: var(--btp-shadow-lg); border-color: var(--btp-accent-line); }
.bigtree-pairs::before {
  content: "";
  position: absolute; inset: 0 auto 0 0; width: 4px;
  background: linear-gradient(180deg, var(--btp-brand) 0%, var(--btp-brand-ink) 100%);
}
.bigtree-pairs .bigtree-pairs__eyebrow {
  display: inline-block;
  margin: 0 0 .55rem;
  padding: .2rem .6rem;
  font-size: .7rem; font-weight: 700; line-height: 1.4;
  letter-spacing: .08em; text-transform: uppercase;
  color: var(--btp-brand-ink);
  background: var(--btp-accent);
  border: 1px solid var(--btp-accent-line);
  border-radius: 999px;
}
.bigtree-pairs .bigtree-pairs__title {
  margin: 0 0 .65rem;
  font-size: 1.4rem; font-weight: 700; line-height: 1.25; letter-spacing: -.01em;
  color: var(--btp-ink);
}
.bigtree-pairs .bigtree-pairs__text {
  margin: 0;
  max-width: 78ch;
  font-size: 1rem; line-height: 1.75;
  color: var(--btp-ink-soft);
}
.bigtree-pairs .bigtree-pairs__link {
  color: var(--btp-brand-ink);
  font-weight: 600;
  text-decoration: none;
  padding-bottom: 1px;
  background-image:
    linear-gradient(var(--btp-brand), var(--btp-brand)),
    linear-gradient(var(--btp-accent-line), var(--btp-accent-line));
  background-size: 0 2px, 100% 1px;
  background-position: 0 100%, 0 100%;
  background-repeat: no-repeat;
  transition: background-size .25s ease, color .2s ease;
}
.bigtree-pairs .bigtree-pairs__link:hover,
.bigtree-pairs .bigtree-pairs__link:focus-visible {
  color: var(--btp-brand);
  background-size: 100% 2px, 100% 1px;
  text-decoration: none;
}
.bigtree-pairs .bigtree-pairs__cta {
  display: inline-flex; align-items: center; gap: .45rem;
  margin-top: 1.1rem;
  padding: .6rem 1.1rem;
  font-size: .9rem; font-weight: 600; line-height: 1.2;
  color: var(--btp-brand-ink);
  background: #ffffff;
  border: 1px solid var(--btp-brand);
  border-radius: 8px;
  text-decoration: none;
  transition: background .15s ease, color .15s ease, box-shadow .15s ease;
}
.bigtree-pairs .bigtree-pairs__cta:hover,
.bigtree-pairs .bigtree-pairs__cta:focus-visible {
  color: #ffffff;
  background: var(--btp-brand);
  box-shadow: 0 4px 12px rgba(86,43,69,.25);
  text-decoration: none;
}
.bigtree-pairs .bigtree-pairs__arrow { display: inline-block; transition: transform .2s ease; }
.bigtree-pairs .bigtree-pairs__cta:hover .bigtree-pairs__arrow { transform: translateX(3px); }
.bigtree-pairs a:focus-visible { outline: 2px solid var(--btp-brand); outline-offset: 2px; border-radius: 3px; }
@media (max-width: 560px) {
  .bigtree-pairs { margin: 1.75rem 0 1rem; padding: 1.25rem 1.25rem 1.25rem 1.5rem; }
  .bigtree-pairs .bigtree-pairs__title { font-size: 1.15rem; }
  .bigtree-pairs .bigtree-pairs__text { font-size: .95rem; }
  .bigtree-pairs .bigtree-pairs__cta { display: flex; justify-content: center; }
}
@media (prefers-reduced-motion: reduce) {
  .bigtree-pairs, .bigtree-pairs * { transition: none !important; }
}
</style>
CSS;
}
