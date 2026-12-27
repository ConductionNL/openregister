<?php
/**
 * LifecycleStatesQueryInterface: ask whether a create now keeps the lifecycle state it carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * Read-only companion of LifecycleStatesKeeperInterface.
 *
 * A consuming app's own create-side listener (a stamp, a default) asks it so a
 * historic import keeps the state each row carries. Asking opens nothing and
 * lifts nothing: it is not an elevation.
 */
interface LifecycleStatesQueryInterface {

	/**
	 * Whether a create now keeps the lifecycle state it carries.
	 *
	 * @return bool True while an operation runs inside LifecycleStatesKeeperInterface::keepingStates().
	 *
	 * @spec openspec/changes/lifecycle-keeping-states-query/specs/object-lifecycle/spec.md#requirement-a-consuming-app-asks-whether-a-create-keeps-its-state
	 */
	public function isKeepingStates(): bool;
}//end interface
