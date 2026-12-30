<?php

/**
 * ListenerBootstrap: the entry Application calls to register the listeners of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the event listeners of OpenRegister, in their fixed order.
 *
 * Application::register() calls register() once. The ordered list itself is
 * ListenerRegistrar, which binds the interfaces of its own listeners. This class
 * is the Processes area's small entry into that list, so the application names
 * this class and not the list. The Platform listener classes outside callers
 * type against (the presence push and the notify_push batch entry) are bound by
 * PlatformListenerBindings, inside the Platform area.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
final class ListenerBootstrap {

	/**
	 * Register all event listeners for the application, in order.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		ListenerRegistrar::register(context: $context);
	}//end register()
}//end class
