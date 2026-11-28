<?php
/**
 * Activation routine.
 *
 * @package SidrenaCijena
 */

declare(strict_types=1);

namespace SidrenaCijena\Lifecycle;

use SidrenaCijena\History\Schema;
use SidrenaCijena\Settings\Defaults;
use SidrenaCijena\Settings\Sanitizer;
use SidrenaCijena\Settings\Settings;

final class Activator {

	public static function activate(): void {
		Schema::install();
		// Ensure a complete, sanitized settings array (generates the external cron key).
		$stored = get_option( Settings::OPTION, [] );
		// Over the defaults first: a setting added in a newer version is missing from the stored array, and the
		// sanitizer would read a missing boolean as an unticked checkbox (false) instead of its default.
		$merged = Settings::mergeDeep( Defaults::all(), is_array( $stored ) ? $stored : [] );
		update_option( Settings::OPTION, ( new Sanitizer() )->sanitize( $merged ), true );
		update_option( 'scwc_plugin_version', SCWC_VERSION );
		update_option( 'scwc_flush_rewrite', 1 );
		\SidrenaCijena\Plugin::instance()->onActivate();
		do_action( 'scwc_activated' );
	}
}
