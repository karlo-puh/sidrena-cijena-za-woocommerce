<?php
/**
 * woocommerce_sale_flash: the theme's sale badge announces the same reduction as the price.
 *
 * Themes such as Flatsome print a "-X%" bubble computed from the regular price. The announced reduction is
 * computed from the lowest price in the 30 days before it (čl. 19 ZZP), as the struck-through price and the
 * plugin's −X % are. The bubble's number is replaced with the plugin's, and the badge is hidden when there is no
 * reduction against that low. Badges without a percentage ("Akcija!") are kept while there is a reduction.
 * Only where the plugin also renders the price (same display settings and guard), so badge and price agree.
 *
 * @package SidrenaCijena
 */

declare(strict_types=1);

namespace SidrenaCijena\Display;

use SidrenaCijena\Settings\Settings;
use WC_Product;

final class SaleFlashFilter {

	/** A tag, with quoted attribute values that may contain ">". */
	private const TAG = '<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';

	/** A number followed by a percent sign (also "&nbsp;%" and the entity forms). */
	private const PERCENT = '/\d+(?:[.,]\d+)?(?=(?:\s|\x{00A0}|&nbsp;|&#0*160;|&#x0*a0;)*(?:%|&#0*37;|&#x0*25;|&percnt;))/iu';

	public function __construct(
		private readonly Settings $settings,
		private readonly BadgeDataFactory $factory,
		private readonly RenderGuard $guard,
	) {}

	public function register(): void {
		add_filter( 'woocommerce_sale_flash', [ $this, 'filter' ], 100, 3 );
	}

	/**
	 * @param mixed $html    Sale badge HTML.
	 * @param mixed $post    Post (unused).
	 * @param mixed $product Product.
	 */
	public function filter( $html, $post, $product ): string {
		unset( $post );
		$html = (string) $html;
		if ( '' === trim( $html ) || ! $product instanceof WC_Product || ! $this->applies( $product ) ) {
			return $html;
		}
		if ( ! $this->guard->shouldRender( $product, $this->context( $product ) ) ) {
			return $html; // The plugin leaves this price alone (display off, admin, REST, e-mail): so the badge too.
		}
		$data    = $this->factory->forProduct( $product, BadgeContext::LOOP );
		$omnibus = $data?->omnibus;
		if ( null === $data || null === $omnibus ) {
			return $html; // Not on sale, or no 30-day low known yet: nothing to align with.
		}
		if ( ! $data->reducedFromLow() ) {
			return ''; // No reduction against the 30-day low (same test as the price row): no sale badge.
		}
		if ( null === $omnibus->percent ) {
			// A reduction under 1 %: a text badge may stay, a number would have to say "0".
			return self::hasPercent( $html ) ? '' : $html;
		}
		return self::replacePercent( $html, $omnibus->percent );
	}

	/** Replace the first "N%" / "N %" in the badge's text (never inside tag attributes). */
	public static function replacePercent( string $html, int $percent ): string {
		$done  = false;
		$parts = preg_split( '/(' . self::TAG . ')/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $html;
		}
		foreach ( $parts as $i => $part ) {
			if ( $done || '' === $part || '<' === $part[0] ) {
				continue;
			}
			$replaced = preg_replace( self::PERCENT, (string) $percent, $part, 1, $count );
			if ( null !== $replaced && $count > 0 ) {
				$parts[ $i ] = $replaced;
				$done        = true;
			}
		}
		return implode( '', $parts );
	}

	/** Whether the badge's text (not its attributes) shows a percentage. */
	public static function hasPercent( string $html ): bool {
		$text = preg_replace( '/' . self::TAG . '/', ' ', $html );
		return is_string( $text ) && 1 === preg_match( self::PERCENT, $text );
	}

	private function applies( WC_Product $product ): bool {
		return ! in_array( $product->get_type(), [ 'variable', 'grouped' ], true )
			&& (bool) $this->settings->get( 'display.omnibus', true )
			&& (bool) $this->settings->get( 'display.omnibus_replace_del', true );
	}

	/** Product page for the queried product, otherwise a product list (as PriceHtmlFilter decides). */
	private function context( WC_Product $product ): string {
		if ( function_exists( 'is_product' ) && is_product() && get_queried_object_id() === $product->get_id() ) {
			return BadgeContext::SINGLE;
		}
		return BadgeContext::LOOP;
	}
}
