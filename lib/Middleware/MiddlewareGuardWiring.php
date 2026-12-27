<?php

/**
 * The request guards and the response middlewares of OpenRegister.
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
 * Registers the middlewares that guard a request before it reaches a controller,
 * then the two that act on what the request collected. MiddlewareWiring calls
 * register() first, so these come first in Nextcloud's registration order.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class MiddlewareGuardWiring {

	/**
	 * Register this group's middlewares, in the order Nextcloud runs them.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerRequestGuards(context: $context);
		$this->registerResponseMiddlewares(context: $context);
	}//end register()

	/**
	 * Register the middlewares that guard a request before it reaches a controller, first among them the problem-details renderer.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerRequestGuards(IRegistrationContext $context): void {
		// Serves the API's JSON errors as RFC 9457 problem details. Registered
		// FIRST because Nextcloud runs afterController in reverse order, so it
		// sees the final response of every other middleware.
		$context->registerMiddleware(ProblemDetailsMiddleware::class);

		// Translates a 4xx answer's message into the caller's language through
		// the backend catalogue (openregister#1904). Right after the problem
		// renderer, so its afterController runs just before that one copies the
		// message into `detail`.
		$context->registerMiddleware(ErrorMessageTranslationMiddleware::class);

		// Register the AddressAllowlistMiddleware (instance-hardening-controls
		// REQ-IHC-003): a request to the administration surface or the API from
		// an address outside that surface's administered allowlist is refused
		// with a bare 403 before any controller runs. An empty list is unbound.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\AddressAllowlistMiddleware::class);

		// Register the ConsumerCredentialMiddleware (auth-system, #4042): an
		// API call without a Nextcloud user that carries a consumer JWT or
		// X-Api-Key is authenticated as that consumer, with its grant ceiling
		// bound first. Registered before every middleware that reads the
		// acting user (principal bar, quota, caller record, token grant).
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ConsumerCredentialMiddleware::class);

		// Register the PrincipalBarMiddleware (instance-hardening-controls
		// REQ-IHC-005, D-6): a write by an account an administrator barred is
		// refused with the bar's reason; reads and earlier writes stay.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\PrincipalBarMiddleware::class);

		// Register the LanguageMiddleware for Accept-Language header parsing.
		$context->registerMiddleware(LanguageMiddleware::class);

		// Register the TenantQuotaMiddleware for tenant quota enforcement and status checks.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\TenantQuotaMiddleware::class);
	}//end registerRequestGuards()
	/**
	 * Register the middlewares that act on what the request collected.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerResponseMiddlewares(IRegistrationContext $context): void {
		// Writes the request's reveals of audited properties, once, after the
		// controller has answered (ledger row 5.6, D-2). Registered LAST of the
		// middlewares so it runs closest to the response: everything the read
		// path was going to collect has been collected by then, and a
		// middleware that flushed earlier would write a shorter trail than the
		// request actually produced.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\RevealAuditMiddleware::class);

		// Global: a publish can arrive through any app's controller.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ScheduleRefusalMiddleware::class, true);
	}//end registerResponseMiddlewares()
}//end class
