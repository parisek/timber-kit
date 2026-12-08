<?php

declare(strict_types=1);

namespace Tests\Unit\WPMailSMTP;

use Brain\Monkey\Functions;
use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;
use Parisek\TimberKit\WPMailSMTP\Health\DeliveryCheck;
use Parisek\TimberKit\WPMailSMTP\MailLog;
use Tests\Unit\Health\HealthTestCase;

class DeliveryCheckTest extends HealthTestCase {

	private const NOW = 1765195200; // 2025-12-08 12:00:00 UTC.

	protected function setUp(): void {
		parent::setUp();
		Functions\when( '__' )->returnArg();
		Functions\when( '_n' )->alias( static fn ( string $one, string $many, int $n ): string => 1 === $n ? $one : $many );
	}

	/**
	 * @param list<array{connection: string, occurred_at: int, context: string, mailer: string, error: string}> $failures
	 * @param array{count: int, newest_at: int|null, newest: string}|null                                      $errors
	 */
	private function log( array $failures = array(), ?array $errors = null ): MailLog {
		$log = $this->createStub( MailLog::class );
		$log->method( 'lastFailures' )->willReturn( $failures );
		$log->method( 'errorsSince' )->willReturn( $errors );

		return $log;
	}

	public function test_identity(): void {
		$now    = new DeliveryCheck( DeliveryCheck::FAILING_NOW, $this->log() );
		$recent = new DeliveryCheck( DeliveryCheck::RECENT_FAILURES, $this->log() );

		$this->assertSame( 'wp_mail_smtp_failing_now', $now->id() );
		$this->assertSame( 'wp_mail_smtp_recent_failures', $recent->id() );
		$this->assertSame( 'mail', $now->category() );
		$this->assertSame( HealthCheck::METHOD_EFFECT, $now->method() );
	}

	public function test_unknown_mode_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );
		new DeliveryCheck( 'nope', $this->log() );
	}

	public function test_no_failure_record_is_good(): void {
		$result = ( new DeliveryCheck( DeliveryCheck::FAILING_NOW, $this->log(), self::NOW ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
	}

	public function test_a_failure_record_is_critical_and_names_mailer_age_and_error(): void {
		$log = $this->log(
			array(
				array(
					'connection'  => 'primary',
					'occurred_at' => self::NOW - 3 * 3600,
					'context'     => 'regular',
					'mailer'      => 'sendgrid',
					'error'       => '<b>Error:</b> 552 message file too big',
				),
			)
		);

		$result = ( new DeliveryCheck( DeliveryCheck::FAILING_NOW, $log, self::NOW ) )->run();

		$this->assertSame( Result::CRITICAL, $result->status() );
		$this->assertStringContainsString( 'sendgrid', $result->summary() );
		$this->assertStringContainsString( '3 h ago', $result->summary() );
		$this->assertStringContainsString( 'Error: 552 message file too big', $result->summary() );
		$this->assertStringNotContainsString( '<b>', $result->summary() );
		$this->assertNotSame( '', $result->actions() );
	}

	public function test_a_failed_test_email_counts_and_says_so(): void {
		$log = $this->log(
			array(
				array(
					'connection'  => 'primary',
					'occurred_at' => self::NOW - 120,
					'context'     => 'test',
					'mailer'      => 'smtp',
					'error'       => 'SMTP connect() failed.',
				),
			)
		);

		$result = ( new DeliveryCheck( DeliveryCheck::FAILING_NOW, $log, self::NOW ) )->run();

		$this->assertSame( Result::CRITICAL, $result->status() );
		$this->assertStringContainsString( 'test email', $result->summary() );
		$this->assertStringContainsString( '2 min ago', $result->summary() );
	}

	public function test_a_long_error_is_cut(): void {
		$log = $this->log(
			array(
				array(
					'connection'  => 'primary',
					'occurred_at' => self::NOW - 60,
					'context'     => 'regular',
					'mailer'      => 'smtp',
					'error'       => str_repeat( 'x', 1000 ),
				),
			)
		);

		$summary = ( new DeliveryCheck( DeliveryCheck::FAILING_NOW, $log, self::NOW ) )->run()->summary();

		$this->assertLessThan( 500, strlen( $summary ) );
		$this->assertStringContainsString( '…', $summary );
	}

	public function test_no_error_in_seven_days_is_good(): void {
		$log    = $this->log( array(), array( 'count' => 0, 'newest_at' => null, 'newest' => '' ) );
		$result = ( new DeliveryCheck( DeliveryCheck::RECENT_FAILURES, $log, self::NOW ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
	}

	public function test_one_error_in_seven_days_is_enough(): void {
		$log    = $this->log( array(), array( 'count' => 1, 'newest_at' => self::NOW - 86400, 'newest' => "Mailer: Sendgrid\n552 message file too big" ) );
		$result = ( new DeliveryCheck( DeliveryCheck::RECENT_FAILURES, $log, self::NOW ) )->run();

		$this->assertSame( Result::RECOMMENDED, $result->status() );
		$this->assertStringContainsString( '1 sending error', $result->summary() );
		$this->assertStringContainsString( '2025-12-07 12:00 UTC', $result->summary() );
		$this->assertStringContainsString( 'Mailer: Sendgrid 552 message file too big', $result->summary() );
	}

	public function test_the_window_is_seven_days(): void {
		$since = null;
		$log   = $this->createStub( MailLog::class );
		$log->method( 'errorsSince' )->willReturnCallback(
			function ( int $from ) use ( &$since ): array {
				$since = $from;
				return array( 'count' => 0, 'newest_at' => null, 'newest' => '' );
			}
		);

		( new DeliveryCheck( DeliveryCheck::RECENT_FAILURES, $log, self::NOW ) )->run();

		$this->assertSame( self::NOW - 7 * 86400, $since );
	}

	public function test_no_debug_events_table_is_good_and_says_why(): void {
		$result = ( new DeliveryCheck( DeliveryCheck::RECENT_FAILURES, $this->log( array(), null ), self::NOW ) )->run();

		$this->assertSame( Result::GOOD, $result->status() );
		$this->assertStringContainsString( 'no error log', $result->summary() );
	}
}
