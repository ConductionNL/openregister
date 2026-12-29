<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for the tally of one audit trail section.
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

use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailTally;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * Entries count per group, recorded filters leave entries out, and a metric leaves out entries without the number.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailTally
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedMetric
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportDistribution
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportPeriod
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReportAuditTrailTallyTest extends TestCase {

	private function tally(array $section): ReportAuditTrailTally {
		$source = new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail']], section: []);
		$run    = new ReportSectionRun($source, $section, new ReportPeriod('2026-01-01', '2026-03-31'));

		return new ReportAuditTrailTally($run, static fn (array $entry): string => (string)($entry['action'] ?? ''));
	}

	public function testEntriesCountPerGroupAndRecordedFiltersLeaveEntriesOut(): void {
		$tally = $this->tally(['type' => 'grouped', 'groupBy' => 'action']);
		$tally->addWhen(['action' => 'run', 'changed' => ['dryRun' => false]], ['changed.dryRun' => false]);
		$tally->addWhen(['action' => 'run', 'changed' => ['dryRun' => true]], ['changed.dryRun' => false]);
		$tally->addWhen(['action' => 'edit', 'changed' => []], []);

		$this->assertSame(['run' => 1, 'edit' => 1], $tally->result());
	}

	public function testAMetricLeavesOutEntriesWithoutTheNumberAndShowsNullWhenNoneRecordedOne(): void {
		$tally = $this->tally(['type' => 'grouped', 'groupBy' => 'action', 'metric' => 'sum', 'field' => 'changed.durationMs']);
		$tally->addWhen(['action' => 'run', 'changed' => ['durationMs' => 10]], []);
		$tally->addWhen(['action' => 'run', 'changed' => ['durationMs' => 5]], []);
		$tally->addWhen(['action' => 'run', 'changed' => []], []);
		$tally->addWhen(['action' => 'edit', 'changed' => []], []);

		$this->assertSame(['run' => 15.0, 'edit' => null], $tally->result());
	}
}
