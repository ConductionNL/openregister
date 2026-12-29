<?php

/**
 * FilesBootstrap: the entry Application calls to register the Files component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files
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

namespace OCA\OpenRegister\Files;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the container services of the Files component.
 *
 * Application::register() calls register() once. The registrations themselves
 * are FilesRegistrar. This class is the Files area's small entry into them, so
 * the application names this class and not the registrar.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
final class FilesBootstrap {

	/**
	 * Register the container services of the Files component.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilesRegistrar is a stateless boot-time registration step, as in Application.
	 */
	public static function register(IRegistrationContext $context): void {
		FilesRegistrar::register(context: $context);
	}//end register()
}//end class
