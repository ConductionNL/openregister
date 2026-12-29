<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for an audit trail section whose entries are scoped by the object they reference.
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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\ReferencedAuditTrailInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReferencedEntries;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A reader counts the runs of the agents they may read, whatever object the run hangs on.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportReferenceScope
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportReferencedEntries
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailTally
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedMetric
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportPeriod
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReportAuditTrailReferenceScopeTest extends TestCase {

	private const SCOPE = ['field' => 'changed.agentId', 'register' => 'hermiq', 'schema' => 'agent'];

	private function counts(?array $readable, bool $withScopeCheck=true): ReportAuditTrailCounts {
		$entries = [
			['action' => 'agent-run', 'object' => 'schedule-1', 'created' => '2026-01-10 10:00:00', 'changed' => ['agentId' => 'agent-1']],
			['action' => 'agent-run', 'object' => 'flow-object', 'created' => '2026-02-10 10:00:00', 'changed' => ['agentId' => 'agent-2']],
			['action' => 'agent-run', 'object' => 'schedule-1', 'created' => '2026-02-11 10:00:00', 'changed' => ['agentId' => 'agent-1']],
		];
		$referenced = $this->createMock(ReferencedAuditTrailInterface::class);
		$referenced->method('referenced')->willReturn($entries);
		$own = $this->createMock(ReadableAuditTrailInterface::class);
		$own->expects($this->never())->method('readable');

		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(12);
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolvePair')->willReturn(['register' => $register, 'schema' => $schema]);
		$access = $this->createMock(MagicRbacPredicateInterface::class);
		$access->method('readableUuidsOrNull')->with(7, 12, $this->anything())->willReturn($readable);
		$identity = $this->createMock(IUser::class);
		$identity->method('getUID')->willReturn('clerk');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($identity);

		$walk = null;
		if ($withScopeCheck === true) {
			$walk = new ReportReferencedEntries($referenced, $access);
		}

		return new ReportAuditTrailCounts($own, new ReportAuditTrailScope($lookup, $walk), $session);
	}

	private function section(): ReportSectionRun {
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail']], section: ['scope' => self::SCOPE]);

		return new ReportSectionRun($source, ['type' => 'grouped', 'groupBy' => 'changed.agentId'], new ReportPeriod('2026-01-01', '2026-03-31'));
	}

	public function testAReaderCountsOnlyTheRunsOfTheAgentsTheyMayRead(): void {
		$data = $this->counts(readable: ['agent-1'])->data($this->section());

		$this->assertSame([['key' => 'agent-1', 'value' => 2]], $data['groups']);
	}

	public function testWhenReadabilityCannotBeDecidedNothingIsCounted(): void {
		$data = $this->counts(readable: null)->data($this->section());

		$this->assertSame([], $data['groups']);
	}

	public function testAReaderOfNoAgentCountsNothingAndIsNotRefused(): void {
		$data = $this->counts(readable: [])->data($this->section());

		$this->assertSame([], $data['groups']);
	}

	public function testAScopeIsRefusedWhereItCannotBeChecked(): void {
		$this->expectException(RuntimeException::class);
		$this->counts(readable: ['agent-1'], withScopeCheck: false)->data($this->section());
	}

	public function testAScopedSectionCannotGroupFilterOrAggregateOnAnArbitraryPayloadProperty(): void {
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail', 'filters' => ['changed.secret' => 'x']]], section: ['scope' => self::SCOPE]);
		$period = new ReportPeriod('2026-01-01', '2026-03-31');
		$cases  = [
			['type' => 'grouped', 'groupBy' => 'changed.secret'],
			['type' => 'total', 'metric' => 'sum', 'field' => 'changed.salary'],
		];
		foreach ($cases as $section) {
			try {
				$this->counts(readable: ['agent-1'])->data(new ReportSectionRun($source, $section, $period));
				$this->fail('The section should be refused: ' . json_encode($section));
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString('reference scope', $e->getMessage());
			}
		}
	}

	public function testAScopedSectionMayReadTheScopeFieldAndTheAllowedRunPaths(): void {
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail']], section: ['scope' => self::SCOPE]);
		$data   = $this->counts(readable: ['agent-1'])->data(
			new ReportSectionRun($source, ['type' => 'grouped', 'groupBy' => 'changed.status'], new ReportPeriod('2026-01-01', '2026-03-31'))
		);

		$this->assertSame([['key' => '', 'value' => 2]], $data['groups']);
	}
}
