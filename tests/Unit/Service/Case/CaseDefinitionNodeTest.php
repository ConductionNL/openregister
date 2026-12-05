<?php

/**
 * One node of a case plan definition: its type, the rules each type obeys, its flow and its children.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\CaseDefinitionNode;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CaseDefinitionNode.
 */
class CaseDefinitionNodeTest extends TestCase {

	/**
	 * A node reads its key and type.
	 *
	 * @return void
	 */
	public function testANodeReadsItsKeyAndType(): void {
		$node = new CaseDefinitionNode(node: ['key' => 'intake', 'type' => 'stage'], path: 'items[0]');

		$this->assertSame(expected: 'intake', actual: $node->key);
		$this->assertSame(expected: 'stage', actual: $node->type);
		$this->assertSame(expected: ['key' => 'intake', 'type' => 'stage'], actual: $node->node);
	}//end testANodeReadsItsKeyAndType()

	/**
	 * An unknown or missing type is refused, naming the path, the key and the known types.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeIsRefused(): void {
		$this->expectException(exception: CaseValidationException::class);
		$this->expectExceptionMessage(message: "items[2] ('besluit') has type 'decision'; expected one of stage, humanTask, processTask, milestone.");

		new CaseDefinitionNode(node: ['key' => 'besluit', 'type' => 'decision'], path: 'items[2]');
	}//end testAnUnknownTypeIsRefused()

	/**
	 * A discretionary milestone is refused.
	 *
	 * @return void
	 */
	public function testADiscretionaryMilestoneIsRefused(): void {
		$this->expectExceptionMessage(message: "'besloten' is a milestone and cannot be discretionary");

		$this->node(type: 'milestone', extra: ['discretionary' => true])->validateTypeRules();
	}//end testADiscretionaryMilestoneIsRefused()

	/**
	 * A leaf with children is refused; a stage may nest.
	 *
	 * @return void
	 */
	public function testOnlyAStageNests(): void {
		$this->node(type: 'stage', extra: ['children' => []])->validateTypeRules();

		$this->expectExceptionMessage(message: "'besloten' is a humanTask and cannot contain children; only a stage nests.");
		$this->node(type: 'humanTask', extra: ['children' => []])->validateTypeRules();
	}//end testOnlyAStageNests()

	/**
	 * A human task binding a flow is refused; a process task may.
	 *
	 * @return void
	 */
	public function testOnlyAProcessTaskLeafBindsAFlow(): void {
		$this->node(type: 'processTask', extra: ['flow' => 'besluit-publiceren'])->validateTypeRules();
		$this->node(type: 'milestone', extra: ['discretionary' => false])->validateTypeRules();

		$this->expectExceptionMessage(message: "'besloten' is a humanTask and cannot bind a flow");
		$this->node(type: 'humanTask', extra: ['flow' => 'besluit-publiceren'])->validateTypeRules();
	}//end testOnlyAProcessTaskLeafBindsAFlow()

	/**
	 * The bound flow is trimmed; a process task without one is refused, other types may have none.
	 *
	 * @return void
	 */
	public function testTheBoundFlow(): void {
		$this->assertSame(expected: 'publiceren', actual: $this->node(type: 'processTask', extra: ['flow' => ' publiceren '])->boundFlow());
		$this->assertSame(expected: '', actual: $this->node(type: 'stage')->boundFlow());

		$this->expectExceptionMessage(message: "'besloten' is a process task and names no flow");
		$this->node(type: 'processTask', extra: ['flow' => '  '])->boundFlow();
	}//end testTheBoundFlow()

	/**
	 * A stage's children are listed; other types have none.
	 *
	 * @return void
	 */
	public function testAStageListsItsChildren(): void {
		$children = [['key' => 'a', 'type' => 'humanTask']];

		$this->assertSame(expected: $children, actual: $this->node(type: 'stage', extra: ['children' => $children])->stageChildren(flow: ''));
		$this->assertSame(expected: [], actual: $this->node(type: 'stage')->stageChildren(flow: ''));
		$this->assertSame(expected: [], actual: $this->node(type: 'humanTask', extra: ['children' => $children])->stageChildren(flow: ''));
		$this->assertSame(expected: [], actual: $this->node(type: 'stage', extra: ['children' => []])->stageChildren(flow: 'run'));
	}//end testAStageListsItsChildren()

	/**
	 * Children that are not a list are refused.
	 *
	 * @return void
	 */
	public function testChildrenMustBeAList(): void {
		$this->expectExceptionMessage(message: "'besloten'.children must be a list.");

		$this->node(type: 'stage', extra: ['children' => 'a, b'])->stageChildren(flow: '');
	}//end testChildrenMustBeAList()

	/**
	 * A stage bound to a flow cannot also hold children.
	 *
	 * @return void
	 */
	public function testAFlowBoundStageHoldsNoChildren(): void {
		$this->expectExceptionMessage(message: "'besloten' binds a flow and cannot also contain children.");

		$this->node(type: 'stage', extra: ['children' => [['key' => 'a', 'type' => 'humanTask']]])->stageChildren(flow: 'run');
	}//end testAFlowBoundStageHoldsNoChildren()

	/**
	 * A node keyed `besloten` of the given type.
	 *
	 * @param string               $type  The type.
	 * @param array<string, mixed> $extra Further keys.
	 *
	 * @return CaseDefinitionNode
	 */
	private function node(string $type, array $extra=[]): CaseDefinitionNode {
		return new CaseDefinitionNode(node: ['key' => 'besloten', 'type' => $type] + $extra, path: 'items[0]');
	}//end node()
}//end class
