<?php

/**
 * The middleware registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The wiring behind MiddlewareRegistrar.
 *
 * MiddlewareRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers OpenRegister's controller middlewares. Nextcloud runs them in
 * registration order, so the order below is part of their behaviour. The
 * middlewares themselves are named in three groups, called in that order:
 * MiddlewareGuardWiring, MiddlewareRefusalWiring and MiddlewareSurfaceWiring.
 *
 * Application::register() calls register() once.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class MiddlewareWiring {

	/**
	 * Register the middlewares, in the order Nextcloud runs them.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public static function register(IRegistrationContext $context): void {
		(new MiddlewareGuardWiring())->register(context: $context);
		(new MiddlewareRefusalWiring())->register(context: $context);
		(new MiddlewareSurfaceWiring())->register(context: $context);
	}//end register()
}//end class
