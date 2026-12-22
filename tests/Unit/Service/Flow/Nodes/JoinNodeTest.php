<?php

/**
 * The join node: passes on what every branch delivered, records of one item merged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowInclusiveJoin;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCA\OpenRegister\Service\Flow\Nodes\JoinNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class JoinNodeTest extends TestCase {

	private JoinNode $node;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $t, array $p = []): string => vsprintf($t, $p));
		$this->node = new JoinNode($l10n, $this->createMock(IURLGenerator::class));
	}

	/**
	 * @param list<array<string, mixed>> $records
	 * @param array<string, mixed>       $config
	 *
	 * @return list<array<string, mixed>>
	 */
	private function join(array $records, array $config = []): array {
		$items = array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
		$out   = $this->node->execute(new FlowNodeCall(items: $items, config: $config, context: []));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	public function testWithoutAKeyEveryItemPassesOnAsItArrived(): void {
		$records = [['id' => 1, 'via' => 'a'], ['id' => 2, 'via' => 'b'], ['id' => 1, 'via' => 'b']];

		$this->assertSame($records, $this->join($records));
	}

	public function testRecordsOfTheSameItemAreMergedTheLaterBranchWinning(): void {
		$out = $this->join(
			[
				['case' => ['uuid' => 'c-1'], 'title' => 'from a', 'scrub' => ['blocked' => false]],
				['case' => ['uuid' => 'c-2'], 'title' => 'only'],
				['case' => ['uuid' => 'c-1'], 'title' => 'from b', 'contract' => ['id' => 'k']],
			],
			['key' => 'case.uuid']
		);

		$this->assertSame(
			[
				['case' => ['uuid' => 'c-1'], 'title' => 'from b', 'scrub' => ['blocked' => false], 'contract' => ['id' => 'k']],
				['case' => ['uuid' => 'c-2'], 'title' => 'only'],
			],
			$out
		);
	}

	public function testRecordsWithoutAKeyValueAreNeverMerged(): void {
		$out = $this->join([['title' => 'x'], ['title' => 'y'], ['id' => ''], ['id' => '']], ['key' => 'id']);

		$this->assertCount(4, $out);
	}

	public function testNoItemsGiveNoItems(): void {
		$this->assertSame([], $this->join([], ['key' => 'id']));
	}

	public function testItIsTheInclusiveJoinTheEngineWaitsFor(): void {
		$this->assertSame(FlowInclusiveJoin::NODE_TYPE, $this->node->getId());
		$this->assertSame(IFlowNodeTaxonomy::KIND_GATEWAY, $this->node->getKind());
		$this->assertInstanceOf(IFlowSideEffectFree::class, $this->node);
		$this->assertSame(['key', 'branchField'], $this->node->configKeys());
		$this->node->validateConfig([]);
	}
}
