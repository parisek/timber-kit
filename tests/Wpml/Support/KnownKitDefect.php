<?php

declare(strict_types=1);

namespace Tests\Wpml\Support;

use PHPUnit\Framework\ExpectationFailedException;

/**
 * An assertion the kit does not meet yet. The test stays incomplete until the
 * kit is fixed, and fails when the assertion starts to hold, so the marker
 * cannot outlive the defect.
 */
trait KnownKitDefect {

	/**
	 * @param list<string> $profiles Profiles that show the defect. On the others the assertion must hold.
	 */
	private function knownKitDefect( string $defect, array $profiles, callable $assertion ): void {
		if ( ! in_array( PluginCopy::fromEnvironment()->profile(), $profiles, true ) ) {
			$assertion();
			return;
		}

		try {
			$assertion();
		} catch ( ExpectationFailedException ) {
			self::markTestIncomplete( 'Kit defect: ' . $defect );
		}

		self::fail( 'Fixed? Remove the marker: ' . $defect );
	}
}
