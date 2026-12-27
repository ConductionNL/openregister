<?php

/**
 * The flow import report: the stored fields, the refusal of a malformed entry, the failed row and the summary.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowImportReport;
use OCA\OpenRegister\Service\Flow\FlowPortability;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowImportReport
 * @uses   \OCA\OpenRegister\Db\Flow
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class FlowImportReportTest extends TestCase {

	private static function stored(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-uuid');
		$flow->setSlug('intake');
		$flow->setLifecycleStatus('draft');
		$flow->setVersion(4);

		return $flow;
	}

	public function testTheBlankReportIsACreateThatNeedsPublishing(): void {
		$blank = FlowImportReport::BLANK_REPORT;

		$this->assertSame(FlowPortability::ACTION_CREATE, $blank['action']);
		$this->assertTrue($blank['needsPublish']);
		$this->assertSame([], $blank['changes']);
		$this->assertNull($blank['uuid']);
	}

	public function testTheStoredFlowFillsTheReport(): void {
		$report = FlowImportReport::storedReport(FlowImportReport::BLANK_REPORT, self::stored());

		$this->assertSame('flow-uuid', $report['uuid']);
		$this->assertSame('intake', $report['slug']);
		$this->assertSame('draft', $report['lifecycleStatus']);
		$this->assertNull($report['draftVersion']);
	}

	public function testADraftReportKeepsTheStoredVersion(): void {
		$report = FlowImportReport::storedReport(['draft' => ['nodes' => []]] + FlowImportReport::BLANK_REPORT, self::stored());

		$this->assertSame(4, $report['draftVersion']);
	}

	public function testAnEntryWithoutANameIsRefused(): void {
		$this->assertSame('A flow needs a name.', FlowImportReport::invalid([]));
		$this->assertSame('A flow needs a name.', FlowImportReport::invalid(['name' => '   ']));
	}

	public function testNodesAndEdgesMustBeLists(): void {
		$this->assertSame("A flow's nodes must be a list.", FlowImportReport::invalid(['name' => 'x', 'nodes' => 'none']));
		$this->assertSame("A flow's edges must be a list.", FlowImportReport::invalid(['name' => 'x', 'nodes' => [], 'edges' => 5]));
	}

	public function testAWellFormedEntryIsAccepted(): void {
		$this->assertNull(FlowImportReport::invalid(['name' => 'x']));
		$this->assertNull(FlowImportReport::invalid(['name' => 'x', 'nodes' => [], 'edges' => []]));
	}

	public function testAFailedRowCarriesItsMessageAndNoDraft(): void {
		$report = FlowImportReport::failed(
			['draft' => ['nodes' => []], 'draftVersion' => 2, 'needsPublish' => true] + FlowImportReport::BLANK_REPORT,
			'Not a flow.'
		);

		$this->assertSame(FlowPortability::ACTION_FAILED, $report['action']);
		$this->assertSame('Not a flow.', $report['message']);
		$this->assertFalse($report['needsPublish']);
		$this->assertNull($report['draft']);
		$this->assertNull($report['draftVersion']);
	}

	public function testTheSummaryCountsActionsAndPublishNeeds(): void {
		$rows = [
			['action' => FlowPortability::ACTION_CREATE, 'needsPublish' => true],
			['action' => FlowPortability::ACTION_CREATE, 'needsPublish' => true],
			['action' => FlowPortability::ACTION_UPDATE, 'needsPublish' => false],
			['action' => FlowPortability::ACTION_UNCHANGED, 'needsPublish' => false],
			['action' => FlowPortability::ACTION_FAILED, 'needsPublish' => false],
		];

		$this->assertSame(
			['create' => 2, 'update' => 1, 'unchanged' => 1, 'failed' => 1, 'needsPublish' => 2],
			FlowImportReport::summary($rows)
		);
	}

	public function testTheSummaryOfNothingIsAllZeros(): void {
		$this->assertSame(FlowImportReport::EMPTY_SUMMARY, FlowImportReport::summary([]));
		$this->assertSame(0, array_sum(FlowImportReport::summary([])));
	}
}
