<?php

/**
 * LifecycleEdges: what an edges-mode lifecycle needs around a transition.
 *
 * The edge resolver and the edge verdicts are both about edges-mode lifecycles and are
 * both optional, so they reach TransitionDispatch as one value and it takes four
 * constructor parameters, not five.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * The edges-mode resolver and verdicts, each optional, wired by DI autowiring.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleEdges {
	/**
	 * Bundle the edges-mode collaborators.
	 *
	 * @param LifecycleEdgeResolver|null $resolver Reads an edges-mode lifecycle's transitions off the object's
	 *                                             definition; without it such a lifecycle offers and allows no move.
	 * @param LifecycleEdgeVerdicts|null $verdicts Marks an edges-mode move its guard refuses the reader as blocked
	 *                                             in the available actions.
	 */
	public function __construct(
		public readonly ?LifecycleEdgeResolver $resolver=null,
		public readonly ?LifecycleEdgeVerdicts $verdicts=null,
	) {
	}//end __construct()
}//end class
