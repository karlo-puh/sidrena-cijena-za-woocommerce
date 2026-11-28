<?php
declare(strict_types=1);

namespace SidrenaCijena\Tests\Unit\Product;

use SidrenaCijena\Product\BarcodeResolver;
use SidrenaCijena\Tests\TestCase;

final class BarcodeResolverTest extends TestCase {

	/** @return array<string,array{0:string,1:string}> */
	public static function skus(): array {
		return [
			'ISBN-13'               => [ '9783038215738', '9783038215738' ],
			'ISBN-13 with hyphens'  => [ '978-0471306825', '9780471306825' ],
			'ISBN-13 printed'       => [ '978-3-03821-573-8', '9783038215738' ],
			'with spaces and nbsp'  => [ " 978 3038215738\u{00A0}", '9783038215738' ],
			'EAN-13 bad check'      => [ '3850001234567', '' ],
			'EAN-13 valid'          => [ '3858881234567', '3858881234567' ],
			'EAN-8 not from a SKU'  => [ '96385074', '' ],
			'8-digit shop code'     => [ '11004455', '' ],
			'UPC-12'                => [ '036000291452', '036000291452' ],
			'GTIN-14'               => [ '10614141000415', '10614141000415' ],
			'bad check digit'       => [ '9783038215739', '' ],
			'ISBN-10'               => [ '0471306827', '' ],
			'shop code'             => [ '2006020-7', '' ],
			'short number'          => [ '3000095', '' ],
			'letters'               => [ 'ABC-001', '' ],
			'empty'                 => [ '', '' ],
		];
	}

	/** @dataProvider skus */
	public function test_gtin_from_sku( string $sku, string $expected ): void {
		self::assertSame( $expected, BarcodeResolver::gtinFromSku( $sku ) );
	}

	public function test_check_digit_for_every_gtin_length(): void {
		self::assertTrue( BarcodeResolver::isValidGtin( '96385074' ) );
		self::assertTrue( BarcodeResolver::isValidGtin( '11004455' ), 'a shop code can pass by chance – why EAN-8 is not taken from SKUs' );
		self::assertTrue( BarcodeResolver::isValidGtin( '036000291452' ) );
		self::assertTrue( BarcodeResolver::isValidGtin( '9780471306825' ) );
		self::assertTrue( BarcodeResolver::isValidGtin( '10614141000415' ) );
		self::assertFalse( BarcodeResolver::isValidGtin( '10614141000416' ) );
		self::assertFalse( BarcodeResolver::isValidGtin( '978047130682' ) );
	}

	public function test_sku_used_only_when_enabled_and_nothing_else_is_set(): void {
		$p = $this->product( [ 'id' => 1, 'sku' => '978-0471306825' ] );
		self::assertSame( '', ( new BarcodeResolver() )->resolve( $p ), 'off by default' );
		self::assertSame( '9780471306825', ( new BarcodeResolver( true ) )->resolve( $p ) );
		$withGtin = $this->product( [ 'id' => 2, 'sku' => '9783038215738', 'global_unique_id' => '3858881234562' ] );
		self::assertSame( '3858881234562', ( new BarcodeResolver( true ) )->resolve( $withGtin ), 'the product\'s own barcode wins' );
		$code = $this->product( [ 'id' => 3, 'sku' => 'ABC-001' ] );
		self::assertSame( '', ( new BarcodeResolver( true ) )->resolve( $code ) );
	}

	public function test_a_barcode_plugin_on_the_filter_comes_before_the_sku(): void {
		\Brain\Monkey\Filters\expectApplied( 'scwc_product_barcode' )->andReturn( '3858881234567' );
		$p = $this->product( [ 'id' => 1, 'sku' => '9783038215738' ] );
		self::assertSame( '3858881234567', ( new BarcodeResolver( true ) )->resolve( $p ) );
	}
}
