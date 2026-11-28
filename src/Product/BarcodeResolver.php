<?php
/**
 * Resolves a product barcode: core GTIN (WC 9.2+), then common plugin meta keys, then (optionally) the SKU when it
 * is a valid GTIN – EAN-8, UPC-12, EAN-13 (incl. ISBN-13) or GTIN-14.
 *
 * @package SidrenaCijena
 */

declare(strict_types=1);

namespace SidrenaCijena\Product;

use WC_Product;

final class BarcodeResolver {

	/** @param bool $skuAsGtin Setting "Šifra kao barkod": use a GTIN-valid SKU when no barcode is set. */
	public function __construct( private readonly bool $skuAsGtin = false ) {}

	public function resolve( WC_Product $product ): string {
		$code = '';
		if ( self::coreGtinAvailable() ) {
			$code = trim( (string) $product->get_global_unique_id( 'edit' ) );
		}
		if ( '' === $code ) {
			/** @var string[] $keys */
			$keys = apply_filters( 'scwc_barcode_meta_keys', MetaKeys::BARCODE_FALLBACKS );
			foreach ( $keys as $key ) {
				$value = trim( (string) $product->get_meta( $key, true, 'edit' ) );
				if ( '' !== $value ) {
					$code = $value;
					break;
				}
			}
		}
		/** @var string $code */
		$code = apply_filters( 'scwc_product_barcode', $code, $product );
		// Last: a barcode plugin hooked on the filter above has its say before the SKU is used.
		if ( '' === trim( (string) $code ) && $this->skuAsGtin ) {
			$code = self::gtinFromSku( (string) $product->get_sku( 'edit' ) );
		}
		return (string) $code;
	}

	/**
	 * The SKU as a GTIN when it is one: spaces and hyphens (as printed in ISBNs) are dropped, then 12, 13 or 14
	 * digits with a valid check digit must remain (UPC-12, EAN-13 incl. ISBN-13/ISSN, GTIN-14). Not EAN-8: one in
	 * ten 8-digit shop codes passes the check digit by chance. Anything else (shop codes, ISBN-10) gives ''.
	 */
	public static function gtinFromSku( string $sku ): string {
		$digits = preg_replace( '/[\s\x{00A0}\x{2010}-\x{2015}\-]+/u', '', $sku );
		return is_string( $digits ) && strlen( $digits ) >= 12 && self::isValidGtin( $digits ) ? $digits : '';
	}

	/** GS1 check digit for GTIN-8/12/13/14. */
	public static function isValidGtin( string $code ): bool {
		if ( 1 !== preg_match( '/^(?:\d{8}|\d{12,14})$/', $code ) ) {
			return false;
		}
		$last   = strlen( $code ) - 1;
		$sum    = 0;
		$weight = 3;
		for ( $i = $last - 1; $i >= 0; $i-- ) {
			$sum   += (int) $code[ $i ] * $weight;
			$weight = 3 === $weight ? 1 : 3;
		}
		return ( 10 - $sum % 10 ) % 10 === (int) $code[ $last ];
	}

	/** Core GTIN/EAN field exists since WooCommerce 9.2. */
	public static function coreGtinAvailable(): bool {
		return defined( 'WC_VERSION' ) && version_compare( (string) constant( 'WC_VERSION' ), '9.2', '>=' );
	}
}
