<?php
declare(strict_types=1);

namespace SidrenaCijena\Tests\Unit\Display;

use SidrenaCijena\Display\BadgeDataFactory;
use SidrenaCijena\Display\PriceFormatter;
use SidrenaCijena\Display\RenderGuard;
use SidrenaCijena\Display\RequestContext;
use SidrenaCijena\Display\SaleFlashFilter;
use SidrenaCijena\Product\BarcodeResolver;
use SidrenaCijena\Product\BrandResolver;
use SidrenaCijena\Product\ProductAdapter;
use SidrenaCijena\Reference\CategoryOverrideResolver;
use SidrenaCijena\Reference\ReferenceDateResolver;
use SidrenaCijena\Reference\ReferencePriceRegistry;
use SidrenaCijena\Reference\ReferencePriceRepository;
use SidrenaCijena\Settings\Defaults;
use SidrenaCijena\Settings\Settings;
use SidrenaCijena\Tests\TestCase;

final class SaleFlashFilterTest extends TestCase {
	private const FLATSOME = '<div class="callout badge badge-circle"><div class="badge-inner secondary on-sale"><span class="onsale">-10%</span></div></div>';

	protected function setUp(): void {
		parent::setUp();
		\Brain\Monkey\Functions\when( 'get_post_meta' )->alias( function ( int $id, string $key = '', bool $single = false ) {
			$p = \WC_Product::$registry[ $id ] ?? null;
			if ( ! $p ) {
				return $single ? '' : [];
			}
			return '' === $key ? $p->all_meta() : $p->get_meta( $key );
		} );
	}

	private function filter( ?Settings $settings = null, ?RequestContext $ctx = null ): SaleFlashFilter {
		$settings = $settings ?? new Settings( Defaults::all() );
		$factory  = new BadgeDataFactory(
			$settings,
			ReferencePriceRegistry::fromSettings( $settings ),
			new ProductAdapter( new BrandResolver(), new BarcodeResolver() ),
			new ReferencePriceRepository( new ReferenceDateResolver( new CategoryOverrideResolver( fn() => [] ) ) ),
			new PriceFormatter(),
			fn( int $id ) => \wc_get_product( $id ) ?: null,
		);
		return new SaleFlashFilter( $settings, $factory, new RenderGuard( $settings, fn() => $ctx ?? new RequestContext( null, false, false ) ) );
	}

	public function test_theme_percentage_follows_the_30_day_low(): void {
		// Regular 19.91, sale 17.92: the theme rounds to 10 %, the 30-day low (19.91) gives 9 % (rounded down).
		$p = $this->product( [ 'id' => 1, 'regular_price' => '19.91', 'sale_price' => '17.92', 'meta' => [ '_scwc_omnibus_ref_price' => '19.91' ] ] );
		self::assertSame( str_replace( '-10%', '-9%', self::FLATSOME ), $this->filter()->filter( self::FLATSOME, null, $p ) );
		// A lower 30-day low (an earlier promotion) gives a smaller reduction than the regular price would.
		$q = $this->product( [ 'id' => 2, 'regular_price' => '100', 'sale_price' => '60', 'meta' => [ '_scwc_omnibus_ref_price' => '80' ] ] );
		self::assertStringContainsString( '<span class="onsale">-25%</span>', $this->filter()->filter( str_replace( '-10%', '-40%', self::FLATSOME ), null, $q ) );
	}

	public function test_badge_hidden_without_a_real_reduction(): void {
		$p = $this->product( [ 'id' => 1, 'regular_price' => '100', 'sale_price' => '90', 'meta' => [ '_scwc_omnibus_ref_price' => '90' ] ] );
		self::assertSame( '', $this->filter()->filter( self::FLATSOME, null, $p ) );
		self::assertSame( '', $this->filter()->filter( '<span class="onsale">Akcija!</span>', null, $p ), 'no reduction to announce, with or without a number' );
		$sub = $this->product( [ 'id' => 2, 'regular_price' => '0.10', 'sale_price' => '0.099', 'meta' => [ '_scwc_omnibus_ref_price' => '0.10' ] ] );
		self::assertSame( '', $this->filter()->filter( self::FLATSOME, null, $sub ), 'shown as 0.10 → 0.10: no reduction' );
	}

