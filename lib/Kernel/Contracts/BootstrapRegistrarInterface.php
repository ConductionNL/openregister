<?php

/**
 * BootstrapRegistrarInterface
 *
 * One boot-time registration step of a component, so Application can run the
 * components' registrars from a list without naming each class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * A component's registration step, run once by Application::register().
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
interface BootstrapRegistrarInterface {

	/**
	 * Register the component's services, bindings or providers on the context.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	public function registerOn(IRegistrationContext $context): void;
}//end interface
