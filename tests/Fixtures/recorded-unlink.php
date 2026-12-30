<?php

declare(strict_types=1);

namespace Tests\Unit\Resizer;

/**
 * Shadows the global function for every unqualified call in this namespace, so
 * a teardown that aims at the wrong directory is recorded and deletes nothing.
 */
function unlink( string $file ): bool {
	$GLOBALS['timber_kit_recorded_unlinks'][] = $file;

	return true;
}
