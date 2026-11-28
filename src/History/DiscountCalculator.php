<?php
/**
 * Discount percentage from a reference price (floored, never overstated).
 *
 * @package SidrenaCijena
 */

declare(strict_types=1);

namespace SidrenaCijena\History;

final class DiscountCalculator {

	public static function percent( float $reference, float $current ): ?int {
		if ( $reference <= 0 || $current >= $reference || ! is_finite( $reference ) || ! is_finite( $current ) ) {
			return null;
		}
		// A tiny tolerance before flooring: in binary floats 49.00 → 44.10 is 9.99999…%, which must stay 10, not 9.
		// Real fractions (9.995 % for 19.91 → 17.92) are far above it and still round down. Any number of decimals.
		$percent = (int) floor( ( $reference - $current ) / $reference * 100 + 1e-9 );
		return $percent >= 1 ? $percent : null;
	}
}
