<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for the reference scope of an audit trail source.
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

use OCA\OpenRegister\Search\Service\Reporting\ReportReferenceScope;
use PHPUnit\Framework\TestCase;

/**
 * Only entries whose referenced object is readable count, and an undecidable check counts nothing.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportReferenceScope
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReportReferenceScopeTest extends TestCase {

	private function entry(string $id, mixed $agent): array {
		return ['id' => $id, 'changed' => ($agent === null ? [] : ['agentId' => $agent])];
	}

	public function testAReaderSeesOnlyTheRunsOfTheAgentsTheyMayRead(): void {
		$entries = [$this->entry('a', 'agent-1'), $this->entry('b', 'agent-2'), $this->entry('c', 'agent-1')];
		$asked   = [];
		$kept    = (new ReportReferenceScope())->keep(
			entries: $entries,
			field: 'changed.agentId',
			readable: function (array $uuids) use (&$asked): array {
				$asked[] = $uuids;
				return ['agent-1'];
			}
		);

		$this->assertSame(['a', 'c'], array_column($kept, 'id'));
		$this->assertSame([['agent-1', 'agent-2']], $asked);
	}

	public function testAnEntryWithoutAReferenceIsLeftOut(): void {
		$entries = [$this->entry('a', null), $this->entry('b', ''), $this->entry('c', 7), $this->entry('d', 'agent-1')];
		$kept    = (new ReportReferenceScope())->keep(entries: $entries, field: 'changed.agentId', readable: static fn (array $uuids): array => $uuids);

		$this->assertSame(['d'], array_column($kept, 'id'));
	}

	public function testWhenReadabilityCannotBeDecidedNothingCounts(): void {
		$entries = [$this->entry('a', 'agent-1')];
		$kept    = (new ReportReferenceScope())->keep(entries: $entries, field: 'changed.agentId', readable: static fn (array $uuids): ?array => null);

		$this->assertSame([], $kept);
	}

	public function testNoReferenceMeansTheReadabilityCheckIsNotAsked(): void {
		$asked = false;
		$kept  = (new ReportReferenceScope())->keep(
			entries: [$this->entry('a', null)],
			field: 'changed.agentId',
			readable: function (array $uuids) use (&$asked): array {
				$asked = true;
				return $uuids;
			}
		);

		$this->assertSame([], $kept);
		$this->assertFalse($asked);
	}
}
