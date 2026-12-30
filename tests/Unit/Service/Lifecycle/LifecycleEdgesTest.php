<?php

/**
 * TransitionDispatch reads its edges-mode resolver and verdicts from one LifecycleEdges value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdges;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeVerdicts;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistryInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The edges a dispatch is given are the edges its engine reads.
 */
class LifecycleEdgesTest extends TestCase {

	/**
	 * A dispatch with the given edges.
	 *
	 * @param LifecycleEdges|null $edges The edges, or none.
	 *
	 * @return TransitionDispatch
	 */
	private function dispatch(?LifecycleEdges $edges): TransitionDispatch {
		return new TransitionDispatch(
			eventDispatcher: $this->createMock(originalClassName: IEventDispatcher::class),
			writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()),
			providerRegistry: $this->createMock(originalClassName: LifecycleActionProviderRegistry::class),
			edges: $edges
		);
	}//end dispatch()

	public function testTheDispatchExposesTheResolverAndVerdictsItWasGiven(): void {
		$resolver = new LifecycleEdgeResolver(container: $this->createMock(originalClassName: ContainerInterface::class), logger: $this->createMock(originalClassName: LoggerInterface::class));
		$verdicts = new LifecycleEdgeVerdicts(guards: $this->createMock(originalClassName: LifecycleGuardRegistryInterface::class), logger: $this->createMock(originalClassName: LoggerInterface::class));

		$dispatch = $this->dispatch(edges: new LifecycleEdges(resolver: $resolver, verdicts: $verdicts));

		$this->assertSame(expected: $resolver, actual: $dispatch->edgeResolver);
		$this->assertSame(expected: $verdicts, actual: $dispatch->edgeVerdicts);
	}//end testTheDispatchExposesTheResolverAndVerdictsItWasGiven()

	public function testOnlyTheResolverLeavesTheVerdictsOut(): void {
		$resolver = new LifecycleEdgeResolver(container: $this->createMock(originalClassName: ContainerInterface::class), logger: $this->createMock(originalClassName: LoggerInterface::class));

		$dispatch = $this->dispatch(edges: new LifecycleEdges(resolver: $resolver));

		$this->assertSame(expected: $resolver, actual: $dispatch->edgeResolver);
		$this->assertNull(actual: $dispatch->edgeVerdicts);
	}//end testOnlyTheResolverLeavesTheVerdictsOut()

	public function testWithoutEdgesTheDispatchHasNeither(): void {
		$dispatch = $this->dispatch(edges: null);

		$this->assertNull(actual: $dispatch->edgeResolver);
		$this->assertNull(actual: $dispatch->edgeVerdicts);
	}//end testWithoutEdgesTheDispatchHasNeither()
}//end class
