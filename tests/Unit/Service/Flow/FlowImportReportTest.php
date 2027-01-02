<?php

/**
 * Unit tests for FlowImportReport: the per-flow import report and its summary.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowImportReport;
use OCA\OpenRegister\Service\Flow\FlowPortability;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * storedReport(), invalid(), failed() and summary().
 */
class FlowImportReportTest extends TestCase {

	/**
	 * A stored flow with a uuid, slug, status and version.
	 *
	 * @return Flow The flow.
	 */
	private function stored(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setSlug('intake');
		$flow->setLifecycleStatus('published');
		$flow->setVersion(4);
		return $flow;
	}//end stored()

	/**
	 * The stored flow's identity and status are copied in; without a draft the draft version stays as it was.
	 *
	 * @return void
	 */
	public function testStoredReportWithoutDraft(): void {
		$report = FlowImportReport::storedReport(report: FlowImportReport::BLANK_REPORT, stored: $this->stored());

		$this->assertSame(expected: 'flow-1', actual: $report['uuid']);
		$this->assertSame(expected: 'intake', actual: $report['slug']);
		$this->assertSame(expected: 'published', actual: $report['lifecycleStatus']);
		$this->assertNull(actual: $report['draftVersion']);
	}//end testStoredReportWithoutDraft()

	/**
	 * With a draft, the stored version becomes the draft version.
	 *
	 * @return void
	 */
	public function testStoredReportWithDraft(): void {
		$blank          = FlowImportReport::BLANK_REPORT;
		$blank['draft'] = ['nodes' => []];

		$report = FlowImportReport::storedReport(report: $blank, stored: $this->stored());

		$this->assertSame(expected: 4, actual: $report['draftVersion']);
	}//end testStoredReportWithDraft()

	/**
	 * Entries and the problem invalid() names, or null.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function entries(): array {
		return [
			'valid'                 => [['name' => 'Intake', 'nodes' => [], 'edges' => []], null],
			'valid without lists'   => [['name' => 'Intake'], null],
			'no name'               => [['nodes' => []], 'A flow needs a name.'],
			'blank name'            => [['name' => '   '], 'A flow needs a name.'],
			'nodes not a list'      => [['name' => 'Intake', 'nodes' => 'a'], 'A flow\'s nodes must be a list.'],
			'edges not a list'      => [['name' => 'Intake', 'nodes' => [], 'edges' => 3], 'A flow\'s edges must be a list.'],
		];
	}//end entries()

	/**
	 * A flow needs a name, and nodes and edges, when given, must be lists.
	 *
	 * @param array<string, mixed> $entry    The import entry.
	 * @param string|null          $expected The problem, or null.
	 *
	 * @return void
	 */
	#[DataProvider('entries')]
	public function testAnInvalidFlowDefinitionIsReported(array $entry, ?string $expected): void {
		$this->assertSame(expected: $expected, actual: FlowImportReport::invalid(entry: $entry));
	}//end testAnInvalidFlowDefinitionIsReported()

	/**
	 * A failed report carries the message, needs no publish, and drops its draft.
	 *
	 * @return void
	 */
	public function testAFailedReportCarriesTheMessageAndDropsItsDraft(): void {
		$report = FlowImportReport::BLANK_REPORT;
		$report['draft']        = ['nodes' => []];
		$report['draftVersion'] = 2;

		$failed = FlowImportReport::failed(report: $report, message: 'Broken.');

		$this->assertSame(expected: FlowPortability::ACTION_FAILED, actual: $failed['action']);
		$this->assertSame(expected: 'Broken.', actual: $failed['message']);
		$this->assertFalse(condition: $failed['needsPublish']);
		$this->assertNull(actual: $failed['draft']);
		$this->assertNull(actual: $failed['draftVersion']);
	}//end testAFailedReportCarriesTheMessageAndDropsItsDraft()

	/**
	 * The summary counts each action and the flows that need a publish.
	 *
	 * @return void
	 */
	public function testTheSummaryCountsActionsAndFlowsToPublish(): void {
		$report = [
			['action' => FlowPortability::ACTION_CREATE, 'needsPublish' => true],
			['action' => FlowPortability::ACTION_CREATE, 'needsPublish' => false],
			['action' => FlowPortability::ACTION_UNCHANGED, 'needsPublish' => false],
			['action' => FlowPortability::ACTION_FAILED, 'needsPublish' => false],
			['action' => FlowPortability::ACTION_UPDATE, 'needsPublish' => true],
		];

		$this->assertSame(
			expected: ['create' => 2, 'update' => 1, 'unchanged' => 1, 'failed' => 1, 'needsPublish' => 2],
			actual: FlowImportReport::summary(report: $report)
		);
		$this->assertSame(expected: FlowImportReport::EMPTY_SUMMARY, actual: FlowImportReport::summary(report: []));
	}//end testTheSummaryCountsActionsAndFlowsToPublish()

}//end class
