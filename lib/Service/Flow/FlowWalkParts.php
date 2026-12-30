<?php

/**
 * The collaborators both walks of a flow run share.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Psr\Log\LoggerInterface;

/**
 * The collaborators the single walk and the stream walk share: one routing, one set of
 * guards, one transition choice and one step dispatch per engine, built once.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowWalkParts {

	/**
	 * Plans each hop and moves its token and items.
	 *
	 * @var FlowHopRouting
	 */
	public readonly FlowHopRouting $routing;

	/**
	 * The oversight check, the failure log and the transition ceiling of a hop.
	 *
	 * @var FlowHopGuards
	 */
	public readonly FlowHopGuards $guards;

	/**
	 * Picks which enabled transition fires next.
	 *
	 * @var FlowTransitionChoice
	 */
	public readonly FlowTransitionChoice $choice;

	/**
	 * Frames, checks and dispatches a hop's step.
	 *
	 * @var FlowHopDispatch
	 */
	public readonly FlowHopDispatch $steps;

	/**
	 * Constructor.
	 *
	 * @param FlowEngineServices         $services  The engine's services.
	 * @param LoggerInterface            $logger    The logger of the failure log and the ceiling.
	 * @param FlowOversightRegistry|null $oversight The pre-hop gate; absent, nothing objects.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		public readonly FlowEngineServices $services,
		LoggerInterface $logger,
		?FlowOversightRegistry $oversight=null,
	) {
		$this->routing = new FlowHopRouting(services: $services);
		$this->guards  = new FlowHopGuards(logger: $logger, oversight: $oversight);
		$this->choice  = new FlowTransitionChoice(services: $services);
		$this->steps   = new FlowHopDispatch(services: $services, guards: $this->guards);
	}//end __construct()
}//end class
