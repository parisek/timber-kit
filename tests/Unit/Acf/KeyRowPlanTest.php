<?php

declare(strict_types=1);

namespace Tests\Unit\Acf;

use Parisek\TimberKit\Acf\KeyRowPlan;
use PHPUnit\Framework\TestCase;

class KeyRowPlanTest extends TestCase {

	public function test_value_without_key_row_is_missing(): void {
		$missing = KeyRowPlan::missing(
			[ 'date' => [ '3.7.2025' ] ],
			[ 'date' => 'field_review_date' ]
		);

		$this->assertSame( [ 'date' => 'field_review_date' ], $missing );
	}

	public function test_value_with_key_row_is_not_missing(): void {
		$missing = KeyRowPlan::missing(
			[
				'date'  => [ '3.7.2025' ],
				'_date' => [ 'field_review_date' ],
			],
			[ 'date' => 'field_review_date' ]
		);

		$this->assertSame( [], $missing );
	}

	public function test_existing_key_row_is_never_reported_even_when_it_points_elsewhere(): void {
		// A key row that names another key is a different defect (a renamed
		// field). Rewriting it is a migration, not a repair.
		$missing = KeyRowPlan::missing(
			[
				'date'  => [ '3.7.2025' ],
				'_date' => [ 'field_old_date' ],
			],
			[ 'date' => 'field_review_date' ]
		);

		$this->assertSame( [], $missing );
	}

	public function test_meta_that_is_not_a_field_of_the_post_is_ignored(): void {
		$missing = KeyRowPlan::missing(
			[
				'_edit_lock'      => [ '1:1' ],
				'_wp_page_template' => [ 'default' ],
				'seo_title'       => [ 'x' ],
				'date'            => [ '3.7.2025' ],
			],
			[ 'date' => 'field_review_date' ]
		);

		$this->assertSame( [ 'date' => 'field_review_date' ], $missing );
	}

	public function test_field_without_value_row_is_not_missing(): void {
		$missing = KeyRowPlan::missing( [], [ 'date' => 'field_review_date' ] );

		$this->assertSame( [], $missing );
	}

	public function test_empty_value_is_still_reported(): void {
		// ACF writes both rows for an empty value too; the pair stays whole.
		$missing = KeyRowPlan::missing(
			[ 'date' => [ '' ] ],
			[ 'date' => 'field_review_date' ]
		);

		$this->assertSame( [ 'date' => 'field_review_date' ], $missing );
	}

	public function test_summary_counts_rows_posts_and_fields(): void {
		$plan = new KeyRowPlan();
		$plan->add( 10, 'faq', [ 'answer' => 'field_faq_answer' ] );
		$plan->add( 11, 'faq', [ 'answer' => 'field_faq_answer' ] );
		$plan->add( 12, 'review', [ 'date' => 'field_review_date', 'perex' => 'field_review_perex' ] );
		$plan->add( 13, 'review', [] );

		$summary = $plan->summary();

		$this->assertSame( 4, $summary['rows'] );
		$this->assertSame( 3, $summary['posts'] );
		$this->assertSame(
			[ 'faq/answer' => 2, 'review/date' => 1, 'review/perex' => 1 ],
			$summary['by_field']
		);
		$this->assertSame( [ 10, 11, 12 ], $summary['post_ids'] );
	}

	public function test_summary_post_ids_are_capped(): void {
		$plan = new KeyRowPlan();
		for ( $id = 1; $id <= 30; $id++ ) {
			$plan->add( $id, 'faq', [ 'answer' => 'field_faq_answer' ] );
		}

		$summary = $plan->summary( 5 );

		$this->assertSame( 30, $summary['posts'] );
		$this->assertSame( [ 1, 2, 3, 4, 5 ], $summary['post_ids'] );
	}
}
