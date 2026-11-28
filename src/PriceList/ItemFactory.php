<?php
/**
 * Turns product snapshots into price-list rows (or drops them).
 *
 * @package SidrenaCijena
 */

declare(strict_types=1);

namespace SidrenaCijena\PriceList;

use SidrenaCijena\Product\ProductSnapshot;
use SidrenaCijena\Product\ServiceRule;
use SidrenaCijena\Product\UnitPrice;
use SidrenaCijena\Reference\ReferencePriceRegistry;
use SidrenaCijena\Reference\ReferencePriceRepository;
use SidrenaCijena\Settings\Settings;
use WC_Product;

class ItemFactory {

	public function __construct(
		private readonly Settings $settings,
		private readonly ReferencePriceRegistry $registry,
		private readonly ReferencePriceRepository $references,
		private readonly ServiceRule $serviceRule,
	) {}

	/**
	 * @param WC_Product           $product  Product (needed for tax conversion).
	 * @param ProductSnapshot      $snapshot Snapshot of $product.
	 * @param ProductSnapshot|null $parent   Parent snapshot for variations.
	 * @return Item|ServiceItem|null Null when the product is not listed.
	 */
	/**
	 * @return Item|ServiceItem|null Null when the product is not listed.
	 */
	public function make( WC_Product $product, ProductSnapshot $snapshot, ?ProductSnapshot $parent ) {
		if ( ! $this->isListed( $snapshot ) ) {
			return null;
		}
		$price = $this->toDisplay( $product, $snapshot->active );
		$base  = $this->basePrice( $product, $snapshot, $parent );
		$name  = self::plainName( $snapshot->name );

		if ( $this->serviceRule->isService( $snapshot ) ) {
			$item = new ServiceItem( $snapshot->id, $name, $price, $snapshot->isOnSale, $base );
		} else {
			// One barcode field in WooCommerce: a GTIN-shaped number is the EAN, anything else the shop's own barcode.
			$isEan = 1 === preg_match( '/^(?:\d{8}|\d{12,14})$/', $snapshot->barcode );
			$item  = new Item(
				$snapshot->id,
				$name,
				'' !== $snapshot->sku ? $snapshot->sku : (string) $snapshot->id,
				$snapshot->brand,
				$snapshot->unitQuantity,
				$snapshot->unit,
				$price,
				$snapshot->isOnSale,
				UnitPrice::compute( $price, $snapshot->unitQuantity ),
				$isEan ? '' : $snapshot->barcode,
				$isEan ? $snapshot->barcode : '',
				$base,
			);
		}

		$item = apply_filters( 'scwc_price_list_item', $item, $snapshot );
		return ( $item instanceof Item || $item instanceof ServiceItem ) ? $item : null;
	}

	/**
	 * Product names are stored as HTML (e.g. "A &amp; B", "<em>Title</em>"); the list is plain text.
	 * Only real tags are removed (a tag name starts with a letter; quoted attribute values may contain ">"), so
	 * "x<3" or "A < B" keep their text; a tag becomes a space so "Svezak 1<br>Dio 2" keeps two words. Entities are
	 * decoded once, as a browser shows them. HTML comments are dropped (never shown on the page). Invalid UTF-8
	 * bytes are replaced (the list is UTF-8). If only markup was left, the stored name is used as it is.
	 */
	public static function plainName( string $name ): string {
		$name = function_exists( 'mb_scrub' ) ? mb_scrub( $name, 'UTF-8' ) : self::scrubUtf8( $name );
		// One left-to-right pass over comments and tags, so "<!--" inside a quoted attribute stays part of its tag.
		$text = preg_replace_callback(
			'#<!--.*?-->|</?[a-zA-Z](?:[^<>"\']|"[^"]*"|\'[^\']*\')*>#su',
			static fn( array $m ): string => str_starts_with( $m[0], '<!--' ) ? '' : ' ',
			$name
		);
		$text = html_entity_decode( is_string( $text ) ? $text : strip_tags( $name ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		$text = is_string( $text ) ? trim( $text ) : '';
		return '' !== $text ? $text : trim( $name );
	}

	/** Every byte that is not part of a valid UTF-8 character becomes "?" (mb_scrub() without mbstring). */
	public static function scrubUtf8( string $s ): string {
		if ( 1 === preg_match( '//u', $s ) ) {
			return $s;
		}
		$valid = '[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}'
			. '|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';
		$out   = preg_replace_callback( '/(' . $valid . ')|./s', static fn( array $m ): string => $m[1] ?? '?', $s );
		return is_string( $out ) ? $out : (string) preg_replace( '/[\x80-\xFF]/', '?', $s );
	}

	/** Retail prices in the public list always include tax (maloprodajna cijena). */
	public function toDisplay( WC_Product $product, string $amount ): float {
		return round( (float) wc_get_price_including_tax( $product, [ 'price' => $amount ] ), 2 );
	}

	private function isListed( ProductSnapshot $s ): bool {
		if ( $s->excludeFromPriceList || $s->priceOnRequest || $s->isContainer() ) {
			return false;
		}
		if ( '' === $s->active || ! is_numeric( $s->active ) ) {
			return false;
		}
		if ( 'publish' !== $s->status ) {
			return false;
		}
		if ( ! $s->visible && ! (bool) $this->settings->get( 'price_list.include_hidden', false ) ) {
			return false;
		}
		if ( 'outofstock' === $s->stockStatus && ! (bool) $this->settings->get( 'price_list.include_out_of_stock', true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * @return array<string,array{amount:?float,date:?string}>
	 */
	/** The primary base price (bazna cijena); the optional second type is not part of the legal list. */
	private function basePrice( WC_Product $product, ProductSnapshot $snapshot, ?ProductSnapshot $parent ): ?float {
		$inherit = (bool) $this->settings->get( 'reference_prices.variation_inherit_parent', false );
		$ref     = $this->references->get( $this->registry->primary(), $snapshot, $parent, $inherit );
		return $ref->isPresent() ? $this->toDisplay( $product, (string) $ref->amount ) : null;
	}
}
