<?php
declare(strict_types=1);

namespace SidrenaCijena\Tests\Unit\History;

use SidrenaCijena\History\DiscountCalculator;
use SidrenaCijena\Tests\TestCase;

final class DiscountCalculatorTest extends TestCase {
	public function test_percent_is_floored_so_it_never_overstates(): void {
		self::assertSame( 23, DiscountCalculator::percent( 12.99, 10.0 ) ); // 23.01%
		self::assertSame( 33, DiscountCalculator::percent( 30.0, 20.0 ) );  // 33.33%
		self::assertSame( 50, DiscountCalculator::percent( 40.0, 20.0 ) );
		self::assertSame( 9, DiscountCalculator::percent( 19.91, 17.92 ) ); // 9.995%
	}

	public function test_exact_percentages_are_not_lost_to_float_rounding(): void {
		self::assertSame( 10, DiscountCalculator::percent( 49.0, 44.10 ) );
		self::assertSame( 15, DiscountCalculator::percent( 145.0, 123.25 ) );
		self::assertSame( 30, DiscountCalculator::percent( 34.30, 24.01 ) );
		self::assertSame( 20, DiscountCalculator::percent( 0.35, 0.28 ) );
	}

	public function test_any_number_of_decimals_and_large_amounts(): void {
		self::assertSame( 1, DiscountCalculator::percent( 0.099, 0.098 ) );   // 1.01%, three decimals.
		self::assertSame( 40, DiscountCalculator::percent( 1000000.0, 600000.0 ) );
		self::assertContains( DiscountCalculator::percent( 950000000000000.0, 1000.0 ), [ 99, 100 ], 'no overflow' );
		self::assertNull( DiscountCalculator::percent( INF, 10.0 ) );
	}

	public function test_null_when_no_real_discount(): void {
		self::assertNull( DiscountCalculator::percent( 10.0, 10.0 ) );
		self::assertNull( DiscountCalculator::percent( 10.0, 12.0 ) );
		self::assertNull( DiscountCalculator::percent( 0.0, 5.0 ) );
		self::assertNull( DiscountCalculator::percent( 10.0, 9.95 ), 'less than 1% floors to 0 → null' );
	}
}
