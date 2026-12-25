<?php

/**
 * The shipped nodes report the kind and category they declare.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-node-taxonomy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeTaxonomyResolver;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\AwaitSignalNode;
use OCA\OpenRegister\Service\Flow\Nodes\SwitchNode;
use OCA\OpenRegister\Service\Flow\Nodes\UserTaskNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Asserts the real nodes' declarations through the resolver the catalogue uses.
 */
class FlowNodeTaxonomyRealNodesTest extends TestCase {

	/**
	 * The resolver under test.
	 *
	 * @return FlowNodeTaxonomyResolver The resolver.
	 */
	private function resolver(): FlowNodeTaxonomyResolver {
		return new FlowNodeTaxonomyResolver($this->createMock(LoggerInterface::class));
	}//end resolver()

	/**
	 * A user task, built without its collaborators (the taxonomy needs none).
	 *
	 * @return IFlowNode The node.
	 */
	private function userTask(): IFlowNode {
		return (new ReflectionClass(UserTaskNode::class))->newInstanceWithoutConstructor();
	}//end userTask()

	/**
	 * An await-signal node.
	 *
	 * @return IFlowNode The node.
	 */
	private function awaitSignal(): IFlowNode {
		return new AwaitSignalNode($this->createMock(IL10N::class), $this->createMock(IURLGenerator::class));
	}//end awaitSignal()

	/**
	 * The catalogue reports `userTask` for user-task and `gateway` for switch.
	 *
	 * @return void
	 */
	public function testTheCatalogReportsAKindForANodeThatDeclaresOne(): void {
		$this->assertSame('openregister.user-task', $this->userTask()->getId());
		$this->assertSame('userTask', $this->resolver()->kindOf($this->userTask()));

		$switch = (new ReflectionClass(SwitchNode::class))->newInstanceWithoutConstructor();
		$this->assertSame('openregister.switch', $switch->getId());
		$this->assertSame('gateway', $this->resolver()->kindOf($switch));
	}//end testTheCatalogReportsAKindForANodeThatDeclaresOne()

	/**
	 * user-task and await-signal share the `human` category and keep their own kinds.
	 *
	 * @return void
	 */
	public function testTwoNodesOfOneCategoryHaveDifferentKinds(): void {
		$resolver = $this->resolver();

		$this->assertSame('human', $resolver->categoryOf($this->userTask()));
		$this->assertSame('human', $resolver->categoryOf($this->awaitSignal()));
		$this->assertSame('userTask', $resolver->kindOf($this->userTask()));
		$this->assertSame('receiveTask', $resolver->kindOf($this->awaitSignal()));
	}//end testTwoNodesOfOneCategoryHaveDifferentKinds()
}//end class
