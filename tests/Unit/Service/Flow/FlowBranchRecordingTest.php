<?php

/**
 * Items record the branch they arrived over, and the steps after a merge keep it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowFiring;
use OCA\OpenRegister\Service\Flow\FlowItemPlacement;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ItemFiring;
use OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNode;
use OCA\OpenRegister\Service\Flow\Nodes\JoinNode;
use OCA\OpenRegister\Service\Flow\Nodes\MergeNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Transition;

/**
 * Branch recording, merge and join outputs, anti-join sides, token counts.
 */
class FlowBranchRecordingTest extends TestCase {

	/**
	 * The l10n double.
	 */
	private IL10N $l10n;

	protected function setUp(): void {
		parent::setUp();
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
	}//end setUp()

	/**
	 * An item on a branch.
	 *
	 * @param array  $json   The record.
	 * @param string $branch The branch.
	 *
	 * @return array The item.
	 */
	private static function on(array $json, string $branch): array {
		return FlowItems::onBranch(item: FlowItems::item(json: $json), branch: $branch);
	}//end on()

	public function testItemsLandingOnAMergeRecordTheirBranchAndOthersDoNot(): void {
		$placed = (new FlowItemPlacement())->advance(
			firing: (new ItemFiring(
				transition: new Transition('a', ['a'], ['meet', 'solo']),
				items: [FlowItems::item(json: ['n' => 1])],
				taken: ['meet', 'solo']
			))->withBranches(branches: ['meet' => 'left']),
			placeItems: ['a' => [FlowItems::item(json: ['n' => 1])]]
		);

		$this->assertSame('left', FlowItems::branchOf(member: $placed['meet'][0]));
		$this->assertNull(FlowItems::branchOf(member: $placed['solo'][0]));
	}//end testItemsLandingOnAMergeRecordTheirBranchAndOthersDoNot()

	public function testABranchSurvivesNormalisation(): void {
		$items = FlowItems::normalise(value: [self::on(['n' => 1], 'left'), ['n' => 2]]);

		$this->assertSame('left', FlowItems::branchOf(member: $items[0]));
		$this->assertArrayNotHasKey(FlowItems::BRANCH, $items[1]);
	}//end testABranchSurvivesNormalisation()

	public function testAMergeKeepsEachItemsBranchAndWritesTheBranchField(): void {
		$merge = new MergeNode($this->l10n, $this->createMock(IURLGenerator::class));
		$items = [self::on(['k' => 'a'], 'left'), self::on(['k' => 'a'], 'right'), self::on(['k' => 'b'], 'right')];

		$appended = $merge->execute(new FlowNodeCall(items: $items, config: [], context: []));
		$this->assertSame(['left', 'right', 'right'], array_map(static fn (array $i): ?string => FlowItems::branchOf(member: $i), $appended));
		$this->assertArrayNotHasKey('_branch', $appended[0]['json'], 'nothing is written into the record without branchField');

		$byKey = $merge->execute(new FlowNodeCall(items: $items, config: ['mode' => 'mergeByKey', 'key' => 'k', 'branchField' => 'from'], context: []));
		$this->assertSame(['left', 'right'], $byKey[0]['json']['from'], 'a record merged from two branches lists both');
		$this->assertNull(FlowItems::branchOf(member: $byKey[0]));
		$this->assertSame('right', $byKey[1]['json']['from']);
		$this->assertSame('right', FlowItems::branchOf(member: $byKey[1]));

		$unique = $merge->execute(new FlowNodeCall(items: $items, config: ['mode' => 'unique', 'key' => 'k', 'branchField' => 'meta.from'], context: []));
		$this->assertSame('left', $unique[0]['json']['meta']['from']);
	}//end testAMergeKeepsEachItemsBranchAndWritesTheBranchField()

	public function testAJoinWritesTheBranchFieldForPassedOnAndMergedRecords(): void {
		$join  = new JoinNode($this->l10n, $this->createMock(IURLGenerator::class));
		$items = [self::on(['case' => ['uuid' => 'u1'], 'a' => 1], 'source'), self::on(['case' => ['uuid' => 'u1'], 'b' => 2], 'register')];

		$passed = $join->execute(new FlowNodeCall(items: $items, config: ['branchField' => 'side'], context: []));
		$this->assertSame(['source', 'register'], array_column(array_column($passed, 'json'), 'side'));

		$merged = $join->execute(new FlowNodeCall(items: $items, config: ['key' => 'case.uuid', 'branchField' => 'side'], context: []));
		$this->assertCount(1, $merged);
		$this->assertSame(['source', 'register'], $merged[0]['json']['side']);
	}//end testAJoinWritesTheBranchFieldForPassedOnAndMergedRecords()

	/**
	 * An anti-join without a side field splits its items on the recorded branch.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-an-anti-join-after-a-merge-needs-no-side-field
	 *
	 * @return void
	 */
	public function testAnAntiJoinWithoutASideFieldSplitsOnTheBranch(): void {
		$antiJoin = new AntiJoinNode($this->l10n, $this->createMock(IURLGenerator::class));
		$config   = ['leftKey' => 'k', 'rightValue' => 'stored'];
		$antiJoin->validateConfig($config);

		$out = $antiJoin->execute(new FlowNodeCall(
			items: [self::on(['k' => 'a'], 'listed'), self::on(['k' => 'b'], 'listed'), self::on(['k' => 'a'], 'stored')],
			config: $config,
			context: []
		));

		$this->assertSame(['b'], array_column(array_column($out, 'json'), 'k'));
	}//end testAnAntiJoinWithoutASideFieldSplitsOnTheBranch()

	public function testAnAntiJoinWithASideFieldStillReadsTheRecord(): void {
		$antiJoin = new AntiJoinNode($this->l10n, $this->createMock(IURLGenerator::class));
		$out      = $antiJoin->execute(new FlowNodeCall(
			items: [self::on(['k' => 'a', 'side' => 'jira'], 'x'), self::on(['k' => 'a', 'side' => 'case'], 'x'), self::on(['k' => 'c', 'side' => 'case'], 'x')],
			config: ['leftKey' => 'k', 'sideField' => 'side', 'rightValue' => 'jira'],
			context: []
		));

		$this->assertSame(['c'], array_column(array_column($out, 'json'), 'k'));
	}//end testAnAntiJoinWithASideFieldStillReadsTheRecord()

	/**
	 * A firing takes one token per stream on its place, and at least one.
	 *
	 * @spec openspec/specs/flow-token-semantics/spec.md#scenario-arrivals-merged-into-one-firing-leave-no-token-behind
	 *
	 * @return void
	 */
	public function testAFiringTakesAtLeastOneTokenAndEveryFoldedOne(): void {
		$firing = new FlowFiring(streamId: 's', transition: 'm', froms: ['m'], taken: ['after']);

		$this->assertSame(1, $firing->tokensTakenFrom(place: 'm'));
		$this->assertSame(3, $firing->withTokensTaken(tokensTaken: ['m' => 3])->tokensTakenFrom(place: 'm'));
		$this->assertSame(1, $firing->withTokensTaken(tokensTaken: ['m' => 0])->tokensTakenFrom(place: 'm'));
	}//end testAFiringTakesAtLeastOneTokenAndEveryFoldedOne()
}//end class
