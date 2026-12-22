<?php

/**
 * The aggregate node: grouping, every reducer, and the refusals.
 *
 * The leave and prepaid-card scenarios are synthetic ports of the cases a
 * leave and a balance sync need: day bookings merged into periods that bridge
 * a weekend, and bundles summed into a balance per card.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use PHPUnit\Framework\Attributes\DataProvider;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */
class AggregateNodeTest extends TestCase {

	private AggregateNode $node;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $t, array $p = []): string => vsprintf($t, $p)
		);
		$this->node = new AggregateNode($l10n, $this->createMock(IURLGenerator::class));
	}

	/**
	 * @param list<array<string, mixed>> $records
	 *
	 * @return list<array<string, mixed>>
	 */
	private function aggregate(array $records, array $config): array {
		$items = array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
		$out   = $this->node->execute(new FlowNodeCall(items: $items, config: $config, context: []));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	private static function booking(string $person, string $day, float $hours, string $type): array {
		return ['person' => ['id' => $person], 'day' => $day, 'hours' => $hours, 'type' => $type];
	}

	public function testDayBookingsBecomePeriodsThatBridgeAWeekend(): void {
		$records = [
			self::booking('p-1', '2026-01-09', 8.0, 'holiday'),
			self::booking('p-1', '2026-01-12', 8.0, 'holiday'),
			self::booking('p-1', '2026-01-20', 4.0, 'holiday'),
			self::booking('p-1', '2026-01-13', 8.0, 'sick'),
			self::booking('p-2', '2026-02-02T09:00:00+01:00', 8.0, 'holiday'),
		];

		$out = $this->aggregate($records, [
			'groupBy' => ['person.id', 'type'],
			'reducers' => ['periods' => ['op' => 'ranges', 'dateField' => 'day', 'valueField' => 'hours', 'gapDays' => 3]],
		]);

		$this->assertSame([
			[
				'person' => ['id' => 'p-1'],
				'type' => 'holiday',
				'periods' => [
					['start' => '2026-01-09', 'end' => '2026-01-12', 'count' => 2, 'sum' => 16.0],
					['start' => '2026-01-20', 'end' => '2026-01-20', 'count' => 1, 'sum' => 4.0],
				],
			],
			[
				'person' => ['id' => 'p-1'],
				'type' => 'sick',
				'periods' => [['start' => '2026-01-13', 'end' => '2026-01-13', 'count' => 1, 'sum' => 8.0]],
			],
			[
				'person' => ['id' => 'p-2'],
				'type' => 'holiday',
				'periods' => [['start' => '2026-02-02', 'end' => '2026-02-02', 'count' => 1, 'sum' => 8.0]],
			],
		], $out);
	}

	public function testAGapLongerThanTheBridgeSplitsTheRangeInDateOrder(): void {
		$out = $this->aggregate(
			[['day' => '2026-03-09'], ['day' => '2026-03-02'], ['day' => '2026-03-05'], ['day' => 'not a date'], ['other' => 1]],
			['groupBy' => [], 'reducers' => ['ranges' => ['op' => 'ranges', 'dateField' => 'day', 'gapDays' => 3]]]
		);

		$this->assertSame([
			['ranges' => [
				['start' => '2026-03-02', 'end' => '2026-03-05', 'count' => 2],
				['start' => '2026-03-09', 'end' => '2026-03-09', 'count' => 1],
			]],
		], $out);
	}

	public function testWithoutAGapOnlyTheSameDayMerges(): void {
		$out = $this->aggregate(
			[['day' => '2026-03-02'], ['day' => '2026-03-02'], ['day' => '2026-03-03']],
			['reducers' => ['r' => ['op' => 'ranges', 'dateField' => 'day']]]
		);

		$this->assertSame([['start' => '2026-03-02', 'end' => '2026-03-02', 'count' => 2], ['start' => '2026-03-03', 'end' => '2026-03-03', 'count' => 1]], $out[0]['r']);
	}

	public function testPrepaidBundlesBecomeABalancePerCard(): void {
		$bundles = [
			['card' => 'CARD-OPEN', 'issue' => 'B-2', 'hours' => 40, 'date' => '2025-03-01'],
			['card' => 'CARD-OPEN', 'issue' => 'B-1', 'hours' => 25.5, 'date' => '2025-01-15'],
			['card' => 'CARD-OPEN', 'issue' => 'B-3', 'hours' => -2.5, 'date' => '2025-04-01'],
			['card' => 'CARD-CLOSED', 'issue' => 'B-4', 'hours' => 10, 'date' => '2024-11-02'],
			['card' => 'CARD-OPEN', 'issue' => 'B-6', 'hours' => null, 'date' => '2025-02-03'],
		];

		$out = $this->aggregate($bundles, [
			'groupBy' => ['card'],
			'reducers' => [
				'purchased' => ['op' => 'sum', 'path' => 'hours', 'round' => 2],
				'bundles' => ['op' => 'count', 'path' => 'hours'],
				'items' => ['op' => 'count'],
				'firstDate' => ['op' => 'min', 'path' => 'date'],
				'lastDate' => ['op' => 'max', 'path' => 'date'],
				'smallest' => ['op' => 'min', 'path' => 'hours'],
				'references' => ['op' => 'collect', 'path' => 'issue'],
			],
		]);

		$this->assertSame([
			[
				'card' => 'CARD-OPEN',
				'purchased' => 63.0,
				'bundles' => 3,
				'items' => 4,
				'firstDate' => '2025-01-15',
				'lastDate' => '2025-04-01',
				'smallest' => -2.5,
				'references' => ['B-2', 'B-1', 'B-3', 'B-6'],
			],
			[
				'card' => 'CARD-CLOSED',
				'purchased' => 10.0,
				'bundles' => 1,
				'items' => 1,
				'firstDate' => '2024-11-02',
				'lastDate' => '2024-11-02',
				'smallest' => 10,
				'references' => ['B-4'],
			],
		], $out);
	}

	public function testNumbersCompareAsNumbersAndCollectCanDropRepeats(): void {
		$out = $this->aggregate(
			[['n' => '9', 't' => 'a'], ['n' => 10, 't' => 'a'], ['n' => '2', 't' => 'b']],
			['reducers' => [
				'max' => ['op' => 'max', 'path' => 'n'],
				'tags' => ['op' => 'collect', 'path' => 't', 'unique' => true],
				'records' => ['op' => 'collect'],
			]]
		);

		$this->assertSame(10, $out[0]['max']);
		$this->assertSame(['a', 'b'], $out[0]['tags']);
		$this->assertCount(3, $out[0]['records']);
	}

	public function testAGroupWithoutValuesStillCarriesEveryField(): void {
		$out = $this->aggregate([['x' => 1]], ['reducers' => [
			's' => ['op' => 'sum', 'path' => 'missing'],
			'm' => ['op' => 'min', 'path' => 'missing'],
			'c' => ['op' => 'collect', 'path' => 'missing'],
		]]);

		$this->assertSame([['s' => 0.0, 'm' => null, 'c' => []]], $out);
	}

	public function testJsonTextFromTheEditorIsRead(): void {
		$out = $this->aggregate([['k' => 'a'], ['k' => 'a'], ['k' => 'b']], ['groupBy' => '["k"]', 'reducers' => '{"n": {"op": "count"}}']);

		$this->assertSame([['k' => 'a', 'n' => 2], ['k' => 'b', 'n' => 1]], $out);
		$this->assertSame([['n' => 3]], $this->aggregate([['k' => 'a'], ['k' => 'a'], ['k' => 'b']], ['groupBy' => '', 'reducers' => '{"n": {"op": "count"}}']));
	}

	public function testNoItemsGiveNoGroups(): void {
		$this->assertSame([], $this->aggregate([], ['groupBy' => ['a'], 'reducers' => ['c' => ['op' => 'count']]]));
	}

	public function testTheNodeIsSideEffectFree(): void {
		$this->assertInstanceOf(IFlowSideEffectFree::class, $this->node);
		$this->assertSame('openregister.aggregate', $this->node->getId());
		$this->assertSame(['groupBy', 'reducers'], $this->node->configKeys());
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedConfigs(): array {
		return [
			'no reducers' => [['groupBy' => ['a']]],
			'reducers as list' => [['reducers' => [['op' => 'sum']]]],
			'unknown op' => [['reducers' => ['m' => ['op' => 'median', 'path' => 'a']]]],
			'sum without path' => [['reducers' => ['s' => ['op' => 'sum']]]],
			'ranges without date' => [['reducers' => ['r' => ['op' => 'ranges']]]],
			'negative gap' => [['reducers' => ['r' => ['op' => 'ranges', 'dateField' => 'd', 'gapDays' => -1]]]],
			'groupBy not a list' => [['groupBy' => 'a', 'reducers' => ['c' => ['op' => 'count']]]],
			'blank group path' => [['groupBy' => [''], 'reducers' => ['c' => ['op' => 'count']]]],
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAConfigTheStepCannotComputeIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($config);
	}

	public function testARefusedConfigAlsoFailsTheRun(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->aggregate([['a' => 1]], ['reducers' => ['m' => ['op' => 'median']]]);
	}
}
