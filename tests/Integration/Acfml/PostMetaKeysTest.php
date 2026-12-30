<?php

declare(strict_types=1);

namespace Tests\Integration\Acfml;

use Parisek\TimberKit\Acfml\PostMetaKeys;
use Tests\Integration\IntegrationTestCase;

final class PostMetaKeysTest extends IntegrationTestCase {

	/** The meta_key collation ignores case; a WPML dictionary lookup does not. */
	public function test_returns_every_spelling_of_a_key(): void {
		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, 'rows_900_image', '1' );
		add_post_meta( $post_id, 'Rows_900_image', '1' );

		$existing = PostMetaKeys::existing( [ 'rows_900_image', 'Rows_900_image', 'rows_901_image' ] );
		sort( $existing );

		$this->assertSame( [ 'Rows_900_image', 'rows_900_image' ], $existing );
	}
}
