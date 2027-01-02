<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Compliance\Audit\AuditWindow;
use PHPUnit\Framework\TestCase;

/**
 * The window of an own-activity read: local moments, written as the database holds them (UTC).
 *
 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
 */
class AuditWindowTest extends TestCase {
	public function testALocalDayIsWrittenInUtc(): void {
		$zone = new DateTimeZone('Europe/Amsterdam');
		$window = new AuditWindow(new DateTimeImmutable('2026-12-29T00:00:00', $zone), new DateTimeImmutable('2026-12-30T00:00:00', $zone));

		$this->assertSame('2026-12-28 23:00:00', $window->start());
		$this->assertSame('2026-12-29 23:00:00', $window->end());
	}

	public function testAUtcWindowIsWrittenAsItIs(): void {
		$utc = new DateTimeZone('UTC');
		$window = new AuditWindow(new DateTimeImmutable('2026-06-01T08:30:00', $utc), new DateTimeImmutable('2026-06-01T09:00:00', $utc));

		$this->assertSame('2026-06-01 08:30:00', $window->start());
		$this->assertSame('2026-06-01 09:00:00', $window->end());
	}
}
