<?php

/**
 * Checks a flow run's delegation and parks the run while consent is due.
 *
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

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The delegation side of queueing: whether the run may act as its user now,
 * and parking it awaiting consent when it may not yet.
 *
 * Split from {@see FlowRunService}.
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */
final class FlowRunConsentGate {

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $runs      The run rows.
	 * @param ContainerInterface     $container Lazily resolves the collaborators.
	 * @param LoggerInterface        $logger    The logger.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Re-resolve the delegation the run would act under.
	 *
	 * 🔴 RE-RESOLVE, never trust the definition: a grant can be revoked, expire
	 * or be denied after a schedule is saved and before it fires, and the point
	 * of a revocation is that the next firing stops.
	 *
	 * @param string               $flowId      The flow.
	 * @param string               $trigger     How the run was triggered.
	 * @param array<string, mixed> $attribution The resolved attribution (declaredBy, user).
	 *
	 * @return array<string, mixed>|null What to park the run for, or null when it may run.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function check(string $flowId, string $trigger, array $attribution): ?array {
		return (new FlowDelegationCheck($this->container, $this->logger))->verify(
			run: new DelegatedRun(flowId: $flowId, trigger: $trigger, declaredBy: $attribution['declaredBy'], runAs: $attribution['user'])
		);
	}//end check()

	/**
	 * Park a freshly-inserted run whose delegation is still unanswered.
	 *
	 * Inserted FIRST, then parked. The row has to exist before it can carry a
	 * state, and it holding `queued` for the instant between the two is harmless:
	 * the worker reads in a separate process on a cron tick, not inside this
	 * call.
	 *
	 * Resolved through the container, like every other collaborator on this path.
	 * Not a new fail-open —
	 * {@see FlowDelegationCheck} already resolved the same service to get here.
	 *
	 * @param FlowRun    $run  The inserted run.
	 * @param array|null $park Park instructions, or null when the run may proceed.
	 *
	 * @return FlowRun The run, parked or untouched.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function parkIfAwaiting(FlowRun $run, ?array $park): FlowRun {
		if ($park === null) {
			return $run;
		}

		$parking = new FlowConsentParking(
			runs: $this->runs,
			delegation: $this->container->get(DelegationVerdictsInterface::class),
			logger: $this->logger
		);

		return $parking->parkFor(
			run: $run,
			ask: new ConsentAsk(declaredBy: $park['principal'], runAs: $park['actingAs'], reason: $park['reason'])
		);
	}//end parkIfAwaiting()
}//end class
