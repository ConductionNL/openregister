<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for the rules of one audit trail section.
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

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailRules;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * The metric, the filter split, the labels and the paths a scoped section may read.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailRules
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedMetric
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportDistribution
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportReferenceScope
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun
 * @uses \OCA\OpenRegister\Search\Service\Reporting\ReportPeriod
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReportAuditTrailRulesTest extends TestCase {

	private const SCOPE = ['field' => 'changed.agentId', 'register' => 'hermiq', 'schema' => 'agent'];

	private function rules(array $section, array $dataSource=[], array $scope=[]): ReportAuditTrailRules {
		$source = new ReportSectionSource(
			template: ['dataSource' => ['type' => 'auditTrail'] + $dataSource],
			section: ($scope === []) ? [] : ['scope' => $scope]
		);

		return new ReportAuditTrailRules(new ReportSectionRun($source, $section, new ReportPeriod('2026-01-01', '2026-03-31')));
	}

	public function testACountHasNoMetricAndAMetricIsNormalised(): void {
		$this->assertNull($this->rules(['type' => 'total'])->metric());
		$this->assertSame('MEDIAN', $this->rules(['type' => 'total', 'metric' => 'median', 'field' => 'changed.durationMs'])->metric());
	}

	public function testAMetricOnASeriesIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->rules(['type' => 'series', 'interval' => 'month', 'metric' => 'sum', 'field' => 'changed.durationMs'])->metric();
	}

	public function testFiltersSplitIntoTrailColumnsAndRecordedFields(): void {
		$rules = $this->rules(['type' => 'total'], ['filters' => ['action' => 'run', 'changed.dryRun' => false]]);

		$this->assertSame(['action' => 'run'], $rules->columns());
		$this->assertSame(['changed.dryRun' => false], $rules->recorded());
		$this->assertTrue($rules->isRecorded('changed.status'));
		$this->assertFalse($rules->isRecorded('action'));
		$this->assertFalse($rules->isRecorded('changed.'));
	}

	public function testLabelsAreTextForScalarsAndEmptyForTheRest(): void {
		$rules = $this->rules(['type' => 'total']);
		$entry = static fn (mixed $value): array => ['changed' => ['x' => $value]];

		$this->assertSame('true', $rules->labelOf($entry(true), 'changed.x'));
		$this->assertSame('false', $rules->labelOf($entry(false), 'changed.x'));
		$this->assertSame('7', $rules->labelOf($entry(7), 'changed.x'));
		$this->assertSame('ok', $rules->labelOf($entry('ok'), 'changed.x'));
		$this->assertSame('', $rules->labelOf($entry(null), 'changed.x'));
		$this->assertSame('', $rules->labelOf($entry(['a' => 1]), 'changed.x'));
		$this->assertSame('', $rules->labelOf(['changed' => []], 'changed.x'));
	}

	public function testAScopedSectionMayReadItsScopeFieldAndTheAllowedPathsOnly(): void {
		$this->assertNull($this->rules(['type' => 'grouped', 'groupBy' => 'changed.agentId'], [], self::SCOPE)->metric());
		$this->assertNull($this->rules(['type' => 'grouped', 'groupBy' => 'changed.status'], [], self::SCOPE)->metric());
		$this->assertNull($this->rules(['type' => 'grouped', 'groupBy' => 'action'], [], self::SCOPE)->metric());

		$this->expectException(InvalidArgumentException::class);
		$this->rules(['type' => 'grouped', 'groupBy' => 'changed.secret'], [], self::SCOPE)->metric();
	}

	public function testAUnscopedSectionMayReadAnyRecordedPath(): void {
		$this->assertNull($this->rules(['type' => 'grouped', 'groupBy' => 'changed.secret'])->metric());
	}
}
