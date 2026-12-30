<?php

declare(strict_types=1);

namespace Tests\Wpml;

use Tests\Support\Wpml\WpmlContract;

/**
 * Real WPML's side of the contract.
 */
class RealWpmlContractTest extends WpmlTestCase {

	use WpmlContract;

	protected function contractPair(): array {
		return $this->createTranslated( 'page', array( 'cs' => 'Obsah', 'en' => 'Content' ) );
	}

	protected function contractSingle(): int {
		return $this->createTranslated( 'page', array( 'cs' => 'Obsah' ) )['cs'];
	}
}
