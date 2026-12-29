<?php

/**
 * The lifecycle services an object-write step with `lifecycle: import` reads.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface;

/**
 * The historic-import scope, the off-edge move and the transient inputs, each null when this
 * OpenRegister does not have it.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
 */
final class ObjectWriteLifecycleServices {
	/**
	 * Bundle the services.
	 *
	 * @param LifecycleStatesKeeperInterface|null    $keeper          Lets a `lifecycle: import` create keep its state.
	 * @param LifecycleOffEdgeMoveInterface|null     $move            Moves a `lifecycle: import` update's state.
	 * @param LifecycleTransientInputsInterface|null $transientInputs Carries an update's `inputs` to the lifecycle actions.
	 */
	public function __construct(
		public readonly LifecycleStatesKeeperInterface|null $keeper = null,
		public readonly LifecycleOffEdgeMoveInterface|null $move = null,
		public readonly LifecycleTransientInputsInterface|null $transientInputs = null,
	) {
	}//end __construct()
}//end class
