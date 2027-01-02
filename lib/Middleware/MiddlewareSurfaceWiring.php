<?php

/**
 * The API surface and response shaping middlewares of OpenRegister.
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
 * Registers the maintenance gate, the API version and caller middlewares, and the
 * last app-scoped and global middlewares that shape the response. MiddlewareWiring
 * calls register() last, so the order is unchanged.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class MiddlewareSurfaceWiring {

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
		$this->registerApiSurface(context: $context);
		$this->registerResponseShaping(context: $context);
	}//end register()

	/**
	 * Register the maintenance gate and the API version and caller middlewares, in that order.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerApiSurface(IRegistrationContext $context): void {
		// Register the MaintenanceModeMiddleware (admin-operations-console
		// D-6): while maintenance mode holds, every controller but the
		// operations console is refused with the administered message, so the
		// instance can be closed without locking out the administrator who
		// closed it and has to open it again.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\MaintenanceModeMiddleware::class);

		// Register the LeanListenerManifestMiddleware (ADR-015): while the lean
		// entry point is on, a full-stack request records the object write
		// listeners so the lean path can tell whether it would miss one.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\LeanListenerManifestMiddleware::class);

		// Register the ApiVersionMiddleware (api-as-a-versioned-surface): names
		// the contract version that answered on every API response, carries the
		// RFC 8594 end date when that version is deprecated, and refuses a call
		// naming a withdrawn version with 410 or an undeclared one with 400.
		// It decorates and refuses; it never changes which controller runs, so a
		// deprecated version keeps exactly the behaviour it had before.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ApiVersionMiddleware::class);

		// Marks the unversioned API paths deprecated in favour of their
		// `/api/v1/` aliases. After ApiVersionMiddleware, so a deprecated
		// contract version's own Deprecation and Link headers win.
		$context->registerMiddleware(UnversionedPathDeprecationMiddleware::class);

		// Register the ApiCallerMiddleware (api-as-a-versioned-surface): binds a
		// caller to its administered source addresses, bounds it to its
		// administered ceiling, and records which route and version it called.
		// Registered AFTER ApiVersionMiddleware so the version this call speaks
		// is already resolvable when the record is written.
		//
		// An instance that has administered neither a ceiling nor a binding
		// behaves exactly as it did before: the limiter fails open, the binding
		// only refuses a caller an administrator actually bound, and the record
		// swallows its own failures.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ApiCallerMiddleware::class);
	}//end registerApiSurface()
	/**
	 * Register the last app-scoped and global middlewares: schema-change header, personal token
	 * grant, save warnings, request metrics and the anonymous envelope.
	 *
	 * Registered right after registerApiSurface(), so the registration order is unchanged.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerResponseShaping(IRegistrationContext $context): void {
		// Names a breaking change of the last 30 days on that schema's object
		// read and list responses (schema-breaking-change-notice).
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\SchemaChangeHeaderMiddleware::class);

		// Names the schema's SHACL shapes document on its object read and list
		// responses and on its context (shacl-validation REQ-SHX-002).
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ShapesGraphLinkMiddleware::class);

		// Binds the grant of the personal API token (app password) that opened
		// the request, and refuses a call over its rate limit (scoped-api-tokens
		// 1.1c). Global, because a token reaches OpenRegister's objects through
		// other apps' controllers too, and the ceiling must hold there as well.
		$context->registerMiddleware(PersonalTokenGrantMiddleware::class, global: true);


		// A save that a `warn` validation let through carries the warning on
		// its response (rules-compose-read-transitions-and-time, task 4.3b).
		$context->registerMiddleware(SaveWarningsMiddleware::class);

		// Counts, times and classifies each request for the request metrics
		// (production-observability). Registered as the last app-scoped
		// middleware: Nextcloud runs afterException in reverse order, so it
		// sees an exception before any other middleware turns it into a
		// response, and its afterController gets the response it became.
		$context->registerMiddleware(RequestMetricsMiddleware::class);

		// An anonymous caller gets no user ids in a record's `@self`. Global, because
		// other apps answer public requests with OpenRegister's records too.
		$context->registerMiddleware(AnonymousEnvelopeMiddleware::class, global: true);
	}//end registerResponseShaping()
}//end class
