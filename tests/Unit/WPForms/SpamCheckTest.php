<?php

declare(strict_types=1);

namespace Tests\Unit\WPForms;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Parisek\TimberKit\WPForms\Health\SpamCheck;
use Parisek\TimberKit\WPForms\WPFormsSite;
use Tests\Unit\Health\HealthTestCase;

class SpamCheckTest extends HealthTestCase {

	private const NOW = 1765195200;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
	}

	/**
	 * @param list<array{form_id: int, title: string, total: int, spam: int, reasons: array<string, int>}>|null $stats
	 */
	private function site( ?array $stats, ?int &$since = null ): WPFormsSite {
		$site = $this->createStub( WPFormsSite::class );
		$site->method( 'spamStats' )->willReturnCallback(
			function ( int $from ) use ( $stats, &$since ): ?array {
				$since = $from;
				return $stats;
			}
		);

		return $site;
	}

	public function test_identity(): void {
		$check = new SpamCheck( $this->site( array() ) );

		$this->assertSame( 'wpforms_spam_by_reason', $check->id() );
		$this->assertSame( 'timber-kit', $check->category() );
		$this->assertSame( HealthCheck::METHOD_EFFECT, $check->method() );
	}

	public function test_counts_per_form_and_reason_are_reported_as_information(): void {
		$stats = array(
			array( 'form_id' => 125, 'title' => 'Kontakt', 'total' => 40, 'spam' => 12, 'reasons' => array( 'Honeypot V2' => 8, 'Akismet' => 4 ) ),
			array( 'form_id' => 7, 'title' => 'Newsletter', 'total' => 3, 'spam' => 0, 'reasons' => array() ),
		);

		$result = ( new SpamCheck( $this->site( $stats ), self::NOW ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertSame(
			'Last 30 days: Kontakt (#125): 12 of 40 entries spam (Honeypot V2 8, Akismet 4); Newsletter (#7): 0 of 3 entries spam.',
			$result->summary()
		);
	}

	public function test_no_entries_in_the_window(): void {
		$result = ( new SpamCheck( $this->site( array() ), self::NOW ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertSame( 'Last 30 days: no WPForms entries.', $result->summary() );
	}

	public function test_without_stored_entries_it_says_why(): void {
		$result = ( new SpamCheck( $this->site( null ), self::NOW ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertStringContainsString( 'stores no entries', $result->summary() );
	}

	public function test_the_window_defaults_to_30_days_and_is_filterable(): void {
		$since = null;
		( new SpamCheck( $this->site( array(), $since ), self::NOW ) )->run();
		$this->assertSame( self::NOW - 30 * 86400, $since );

		Filters\expectApplied( 'timber_kit_wpforms_spam_days' )->once()->andReturn( 7 );
		$result = ( new SpamCheck( $this->site( array(), $since ), self::NOW ) )->run();
		$this->assertSame( self::NOW - 7 * 86400, $since );
		$this->assertStringStartsWith( 'Last 7 days', $result->summary() );
	}

	public function test_reasons_with_most_entries_come_first(): void {
		$stats = array(
			array( 'form_id' => 1, 'title' => 'A', 'total' => 5, 'spam' => 5, 'reasons' => array( 'Akismet' => 1, 'Country Filter' => 4 ) ),
		);

		$summary = ( new SpamCheck( $this->site( $stats ), self::NOW ) )->run()->summary();

		$this->assertStringContainsString( '(Country Filter 4, Akismet 1)', $summary );
	}
}
