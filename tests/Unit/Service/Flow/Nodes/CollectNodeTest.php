<?php

/**
 * The collect node: the whole stream as one item, or one item per group, capped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCA\OpenRegister\Service\Flow\Nodes\CollectNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class CollectNodeTest extends TestCase {

	private CollectNode $node;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $t, array $p = []): string => vsprintf($t, $p));
		$this->node = new CollectNode($l10n, $this->createMock(IURLGenerator::class));
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private static function records(): array {
		return [
			['key' => 'A-1', 'project' => ['key' => 'A']],
			['key' => 'B-1', 'project' => ['key' => 'B']],
			['key' => 'A-2', 'project' => ['key' => 'A']],
			['key' => 'X-1'],
		];
	}

	/**
	 * @param list<array<string, mixed>> $records
	 * @param array<string, mixed>       $config
	 *
	 * @return list<array<string, mixed>>
	 */
	private function collect(array $records, array $config = []): array {
		$items = array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
		$out   = $this->node->execute(new FlowNodeCall(items: $items, config: $config, context: []));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	public function testTheWholeStreamBecomesOneItem(): void {
		$this->assertSame([['items' => self::records(), 'count' => 4]], $this->collect(self::records()));
	}

	public function testTheListFieldIsConfigurable(): void {
		$out = $this->collect(self::records(), ['into' => 'issues']);

		$this->assertSame(4, $out[0]['count']);
		$this->assertCount(4, $out[0]['issues']);
		$this->assertArrayNotHasKey('items', $out[0]);
	}

	public function testGroupByGivesOneItemPerValueAndLeavesItemsWithoutOneOut(): void {
		$out = $this->collect(self::records(), ['groupBy' => 'project.key']);

		$this->assertSame(['A', 'B'], array_column($out, 'key'));
		$this->assertSame(['A-1', 'A-2'], array_column($out[0]['items'], 'key'));
		$this->assertSame([2, 1], array_column($out, 'count'));
	}

	public function testPastTheCapTheStepFails(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('list of 4 records: the cap is 3');
		$this->collect(self::records(), ['cap' => 3]);
	}

	public function testPastTheCapTruncateKeepsTheFirstRecordsAndSaysSo(): void {
		$out = $this->collect(self::records(), ['cap' => 3, 'onCap' => 'truncate']);

		$this->assertSame(['A-1', 'B-1', 'A-2'], array_column($out[0]['items'], 'key'));
		$this->assertSame(3, $out[0]['count']);
		$this->assertSame(4, $out[0]['total']);
		$this->assertTrue($out[0]['truncated']);
	}

	public function testTheCapAppliesPerGroup(): void {
		$out = $this->collect(self::records(), ['groupBy' => 'project.key', 'cap' => 2]);

		$this->assertSame([2, 1], array_column($out, 'count'));
	}

	public function testNothingArrivingRunsNothingUnlessAnEmptyListIsAskedFor(): void {
		$this->assertSame([], $this->collect([]));
		$this->assertSame([['items' => [], 'count' => 0]], $this->collect([], ['emitEmpty' => true]));
		$this->assertSame([], $this->collect([], ['emitEmpty' => true, 'groupBy' => 'project.key']));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedConfigs(): array {
		return [
			'zero cap' => [['cap' => 0]],
			'text cap' => [['cap' => 'many']],
			'unknown cap policy' => [['onCap' => 'wrap']],
			'emitEmpty as text' => [['emitEmpty' => 'yes']],
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAnUnrunnableConfigurationIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($config);
	}

	public function testTheNodeIsSideEffectFree(): void {
		$this->assertInstanceOf(IFlowSideEffectFree::class, $this->node);
		$this->assertSame('openregister.collect', $this->node->getId());
		$this->assertSame(['into', 'groupBy', 'cap', 'onCap', 'emitEmpty'], array_column($this->node->configForm(), 'key'));
	}
}
