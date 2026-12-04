<?php

declare(strict_types=1);

namespace Tests\Unit\Health\Check;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Acf\KeyRows;
use Parisek\TimberKit\Health\Check\AcfKeyRowsPresent;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Tests\Unit\Health\HealthTestCase;

class AcfKeyRowsPresentTest extends HealthTestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( 'esc_html' )->returnArg();
	}

	/**
	 * @param list<int>                            $candidates Candidate post ids, in id order.
	 * @param array<int, array<string, string>>    $missing    Post id => missing rows.
	 * @param array<int, string>                   $types      Post id => post type.
	 */
	private function rows( array $candidates, array $missing = [], array $types = [] ): KeyRows {
		return new class( $candidates, $missing, $types ) extends KeyRows {
			public int $queries = 0;

			public function __construct(
				private readonly array $candidates,
				private readonly array $missingRows,
				private readonly array $types,
			) {
			}

			public function candidatePostIds( array $post_types, int $after_id, int $limit ): array {
				++$this->queries;
				$after = array_values( array_filter( $this->candidates, static fn ( int $id ): bool => $id > $after_id ) );
				return array_slice( $after, 0, $limit );
			}

			public function missing( int $post_id ): array {
				return $this->missingRows[ $post_id ] ?? [];
			}

			public function postType( int $post_id ): string {
				return $this->types[ $post_id ] ?? 'post';
			}
		};
	}

	public function test_metadata(): void {
		$check = new AcfKeyRowsPresent( $this->rows( [] ) );

		$this->assertSame( 'acf_key_rows_present', $check->id() );
		$this->assertSame( 'timber-kit', $check->category() );
		$this->assertSame( HealthCheck::METHOD_CONFIG, $check->method() );
	}

	public function test_good_when_no_post_has_a_value_without_key_row(): void {
		$result = ( new AcfKeyRowsPresent( $this->rows( [] ) ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
	}

	public function test_good_says_what_it_checked_when_candidates_are_only_plugin_meta(): void {
		$result = ( new AcfKeyRowsPresent( $this->rows( [ 3, 4 ] ) ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertStringContainsString( '2', $result->summary() );
	}

	public function test_recommended_names_fields_counts_and_the_command(): void {
		$rows = $this->rows(
			[ 10, 11, 12 ],
			[
				10 => [ 'answer' => 'field_faq_answer' ],
				11 => [ 'answer' => 'field_faq_answer' ],
				12 => [ 'date' => 'field_review_date' ],
			],
			[ 10 => 'faq', 11 => 'faq', 12 => 'review' ]
		);

		$result = ( new AcfKeyRowsPresent( $rows ) )->run();

		$this->assertSame( Result::RECOMMENDED, $result->status() );
		$this->assertStringContainsString( 'faq/answer (2)', $result->summary() );
		$this->assertStringContainsString( 'review/date (1)', $result->summary() );
		$this->assertStringContainsString( '3', $result->summary() );
		$this->assertStringContainsString( 'wp timber-kit acf-key-rows', $result->summary() );
		$this->assertStringNotContainsString( 'first', $result->summary() );
	}

	public function test_scan_stops_at_the_limit_and_says_so(): void {
		$candidates = range( 1, 12 );
		$missing    = array_fill_keys( $candidates, [ 'answer' => 'field_faq_answer' ] );
		$rows       = $this->rows( $candidates, $missing );

		$result = ( new AcfKeyRowsPresent( $rows, 5, 2 ) )->run();

		$this->assertSame( Result::RECOMMENDED, $result->status() );
		$this->assertStringContainsString( 'post/answer (5)', $result->summary() );
		$this->assertStringContainsString( 'first 5', $result->summary() );
	}

	public function test_scan_walks_batches_until_the_candidates_run_out(): void {
		$rows = $this->rows( range( 1, 5 ) );

		( new AcfKeyRowsPresent( $rows, 100, 2 ) )->run();

		$this->assertSame( 3, $rows->queries );
	}
}
