<?php

declare(strict_types=1);

namespace Parisek\TimberKit\Health\Check;

use Parisek\TimberKit\Health\HealthCheck;
use Parisek\TimberKit\Health\Result;

/**
 * A Site Health test written as a callback, run through the check registry.
 *
 * The kit's first three tests (Speculation Rules plugin, resizer input
 * formats, duplicate security headers) return Site Health's own result array.
 * This check wraps such a callback, so the registry is the one list of
 * everything the kit tests: wp-admin and `wp timber-kit health` read the same
 * set. The description becomes plain text; an unknown status counts as
 * `recommended`, never as `good`.
 */
final class SiteHealthTestCheck implements HealthCheck {

	/** @var \Closure(): array<string, mixed> */
	private readonly \Closure $test;

	/**
	 * @param callable(): array<string, mixed> $test Returns a Site Health result array.
	 */
	public function __construct(
		private readonly string $id,
		private readonly string $label,
		private readonly string $category,
		private readonly string $method,
		callable $test
	) {
		$this->test = \Closure::fromCallable( $test );
	}

	public function id(): string {
		return $this->id;
	}

	public function label(): string {
		return $this->label;
	}

	public function category(): string {
		return $this->category;
	}

	public function method(): string {
		return $this->method;
	}

	public function run(): Result {
		$result  = ( $this->test )();
		$status  = (string) ( $result['status'] ?? '' );
		$summary = trim( html_entity_decode( strip_tags( (string) ( $result['description'] ?? '' ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$actions = (string) ( $result['actions'] ?? '' );

		return match ( $status ) {
			Result::GOOD     => Result::good( $summary ),
			Result::CRITICAL => Result::critical( $summary, $actions ),
			default          => Result::recommended( $summary, $actions ),
		};
	}
}
