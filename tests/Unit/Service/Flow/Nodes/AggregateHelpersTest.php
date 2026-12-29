<?php

/**
 * The aggregate step's helpers: AggregateConfig (decode, validate), AggregateReducers (group, reduce) and AggregateRanges (date runs).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateConfig;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateRanges;
use OCA\OpenRegister\Service\Flow\Nodes\AggregateReducers;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md#requirement-an-aggregate-step-groups-items-and-reduces-each-group-to-one-item-g-or7
 */
class AggregateHelpersTest extends TestCase {

	private AggregateConfig $config;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));
		$this->config = new AggregateConfig($l10n);
	}

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return array<string, mixed>
	 */
	private function item(array $json): array {
		return [FlowItems::JSON => $json];
	}

	public function testDecodedTurnsJsonTextIntoArraysAndDropsBlankText(): void {
		$decoded = AggregateConfig::decoded(['groupBy' => '["a"]', 'reducers' => '  ', 'other' => '["x"]']);

		$this->assertSame(['groupBy' => ['a'], 'other' => '["x"]'], $decoded);
		$this->assertSame(['groupBy' => 'not json'], AggregateConfig::decoded(['groupBy' => 'not json']));
		$this->assertSame(['groupBy' => ['b']], AggregateConfig::decoded(['groupBy' => ['b']]));
	}

	public function testAValidConfigPasses(): void {
		$this->config->validate(['customer'], [
			'total'  => ['op' => 'sum', 'path' => 'amount'],
			'n'      => ['op' => 'count'],
			'all'    => ['op' => 'collect'],
			'spells' => ['op' => 'ranges', 'dateField' => 'date', 'gapDays' => 0],
		]);
		$this->addToAssertionCount(1);
	}

	/**
	 * @return array<string, array{mixed, mixed, string}>
	 */
	public static function invalid(): array {
		return [
			'groupBy not a list'      => [['a' => 'x'], ['n' => ['op' => 'count']], '"groupBy" is a list of field paths.'],
			'groupBy not an array'    => ['customer', ['n' => ['op' => 'count']], '"groupBy" is a list of field paths.'],
			'groupBy blank path'      => [[' '], ['n' => ['op' => 'count']], '"groupBy" holds only non-empty field paths.'],
			'groupBy non-string path' => [[3], ['n' => ['op' => 'count']], '"groupBy" holds only non-empty field paths.'],
			'no reducers'             => [[], [], 'An aggregate step needs "reducers"'],
			'reducers a list'         => [[], [['op' => 'count']], 'An aggregate step needs "reducers"'],
			'unknown op'              => [[], ['x' => ['op' => 'avg']], 'Reducer "x" needs an "op": one of sum, min, max, count, collect, ranges.'],
			'reducer not an array'    => [[], ['x' => 'sum'], 'Reducer "x" needs an "op"'],
			'sum without path'        => [[], ['x' => ['op' => 'sum']], 'Reducer "x" (sum) needs "path".'],
			'ranges without date'     => [[], ['x' => ['op' => 'ranges', 'path' => 'p']], 'Reducer "x" (ranges) needs "dateField".'],
			'negative gap'            => [[], ['x' => ['op' => 'ranges', 'dateField' => 'd', 'gapDays' => -1]], 'Reducer "x": "gapDays" is a whole number of days, 0 or more.'],
			'fractional gap'          => [[], ['x' => ['op' => 'ranges', 'dateField' => 'd', 'gapDays' => 1.5]], '"gapDays" is a whole number'],
		];
	}

	#[DataProvider('invalid')]
	public function testAnInvalidConfigIsRefusedWithItsReason(mixed $groupBy, mixed $reducers, string $message): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage($message);

		$this->config->validate($groupBy, $reducers);
	}

	public function testGroupsKeepTheirKeyAndTheFirstItemsPosition(): void {
		$groups = (new AggregateReducers())->groups([
			5 => $this->item(['c' => 'a', 'v' => 1]),
			9 => $this->item(['c' => 'b', 'v' => 2]),
			2 => $this->item(['c' => 'a', 'v' => 3]),
		], ['c']);

		$this->assertCount(2, $groups);
		$this->assertSame(['c' => 'a'], $groups[0]['key']);
		$this->assertSame(0, $groups[0]['first']);
		$this->assertSame([['c' => 'a', 'v' => 1], ['c' => 'a', 'v' => 3]], $groups[0]['records']);
		$this->assertSame(1, $groups[1]['first']);
	}

	public function testReduceAppliesEveryOperation(): void {
		$group = [
			'key'     => ['customer.id' => 7],
			'records' => [
				['amount' => 1.234, 'tag' => 'x', 'when' => '2026-01-01'],
				['amount' => '2', 'tag' => 'y', 'when' => '2026-01-02'],
				['amount' => 'n/a', 'tag' => 'x'],
				['tag' => ['nested']],
			],
		];

		$record = (new AggregateReducers())->reduce($group, [
			'total'   => ['op' => 'sum', 'path' => 'amount', 'round' => 1],
			'raw'     => ['op' => 'sum', 'path' => 'amount'],
			'low'     => ['op' => 'min', 'path' => 'amount'],
			'high'    => ['op' => 'max', 'path' => 'amount'],
			'lowTag'  => ['op' => 'min', 'path' => 'tag'],
			'items'   => ['op' => 'count'],
			'dated'   => ['op' => 'count', 'path' => 'when'],
			'tags'    => ['op' => 'collect', 'path' => 'tag', 'unique' => true],
			'allTags' => ['op' => 'collect', 'path' => 'tag'],
		]);

		$this->assertSame(['id' => 7], $record['customer']);
		$this->assertSame(3.2, $record['total']);
		$this->assertEqualsWithDelta(3.234, $record['raw'], 0.0001);
		$this->assertSame(1.234, $record['low']);
		$this->assertSame('n/a', $record['high']);
		$this->assertSame('x', $record['lowTag']);
		$this->assertSame(4, $record['items']);
		$this->assertSame(2, $record['dated']);
		$this->assertSame(['x', 'y', ['nested']], $record['tags']);
		$this->assertSame(['x', 'y', 'x', ['nested']], $record['allTags']);
	}

	public function testCollectWithoutAPathCollectsTheRecords(): void {
		$record = (new AggregateReducers())->reduce(['key' => [], 'records' => [['a' => 1]]], ['all' => ['op' => 'collect']]);

		$this->assertSame([['a' => 1]], $record['all']);
	}

	public function testRangesJoinDaysWithinTheGapAndSumTheValue(): void {
		$records = [
			['d' => '2026-01-05T10:00:00Z', 'h' => '2'],
			['d' => '2026-01-01', 'h' => 1.25],
			['d' => '2026-01-02', 'h' => 'none'],
			['d' => '2026-01-04', 'h' => 4],
			['d' => 'yesterday', 'h' => 9],
			['h' => 9],
		];

		$ranges = (new AggregateReducers())->reduce(['key' => [], 'records' => $records], [
			'spells' => ['op' => 'ranges', 'dateField' => 'd', 'valueField' => 'h', 'gapDays' => 1, 'round' => 0],
		])['spells'];

		$this->assertSame([
			['start' => '2026-01-01', 'end' => '2026-01-02', 'count' => 2, 'sum' => 1.0],
			['start' => '2026-01-04', 'end' => '2026-01-05', 'count' => 2, 'sum' => 6.0],
		], $ranges);
	}

	public function testRangesWithoutAValueFieldCountOnlyAndAZeroGapSplitsEveryDay(): void {
		$ranges = (new AggregateRanges())->ranges([['d' => '2026-01-01'], ['d' => '2026-01-01'], ['d' => '2026-01-02']], ['dateField' => 'd']);

		$this->assertSame([
			['start' => '2026-01-01', 'end' => '2026-01-01', 'count' => 2],
			['start' => '2026-01-02', 'end' => '2026-01-02', 'count' => 1],
		], $ranges);
	}

	public function testAnUnparseableDateStartsANewRange(): void {
		$ranges = (new AggregateRanges())->ranges([['d' => '2026-01-01'], ['d' => '2026-99-99']], ['dateField' => 'd', 'gapDays' => 400]);

		$this->assertCount(2, $ranges);
	}

	public function testARecordWithoutADateIsLeftOutAndANonNumericValueAddsNothing(): void {
		$records = [['d' => '2026-01-01', 'h' => 2], ['h' => 50], ['d' => '2026-01-02', 'h' => 'n/a']];
		$ranges  = (new AggregateRanges())->ranges($records, ['dateField' => 'd', 'valueField' => ' h ', 'gapDays' => 1]);

		$this->assertCount(1, $ranges);
		$this->assertSame('2026-01-01', $ranges[0]['start']);
		$this->assertSame('2026-01-02', $ranges[0]['end']);
		$this->assertSame(2, $ranges[0]['count']);
		$this->assertEqualsWithDelta(2.0, $ranges[0]['sum'], 0.0001);
	}
}
