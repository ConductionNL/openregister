<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The start side of a flow run: the acting-identity scope, the walk's start and a direct node call.
 *
 * @spec openspec/specs/flow-engine-consumer-seams/spec.md#requirement-a-contributed-node-executes-under-the-runs-acting-identity
 */
final class FlowRunStartParts {
	/**
	 * The acting-identity scope, once resolved; see {@see identityScope()}.
	 *
	 * @var FlowRunAsScope|null
	 */
	private ?FlowRunAsScope $runAsScope = null;

	/**
	 * Whether the lazy resolution above has been attempted. A separate flag because
	 * null is also a valid outcome: a harness container that cannot build the scope
	 * answers null once rather than being asked on every step.
	 *
	 * @var boolean
	 */
	private bool $runAsScopeResolved = false;

	/**
	 * Constructor.
	 *
	 * @param FlowRunRecords      $records   The step history, flow state and run guards.
	 * @param FlowRunWalkServices $walk      The step types.
	 * @param LoggerInterface     $logger    The logger.
	 * @param ContainerInterface  $container Lazily resolves the acting-identity scope.
	 */
	public function __construct(
		private readonly FlowRunRecords $records,
		private readonly FlowRunWalkServices $walk,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The dispatchers and the walk's start, with the acting-identity scope.
	 *
	 * @return FlowRunStartBuilder The builder.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function starts(): FlowRunStartBuilder {
		return new FlowRunStartBuilder(registry: $this->walk->registry, scope: $this->identityScope());
	}//end starts()

	/**
	 * Builds the context a node is dispatched with.
	 *
	 * @return FlowNodeContext The builder.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function nodeContext(): FlowNodeContext {
		return new FlowNodeContext(history: $this->records->stepHistory(), state: $this->records->flowState());
	}//end nodeContext()

	/**
	 * A direct call of one node, outside a walk.
	 *
	 * @return FlowDirectNodeCall The call.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function directNodeCall(): FlowDirectNodeCall {
		return new FlowDirectNodeCall(dispatchers: $this->starts(), history: $this->records->stepHistory(), logger: $this->logger);
	}//end directNodeCall()

	/**
	 * The engine's starting point for a pass with the run's node context attached.
	 *
	 * @param FlowRunPass $pass     The run, its pinned flow document and subject.
	 * @param bool        $resuming Whether the run resumes rather than starts.
	 *
	 * @return FlowRunStart The start, before its streams are attached.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function contextualStart(FlowRunPass $pass, bool $resuming): FlowRunStart {
		$guard = $this->records->guards()->guardFor(run: $pass->run, flow: $pass->flow);
		$context = $this->nodeContext()->forNode(run: $pass->run, guard: $guard);
		$context['resuming'] = $resuming;
		(new FlowRunEvents())->seed(context: $context, flow: $pass->flow);

		return $this->starts()->startFor(pass: $pass, guard: $guard)->withContext(context: $context);
	}//end contextualStart()

	/**
	 * The acting-identity scope for the dispatchers built here.
	 *
	 * Resolved from the container, and lazily, because most of what a run service does
	 * (queueing, listing, signalling) never dispatches a node. A container that cannot
	 * build one (the unit harness) answers null, and the dispatcher then runs nodes bare;
	 * every production container can build it.
	 *
	 * @return FlowRunAsScope|null The scope, or null when the container cannot build one.
	 *
	 * @spec openspec/specs/flow-engine-consumer-seams/spec.md#requirement-a-contributed-node-executes-under-the-runs-acting-identity
	 */
	public function identityScope(): ?FlowRunAsScope {
		if ($this->runAsScopeResolved === true) {
			return $this->runAsScope;
		}

		$this->runAsScopeResolved = true;

		try {
			$scope = $this->container->get(FlowRunAsScope::class);
			if ($scope instanceof FlowRunAsScope === true) {
				$this->runAsScope = $scope;
			}
		} catch (Throwable $e) {
			$this->runAsScope = null;
		}

		return $this->runAsScope;
	}//end identityScope()
}//end class
