<?php

declare(strict_types=1);

namespace Tests\Unit\Health;

use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Report;
use Parisek\TimberKit\Health\Result;

class ReportTest extends HealthTestCase {

	private function check( string $id, string $category, \Closure $run ): HealthCheck {
		return new class( $id, $category, $run ) implements HealthCheck {
			public function __construct( private string $id, private string $category, private \Closure $run ) {}
			public function id(): string { return $this->id; }
			public function label(): string { return 'Label of ' . $this->id; }
			public function category(): string { return $this->category; }
			public function method(): string { return HealthCheck::METHOD_CONFIG; }
			public function run(): Result { return ( $this->run )(); }
		};
	}

	/**
	 * @return array<string, HealthCheck>
	 */
	private function checks(): array {
		return array(
			'a' => $this->check( 'a', 'security', static fn (): Result => Result::good( 'Fine.' ) ),
			'b' => $this->check( 'b', 'mail', static fn (): Result => Result::recommended( 'Sender jana.novak@example.cz is foreign.', '<p>Fix <a href="#">it</a></p>' ) ),
			'c' => $this->check( 'c', 'security', static fn (): Result => Result::critical( 'Broken.' ) ),
		);
	}

	public function test_rows_carry_identity_status_and_plain_text(): void {
		$rows = ( new Report( $this->checks() ) )->run();

		$this->assertSame( array( 'a', 'b', 'c' ), array_column( $rows, 'id' ) );
		$this->assertSame( array( 'good', 'recommended', 'critical' ), array_column( $rows, 'status' ) );
		$this->assertSame( 'Label of b', $rows[1]['label'] );
		$this->assertSame( 'mail', $rows[1]['category'] );
		$this->assertSame( 'config', $rows[1]['method'] );
		$this->assertSame( 'Fix it', $rows[1]['actions'] );
		$this->assertIsInt( $rows[0]['duration_ms'] );
	}

	public function test_email_addresses_keep_only_their_domain(): void {
		$rows = ( new Report( $this->checks() ) )->run();

		$this->assertSame( 'Sender ***@example.cz is foreign.', $rows[1]['summary'] );
	}

	public function test_masking_can_be_turned_off(): void {
		$rows = ( new Report( $this->checks(), mask: false ) )->run();

		$this->assertSame( 'Sender jana.novak@example.cz is foreign.', $rows[1]['summary'] );
	}

	public function test_a_check_that_throws_reports_itself_and_the_rest_still_run(): void {
		$checks = array(
			'x' => $this->check( 'x', 'timber-kit', static function (): Result {
				throw new \RuntimeException( 'Table missing' );
			} ),
		) + $this->checks();

		$rows = ( new Report( $checks ) )->run();

		$this->assertSame( 'error', $rows[0]['status'] );
		$this->assertSame( 'The check could not run: Table missing', $rows[0]['summary'] );
		$this->assertCount( 4, $rows );
	}

	public function test_selection_by_id_and_by_category(): void {
		$report = new Report( $this->checks() );

		$this->assertSame( array( 'c', 'a' ), array_column( $report->run( array( 'c', 'a' ) ), 'id' ) );
		$this->assertSame( array( 'a', 'c' ), array_column( $report->run( array(), 'security' ), 'id' ) );
	}

	public function test_unknown_ids_are_named(): void {
		$this->assertSame( array( 'nope' ), ( new Report( $this->checks() ) )->unknownIds( array( 'a', 'nope' ) ) );
	}

	public function test_counts(): void {
		$rows = ( new Report( $this->checks() ) )->run();

		$this->assertSame(
			array( 'good' => 1, 'recommended' => 1, 'critical' => 1, 'error' => 0 ),
			Report::counts( $rows )
		);
	}

	public function test_exit_code_follows_the_worst_status(): void {
		$this->assertSame( 0, Report::exitCode( array( array( 'status' => 'good' ) ) ) );
		$this->assertSame( 0, Report::exitCode( array() ) );
		$this->assertSame( 1, Report::exitCode( array( array( 'status' => 'good' ), array( 'status' => 'recommended' ) ) ) );
		$this->assertSame( 1, Report::exitCode( array( array( 'status' => 'error' ) ) ) );
		$this->assertSame( 2, Report::exitCode( array( array( 'status' => 'recommended' ), array( 'status' => 'critical' ) ) ) );
	}
}