	public function test_left_alone_when_nothing_is_known_or_setting_is_off(): void {
		$noLow = $this->product( [ 'id' => 1, 'regular_price' => '100', 'sale_price' => '50' ] );
		self::assertSame( self::FLATSOME, $this->filter()->filter( self::FLATSOME, null, $noLow ), 'no 30-day low stored yet' );
		$p = $this->product( [ 'id' => 2, 'regular_price' => '100', 'sale_price' => '50', 'meta' => [ '_scwc_omnibus_ref_price' => '80' ] ] );
		self::assertSame( '<span class="onsale">Akcija!</span>', $this->filter()->filter( '<span class="onsale">Akcija!</span>', null, $p ), 'text badge kept' );
		self::assertSame( self::FLATSOME, $this->filter( ( new Settings( Defaults::all() ) )->with( 'display.omnibus_replace_del', false ) )->filter( self::FLATSOME, null, $p ) );
		self::assertSame( self::FLATSOME, $this->filter( ( new Settings( Defaults::all() ) )->with( 'display.omnibus', false ) )->filter( self::FLATSOME, null, $p ) );
		self::assertSame( self::FLATSOME, $this->filter( null, new RequestContext( null, true, false ) )->filter( self::FLATSOME, null, $p ), 'admin screens' );
		self::assertSame( self::FLATSOME, $this->filter()->filter( self::FLATSOME, null, $this->product( [ 'id' => 3, 'type' => 'variable' ] ) ) );
		self::assertSame( self::FLATSOME, $this->filter()->filter( self::FLATSOME, null, null ) );
		$loopOff = ( new Settings( Defaults::all() ) )->with( 'display.loop', false );
		self::assertSame( self::FLATSOME, $this->filter( $loopOff )->filter( self::FLATSOME, null, $p ), 'price left as WooCommerce shows it: badge too' );
	}

	public function test_reduction_under_one_percent_keeps_a_text_badge_only(): void {
		$p = $this->product( [ 'id' => 1, 'regular_price' => '100', 'sale_price' => '99.50', 'meta' => [ '_scwc_omnibus_ref_price' => '100' ] ] );
		self::assertSame( '<span class="onsale">Akcija!</span>', $this->filter()->filter( '<span class="onsale">Akcija!</span>', null, $p ) );
		self::assertSame( '', $this->filter()->filter( self::FLATSOME, null, $p ), 'a number would have to say 0 %' );
	}

	public function test_theme_formats_and_attributes(): void {
		self::assertSame( '<span class="onsale">-25&nbsp;%</span>', SaleFlashFilter::replacePercent( '<span class="onsale">-40&nbsp;%</span>', 25 ) );
		self::assertSame( '<span title="Was > 40%" class="onsale">-25%</span>', SaleFlashFilter::replacePercent( '<span title="Was > 40%" class="onsale">-40%</span>', 25 ), 'attribute with ">" untouched, text replaced' );
		self::assertTrue( SaleFlashFilter::hasPercent( '<span>-40&nbsp;%</span>' ) );
		self::assertFalse( SaleFlashFilter::hasPercent( '<span title="40%">Akcija!</span>' ) );
	}

	public function test_only_the_badge_text_is_changed(): void {
		self::assertSame( '<span style="width:100%" class="onsale">−37 %</span>', SaleFlashFilter::replacePercent( '<span style="width:100%" class="onsale">−40 %</span>', 37 ) );
		self::assertSame( '<span>Sniženo 12&#37;</span>', SaleFlashFilter::replacePercent( '<span>Sniženo 15,5&#37;</span>', 12 ) );
		self::assertSame( '<span>Akcija!</span>', SaleFlashFilter::replacePercent( '<span>Akcija!</span>', 12 ) );
		self::assertSame( '<b>-9%</b> <i>2 za 1%</i>', SaleFlashFilter::replacePercent( '<b>-10%</b> <i>2 za 1%</i>', 9 ), 'first number only' );
	}
}
