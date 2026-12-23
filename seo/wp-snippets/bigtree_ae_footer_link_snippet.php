<?php
/**
 * BigTree – footer link to bigtree.ae
 *
 * Install on BOTH sites (bigtree-group.com and shop.bigtree-group.com):
 * WP Admin > Snippets > Add New, paste everything below the "<?php" line,
 * set "Run snippet everywhere", Save and Activate. Then in Elementor >
 * Templates > Theme Builder > Footer, add a Shortcode widget with:
 *
 *   [bigtree_ae_link]
 *
 * Output: "BigTree UAE: Commercial Furniture & Interior Products" linking to
 * https://bigtree.ae/. The anchor is the brand name plus what the site offers
 * (matching bigtree.ae's own title). A sitewide footer link with a natural,
 * branded anchor is fine for Google; repeating exact-match keywords on every
 * page is what its link-spam rules target, so keep the text branded.
 *
 * Attributes (all optional):
 *   label="Visit our UAE site"   small text before the link ("" = none)
 *   text="BigTree UAE"           the brand part of the link
 *   tagline="Commercial Furniture & Interior Products"   ("" = none)
 *   url="https://bigtree.ae/"
 *   align="left|center|right"    default: inherit from the widget
 *   newtab="no"                  "yes" opens in a new tab
 */

add_shortcode( 'bigtree_ae_link', function ( $atts ) {
	$atts = shortcode_atts(
		array(
			'label'   => 'Visit our UAE site',
			'text'    => 'BigTree UAE',
			'tagline' => 'Commercial Furniture & Interior Products',
			'url'     => 'https://bigtree.ae/',
			'align'   => '',
			'newtab'  => 'no',
		),
		$atts,
		'bigtree_ae_link'
	);

	$url = esc_url( $atts['url'] );
	if ( ! $url ) {
		return '';
	}

	$style  = in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? ' style="text-align:' . $atts['align'] . '"' : '';
	$target = 'yes' === strtolower( $atts['newtab'] ) ? ' target="_blank" rel="noopener"' : '';

	$anchor = '<span class="bigtree-ae__brand">' . esc_html( $atts['text'] ) . '</span>';
	if ( '' !== $atts['tagline'] ) {
		$anchor .= '<span class="bigtree-ae__tagline">: ' . esc_html( $atts['tagline'] ) . '</span>';
	}

	$out  = bigtree_ae_link_styles();
	$out .= '<p class="bigtree-ae"' . $style . '>';
	if ( '' !== $atts['label'] ) {
		$out .= '<span class="bigtree-ae__label">' . esc_html( $atts['label'] ) . '</span> ';
	}
	$out .= '<a class="bigtree-ae__link" href="' . $url . '"' . $target . ' hreflang="en-AE">' . $anchor;
	$out .= '<span class="bigtree-ae__arrow" aria-hidden="true">&nbsp;&rarr;</span></a></p>';
	return $out;
} );

/**
 * Styles, printed once. They match the footer menu links (Elementor footer
 * template, nav-menu widget): Inter 14px / 1.5em, letter-spacing -0.8px, in the
 * kit's global Primary colour (#532A44 on bigtree-group.com). The colour comes
 * from --e-global-color-primary, so each site uses its own Primary colour.
 */
function bigtree_ae_link_styles() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	return <<<'CSS'
<style id="bigtree-ae-css">
.bigtree-ae {
  --bt-ae-link: var(--e-global-color-primary, #532A44);
  margin: 0;
  font-family: "Inter", sans-serif;
  font-size: 14px; font-weight: 400; line-height: 1.5em;
  letter-spacing: -0.8px;
}
.bigtree-ae .bigtree-ae__label { opacity: .75; }
.bigtree-ae .bigtree-ae__link,
.bigtree-ae .bigtree-ae__link:visited,
.bigtree-ae .bigtree-ae__link:hover,
.bigtree-ae .bigtree-ae__link:focus { color: var(--bt-ae-link); }
.bigtree-ae .bigtree-ae__link {
  text-decoration: none;
  background-image: linear-gradient(currentColor, currentColor);
  background-size: 0 1px;
  background-position: 0 100%;
  background-repeat: no-repeat;
  transition: background-size .25s ease, opacity .2s ease;
}
.bigtree-ae .bigtree-ae__link:hover,
.bigtree-ae .bigtree-ae__link:focus-visible { background-size: 100% 1px; text-decoration: none; }
.bigtree-ae .bigtree-ae__link:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; border-radius: 2px; }
.bigtree-ae .bigtree-ae__brand { font-weight: 700; }
.bigtree-ae .bigtree-ae__arrow { display: inline-block; transition: transform .2s ease; }
.bigtree-ae .bigtree-ae__link:hover .bigtree-ae__arrow { transform: translateX(3px); }
@media (prefers-reduced-motion: reduce) {
  .bigtree-ae .bigtree-ae__link, .bigtree-ae .bigtree-ae__arrow { transition: none; }
}
</style>
CSS;
}
