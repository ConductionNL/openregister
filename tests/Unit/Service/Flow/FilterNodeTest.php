<?php

/**
 * FilterNode: only matching items survive, they keep their original input index, and a malformed
 * condition is refused when the flow is saved.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FilterNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionOperators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\FilterNode::class)]
final class FilterNodeTest extends TestCase {

	/**
	 * A condition keeping items whose record has `status: open`.
	 *
	 * @var array<string, mixed>
	 */
	private const OPEN = ['==' => [['var' => 'json.status'], 'open']];

	/**
	 * The node under test.
	 *
	 * @var FilterNode
	 */
	private FilterNode $node;

	/**
	 * Build the node with stub collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->node = new FilterNode($l10n, $this->createMock(IURLGenerator::class));

	}//end setUp()

	/**
	 * Of two items where only the second matches, one item is returned.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md#requirement-filter-keeps-only-matching-items-req-fx-005
	 *
	 * @return void
	 */
	public function testOnlyMatchingItemsSurvive(): void {
		$items = [
			['json' => ['id' => 'a', 'status' => 'closed']],
			['json' => ['id' => 'b', 'status' => 'open']],
		];

		$kept = $this->node->execute(new FlowNodeCall(items: $items, config: ['condition' => self::OPEN], context: []));

		$this->assertCount(1, $kept);
		$this->assertSame(['id' => 'b', 'status' => 'open'], $kept[0]['json']);

	}//end testOnlyMatchingItemsSurvive()

	/**
	 * A survivor is paired to its ORIGINAL input index, not its new position, and keeps its binary.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md#requirement-filter-keeps-only-matching-items-req-fx-005
	 *
	 * @return void
	 */
	public function testSurvivingItemsPointAtTheirOriginalInputIndex(): void {
		$items = [
			['json' => ['status' => 'closed']],
			['json' => ['status' => 'open'], 'binary' => ['file' => ['name' => 'b.pdf']]],
			['json' => ['status' => 'closed']],
			['json' => ['status' => 'open']],
		];

		$kept = $this->node->execute(new FlowNodeCall(items: $items, config: ['condition' => self::OPEN], context: []));

		$this->assertSame(
			[1, 3],
			array_map(static fn (array $item): int => $item['pairedItem']['item'], $kept),
			'output positions 0 and 1 must still point at input items 1 and 3'
		);
		$this->assertSame(['file' => ['name' => 'b.pdf']], $kept[0]['binary']);

	}//end testSurvivingItemsPointAtTheirOriginalInputIndex()

	/**
	 * Matching nothing is a legitimate outcome: the branch's data simply ends.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md#requirement-filter-keeps-only-matching-items-req-fx-005
	 *
	 * @return void
	 */
	public function testMatchingNothingEndsTheBranchData(): void {
		$items = [['json' => ['status' => 'closed']]];

		$this->assertSame(
			[],
			$this->node->execute(new FlowNodeCall(items: $items, config: ['condition' => self::OPEN], context: []))
		);

	}//end testMatchingNothingEndsTheBranchData()

	/**
	 * A numeric comparison keeps only the items above the bound, and nothing when no item is above it.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md#requirement-filter-keeps-only-matching-items-req-fx-005
	 *
	 * @return void
	 */
	public function testANumericComparisonKeepsOnlyTheItemsAboveTheBound(): void {
		$items = [['json' => ['n' => 1]], ['json' => ['n' => 2]], ['json' => ['n' => 3]]];

		$above = $this->node->execute(
			new FlowNodeCall(items: $items, config: ['condition' => ['>' => [['var' => 'json.n'], 1]]], context: [])
		);
		$none  = $this->node->execute(
			new FlowNodeCall(items: $items, config: ['condition' => ['>' => [['var' => 'json.n'], 99]]], context: [])
		);

		$this->assertSame([2, 3], array_column(array_column($above, 'json'), 'n'));
		$this->assertSame(['item' => 1], $above[0]['pairedItem']);
		$this->assertSame([], $none);

	}//end testANumericComparisonKeepsOnlyTheItemsAboveTheBound()

	/**
	 * The condition reads each item's position, so `itemIndex` filters by place in the stream.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md#requirement-expressions-evaluate-against-the-current-item-req-fx-001
	 *
	 * @return void
	 */
	public function testTheConditionSeesEachItemsPosition(): void {
		$items = [['json' => ['n' => 0]], ['json' => ['n' => 1]], ['json' => ['n' => 2]]];
		$last  = ['==' => [['var' => 'itemIndex'], ['-' => [['var' => 'itemCount'], 1]]]];

		$kept = $this->node->execute(new FlowNodeCall(items: $items, config: ['condition' => $last], context: []));

		$this->assertCount(1, $kept);
		$this->assertSame(['n' => 2], $kept[0]['json']);

	}//end testTheConditionSeesEachItemsPosition()

	/**
	 * A condition using an operator nobody registered cannot be evaluated, so it drops the item rather than keeping it.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md#requirement-an-expression-that-cannot-be-evaluated-is-false-req-fx-002
	 *
	 * @return void
	 */
	public function testAnUnevaluableConditionKeepsNothing(): void {
		$items = [['json' => ['status' => 'open']]];

		$this->assertSame(
			[],
			$this->node->execute(
				new FlowNodeCall(items: $items, config: ['condition' => ['noSuchOperator' => [1, 2]]], context: [])
			)
		);

	}//end testAnUnevaluableConditionKeepsNothing()

	/**
	 * A filter whose condition uses an unknown operator is refused when the flow is saved.
	 *
	 * @spec openspec/specs/flow-expressions/spec.md#requirement-expressions-are-validated-when-a-flow-is-saved-req-fx-003
	 *
	 * @return void
	 */
	public function testAMalformedConditionIsRefusedAtSaveTime(): void {
		$this->node->validateConfig(['condition' => self::OPEN]);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('That condition is not a valid expression.');

		$this->node->validateConfig(['condition' => ['noSuchOperator' => [1, 2]]]);

	}//end testAMalformedConditionIsRefusedAtSaveTime()

	/**
	 * A missing or empty condition is refused: a filter without one keeps everything.
	 *
	 * @return void
	 */
	public function testAFilterWithoutAConditionIsRefused(): void {
		foreach ([[], ['condition' => null], ['condition' => []]] as $config) {
			try {
				$this->node->validateConfig($config);
				$this->fail('a filter without a condition was accepted: ' . json_encode($config));
			} catch (UnexpectedValueException $e) {
				$this->assertSame('A filter needs a condition.', $e->getMessage());
			}
		}

	}//end testAFilterWithoutAConditionIsRefused()

	/**
	 * A fixed value is refused, and a template string gets the template hint instead.
	 *
	 * @return void
	 */
	public function testAConstantConditionIsRefusedWithTheRightHint(): void {
		try {
			$this->node->validateConfig(['condition' => '{{ status == "synced" }}']);
			$this->fail('a template string was accepted as a condition');
		} catch (UnexpectedValueException $e) {
			$this->assertStringStartsWith('A filter condition is an expression, not a template.', $e->getMessage());
		}

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('A filter condition must be an expression, not a fixed value');

		$this->node->validateConfig(['condition' => true]);

	}//end testAConstantConditionIsRefusedWithTheRightHint()
}//end class
