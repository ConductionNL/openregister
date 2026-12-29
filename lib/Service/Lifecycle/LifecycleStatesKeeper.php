<?php

/**
 * Runs an operation inside KeepLifecycleStatesScope, for callers below the lifecycle.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/lifecycle-guards-see-the-stored-object/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleStatesQueryInterface;

/**
 * Answers the register import's historic-import request with the lifecycle's own scope,
 * and tells a consuming app whether that scope is open.
 *
 * @spec openspec/changes/lifecycle-guards-see-the-stored-object/specs/object-lifecycle/spec.md#requirement-an-administrator-can-import-historic-data-in-its-own-states
 */
final class LifecycleStatesKeeper implements LifecycleStatesKeeperInterface, LifecycleStatesQueryInterface {

	/**
	 * Run the operation; while it runs, a create keeps the lifecycle state it carries.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed What the operation returned.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) KeepLifecycleStatesScope is an ambient marker; a static call is the whole point of it.
	 *
	 * @spec openspec/changes/lifecycle-guards-see-the-stored-object/specs/object-lifecycle/spec.md#requirement-an-administrator-can-import-historic-data-in-its-own-states
	 */
	#[\Override]
	public function keepingStates(callable $operation): mixed {
		return KeepLifecycleStatesScope::run($operation);
	}//end keepingStates()

	/**
	 * Whether a create now keeps the lifecycle state it carries.
	 *
	 * @return bool True while an operation runs inside keepingStates().
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) KeepLifecycleStatesScope is an ambient marker; a static call is the whole point of it.
	 *
	 * @spec openspec/changes/lifecycle-keeping-states-query/specs/object-lifecycle/spec.md#requirement-a-consuming-app-asks-whether-a-create-keeps-its-state
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-only-a-historic-import-may-carry-a-history
	 */
	#[\Override]
	public function isKeepingStates(): bool {
		return KeepLifecycleStatesScope::isActive();
	}//end isKeepingStates()
}//end class
