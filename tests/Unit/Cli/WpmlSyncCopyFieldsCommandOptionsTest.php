<?php

declare(strict_types=1);

namespace Tests\Unit\Cli;

use Parisek\TimberKit\Cli\WpmlSyncCopyFieldsCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A wrong reading of the arguments writes to the whole site.
 */
class WpmlSyncCopyFieldsCommandOptionsTest extends TestCase {

	/**
	 * @return iterable<string, array{array<string, string|bool>, bool, int|null, list<string>|null}>
	 */
	public static function valid(): iterable {
		yield 'report on everything' => array( array(), false, null, null );
		yield '--no-apply' => array( array( 'apply' => false ), false, null, null );
		yield '--dry-run' => array( array( 'dry-run' => true ), false, null, null );
		yield 'one post' => array( array( 'apply' => true, 'post' => '1651' ), true, 1651, null );
		yield 'post types' => array( array( 'apply' => true, 'post_type' => 'flat, page,' ), true, null, array( 'flat', 'page' ) );
		yield 'everything' => array( array( 'apply' => true, 'all' => true ), true, null, null );
	}

	/**
	 * @param array<string, string|bool> $args
	 * @param list<string>|null          $post_types
	 */
	#[DataProvider( 'valid' )]
	public function test_valid( array $args, bool $apply, ?int $post, ?array $post_types ): void {
		$this->assertSame(
			array( 'apply' => $apply, 'post' => $post, 'post_types' => $post_types ),
			WpmlSyncCopyFieldsCommand::options( $args )
		);
	}

	/**
	 * @return iterable<string, array{array<string, string|bool>}>
	 */
	public static function invalid(): iterable {
		// WP-CLI drops `--post` without a value, so this is what the command sees.
		yield '--apply --post without a value' => array( array( 'apply' => true ) );
		yield '--apply --no-all' => array( array( 'apply' => true, 'all' => false ) );
		yield '--apply=false' => array( array( 'apply' => 'false', 'all' => true ) );
		yield '--apply --dry-run' => array( array( 'apply' => true, 'dry-run' => true, 'all' => true ) );
		yield 'post with text' => array( array( 'post' => '123abc' ) );
		yield 'post zero' => array( array( 'post' => '0' ) );
		yield 'empty post' => array( array( 'post' => '' ) );
		yield '--no-post' => array( array( 'post' => false ) );
		yield 'empty post type' => array( array( 'post_type' => ' , ' ) );
		yield 'two scopes' => array( array( 'post' => '1', 'post_type' => 'flat' ) );
	}

	/**
	 * @param array<string, string|bool> $args
	 */
	#[DataProvider( 'invalid' )]
	public function test_invalid( array $args ): void {
		$this->expectException( \InvalidArgumentException::class );

		WpmlSyncCopyFieldsCommand::options( $args );
	}
}
