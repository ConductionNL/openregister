<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-preflight/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowEdgeConditions;
use OCA\OpenRegister\Service\Flow\FlowNodeCatalogueInterface;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A condition written on an edge is read by no router, so the preflight warns
 * and names the node whose exits should carry it (#3287).
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowEdgeConditions::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodePreflight::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowConnectivity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraph::class)]
class FlowEdgeConditionsTest extends TestCase {

	/**
	 * A flow whose second edge carries a condition.
	 *
	 * @param mixed $condition The edge's condition.
	 *
	 * @return array<string, mixed> The flow.
	 */
	private function flow(mixed $condition): array {
		return [
			'name' => 'demo',
			'nodes' => [['id' => 'check'], ['id' => 'complete'], ['id' => 'incomplete']],
			'edges' => [
				['id' => 'e1', 'from' => 'check', 'to' => 'incomplete'],
				['id' => 'e2', 'from' => 'check', 'to' => 'complete', 'condition' => $condition],
			],
		];
	}//end flow()

	public function testAnEdgeConditionIsReportedNamingTheEdgeAndItsSource(): void {
		$findings = (new FlowEdgeConditions())->findings(flow: $this->flow(condition: ['==' => [['var' => 'complete'], true]]));

		$this->assertCount(1, $findings);
		$this->assertSame('e2', $findings[0]['step']);
		$this->assertSame(FlowNodePreflight::REASON_EDGE_CONDITION_UNREAD, $findings[0]['reason']);
		$this->assertStringContainsString('edge "e2" carries a condition', $findings[0]['detail']);
		$this->assertStringContainsString('node "check"', $findings[0]['detail']);
	}//end testAnEdgeConditionIsReportedNamingTheEdgeAndItsSource()

	public function testABpmnTextConditionIsReportedToo(): void {
		$this->assertCount(1, (new FlowEdgeConditions())->findings(flow: $this->flow(condition: '${complete}')));
	}//end testABpmnTextConditionIsReportedToo()

	public function testEmptyConditionsAndPlainEdgesAreNot(): void {
		$edges = new FlowEdgeConditions();

		$this->assertSame([], $edges->findings(flow: $this->flow(condition: null)));
		$this->assertSame([], $edges->findings(flow: $this->flow(condition: '  ')));
		$this->assertSame([], $edges->findings(flow: $this->flow(condition: [])));
		$this->assertSame([], $edges->findings(flow: ['edges' => ['junk']]));
	}//end testEmptyConditionsAndPlainEdgesAreNot()

	public function testAnEdgeWithoutAnIdIsNamedByItsPosition(): void {
		$findings = (new FlowEdgeConditions())->findings(flow: ['edges' => [['from' => 'a', 'to' => 'b', 'condition' => 'x']]]);

		$this->assertSame('0', $findings[0]['step']);
	}//end testAnEdgeWithoutAnIdIsNamedByItsPosition()

	/**
	 * The preflight report warns about the edge condition for step e2, naming node check, and blocks nothing.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md#scenario-an-edge-level-condition-is-warned-about
	 *
	 * @return void
	 */
	public function testThePreflightWarnsAndLogsButDoesNotBlock(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$logged): void {
				$logged[] = $message;
			}
		);

		$preflight = new FlowNodePreflight($this->createMock(FlowNodeCatalogueInterface::class), $this->createMock(IAppManager::class), $logger);
		$flow      = $this->flow(condition: 'x');

		$report = $preflight->inspect(flow: $flow);
		$this->assertSame([], $report['blocking']);
		$reasons = array_column($report['warnings'], 'reason');
		$this->assertContains(FlowNodePreflight::REASON_EDGE_CONDITION_UNREAD, $reasons);
		$edgeWarning = $report['warnings'][array_search(FlowNodePreflight::REASON_EDGE_CONDITION_UNREAD, $reasons, true)];
		$this->assertSame('e2', $edgeWarning['step']);
		$this->assertStringContainsString('node "check"', $edgeWarning['detail']);

		$preflight->assertRunnable(flow: $flow);
		$edgeLines = array_values(array_filter($logged, static fn (string $line): bool => str_contains($line, 'carries a condition')));
		$this->assertSame(['[FlowNodePreflight] Flow "demo": '.sprintf(FlowEdgeConditions::DETAIL, 'e2', 'check')], $edgeLines);
	}//end testThePreflightWarnsAndLogsButDoesNotBlock()
}//end class
