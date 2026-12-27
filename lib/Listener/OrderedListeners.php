<?php

/**
 * OrderedListeners: the Processes entry that registers the ordered listener list.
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
 * The one name Platform needs to register the listeners the Processes component owns.
 *
 * ListenerBootstrap (Platform) calls register() once. The ordered list itself stays in
 * ListenerRegistrar, which is then only named inside Processes, so the list, its bindings
 * and its imports are no longer part of what other components depend on.
 *
 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
 */
final class OrderedListeners {

	/**
	 * Register the ordered listener list.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		ListenerRegistrar::register(context: $context);
	}//end register()
}//end class
