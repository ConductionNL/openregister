<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for the entries a reference scope counts.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\MagicMapper\MagicRbacPredicateInterface;
use OCA\OpenRegister\Kernel\Contracts\ReferencedAuditTrailInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportReferencedEntries;
use PHPUnit\Framework\TestCase;

/**
 * The walk gets the filters, the readable set is asked for the scope's register and schema, and only readable references count.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportReferencedEntries
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportReferenceScope
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReportReferencedEntriesTest extends TestCase {

	public function testOnlyEntriesOfReadableReferencesCountAndTheScopeIdsAreUsed(): void {
		$walk = $this->createMock(ReferencedAuditTrailInterface::class);
		$walk->expects($this->once())->method('referenced')->with(['action' => 'agent-run'])->willReturn(
			[
				['id' => 'a', 'changed' => ['agentId' => 'agent-1']],
				['id' => 'b', 'changed' => ['agentId' => 'agent-2']],
			]
		);
		$access = $this->createMock(MagicRbacPredicateInterface::class);
		$access->expects($this->once())->method('readableUuidsOrNull')->with(7, 12, ['agent-1', 'agent-2'])->willReturn(['agent-2']);

		$kept = (new ReportReferencedEntries($walk, $access))->entries(
			filters: ['action' => 'agent-run'],
			target: ['field' => 'changed.agentId', 'register' => 7, 'schema' => 12]
		);

		$this->assertSame(['b'], array_column($kept, 'id'));
	}

	public function testNothingCountsWhenReadabilityCannotBeDecided(): void {
		$walk = $this->createMock(ReferencedAuditTrailInterface::class);
		$walk->method('referenced')->willReturn([['id' => 'a', 'changed' => ['agentId' => 'agent-1']]]);
		$access = $this->createMock(MagicRbacPredicateInterface::class);
		$access->method('readableUuidsOrNull')->willReturn(null);

		$kept = (new ReportReferencedEntries($walk, $access))->entries(
			filters: [],
			target: ['field' => 'changed.agentId', 'register' => 7, 'schema' => 12]
		);

		$this->assertSame([], $kept);
	}
}
