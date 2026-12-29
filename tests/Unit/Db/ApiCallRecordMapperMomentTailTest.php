<?php

/**
 * ApiCallRecordMapper tail: a stored last call that is not a moment reads as unknown.
 *
 * A `last_seen` the database hands back in a form DateTime cannot read is
 * reported as `lastSeen: null`, not as an error for the whole caller list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\RouteCallWindow;
use DateTime;
use OCA\OpenRegister\Db\ApiCallRecordMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiCallRecordMapper::class)]
#[UsesClass(RouteCallWindow::class)]
final class ApiCallRecordMapperMomentTailTest extends TestCase {
	use RecordsQueries;

	public function testAnUnreadableLastCallIsReportedAsUnknown(): void {
		$this->results[] = [['principal' => 'leverancier-b', 'calls' => '3', 'last_call' => 'not a moment']];

		$callers = (new ApiCallRecordMapper($this->recordingDb()))->findCallersOfRoutes(new RouteCallWindow(['/apps/openregister/api/objects/zaken/melding'], new DateTime('2026-08-15T00:00:00+00:00')));

		$this->assertSame([['principal' => 'leverancier-b', 'calls' => 3, 'lastSeen' => null]], $callers);
	}
}
