<?php

/**
 * The fixed tables ScheduledReportService reads from scheduled-report-tables.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ScheduledReportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every allowed schedule type has its period, a longer schedule waits longer, and only the
 * optional schedule fields may be cleared with null.
 */
#[CoversClass(\OCA\OpenRegister\Service\ScheduledReportService::class)]
class ScheduledReportTablesFileTest extends TestCase {
	private static function tables(): array {
		return (new ReflectionMethod(ScheduledReportService::class, 'tables'))->invoke(null);
	}

	public function testEveryScheduleTypeHasItsPeriod(): void {
		$periods = self::tables()['periodSeconds'];

		$this->assertSame(ScheduledReportService::ALLOWED_SCHEDULE_TYPES, array_keys($periods));
		$this->assertSame(['daily' => 86400, 'weekly' => 604800, 'monthly' => 2592000], $periods);
		$this->assertLessThan($periods['weekly'], $periods['daily']);
		$this->assertLessThan($periods['monthly'], $periods['weekly']);
	}

	public function testOnlyTheOptionalScheduleFieldsMayBeCleared(): void {
		$this->assertSame(['schemaId', 'scheduleDayOfWeek', 'scheduleDayOfMonth'], self::tables()['nullableUpdateFields']);
	}
}
