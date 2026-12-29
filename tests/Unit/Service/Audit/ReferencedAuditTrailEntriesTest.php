<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for the audit trail walk that applies no per-object scope.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use LengthException;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Audit\ReferencedAuditTrailEntries;
use PHPUnit\Framework\TestCase;

/**
 * The walk pages by column filters, drops read entries and withheld fields, and refuses a trail that is too long.
 *
 * @covers \OCA\OpenRegister\Service\Audit\ReferencedAuditTrailEntries
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReferencedAuditTrailEntriesTest extends TestCase {

	private function entry(string $action, array $changed=[]): AuditTrail {
		$entry = new AuditTrail();
		$entry->setAction($action);
		$entry->setChanged($changed);
		$entry->setSession('secret-session');
		$entry->setIpAddress('10.0.0.1');

		return $entry;
	}

	public function testEntriesComeWithTheirChangedPayloadWithoutWithheldFieldsOrReads(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->once())->method('findTrail')->willReturn(
			[$this->entry('agent-run', ['agentId' => 'agent-1']), $this->entry('read', ['x' => 1]), $this->entry('REVEAL')]
		);

		$rows = iterator_to_array((new ReferencedAuditTrailEntries($mapper))->referenced(filters: ['action' => 'agent-run']), false);

		$this->assertCount(1, $rows);
		$this->assertSame('agent-run', $rows[0]['action']);
		$this->assertSame(['agentId' => 'agent-1'], $rows[0]['changed']);
		$this->assertArrayNotHasKey('session', $rows[0]);
		$this->assertArrayNotHasKey('ipAddress', $rows[0]);
	}

	public function testOnlyColumnFiltersReachTheMapperAndAFullPageAsksForTheNext(): void {
		$full  = array_fill(0, ReferencedAuditTrailEntries::PAGE_SIZE, $this->entry('agent-run'));
		$seen  = [];
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('findTrail')->willReturnCallback(
			function (ListQuery $query) use (&$seen, $full): array {
				$seen[] = [$query->offset, $query->filters];
				return (count($seen) === 1) ? $full : [];
			}
		);

		$rows = iterator_to_array((new ReferencedAuditTrailEntries($mapper))->referenced(filters: ['action' => 'agent-run', 'notAColumn' => 'x']), false);

		$this->assertCount(ReferencedAuditTrailEntries::PAGE_SIZE, $rows);
		$this->assertSame([0, ReferencedAuditTrailEntries::PAGE_SIZE], array_column($seen, 0));
		$this->assertSame(['action' => 'agent-run'], $seen[0][1]);
	}

	public function testATrailLongerThanTheWalkAllowsIsRefused(): void {
		$full   = array_fill(0, ReferencedAuditTrailEntries::PAGE_SIZE, $this->entry('agent-run'));
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('findTrail')->willReturn($full);

		$this->expectException(LengthException::class);
		iterator_to_array((new ReferencedAuditTrailEntries($mapper))->referenced(filters: []), false);
	}
}
