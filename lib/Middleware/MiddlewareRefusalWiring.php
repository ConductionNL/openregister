<?php

/**
 * The error and refusal mappers of OpenRegister.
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
 * Registers the middlewares that range-check, limit and shed requests, and the
 * ones that turn a thrown refusal into its HTTP answer. MiddlewareWiring calls
 * register() right after MiddlewareGuardWiring, so the order is unchanged.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class MiddlewareRefusalWiring {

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
		$this->registerErrorMappers(context: $context);
		$this->registerRefusalMappers(context: $context);
	}//end register()

	/**
	 * Register the parameter range check, the rate limiter, CORS, chat compatibility and load shedding.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerErrorMappers(IRegistrationContext $context): void {
		// Nextcloud range-checks every int parameter named `limit` (1..500) before
		// the controller runs; out of range is a 400, not a bare 500 page.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ParameterRangeMiddleware::class);

		// Register the RateLimitMiddleware to wire SecurityService brute-force
		// protection into the inbound API auth path (issue #1834). Records
		// failed Basic/Bearer/session auth on protected endpoints (keyed on
		// identity+trusted-IP) and pre-emptively blocks locked-out callers.
		// Fail-OPEN: any limiter error allows the request through.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\RateLimitMiddleware::class);

		// Register the PublicApiCorsMiddleware: reflects the request Origin onto
		// `@PublicPage` responses so browsers on other origins (e.g. a marketing
		// site posting a lead into a public-create schema) can read the result.
		// Scoped to public endpoints only and never sets allow-credentials.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\PublicApiCorsMiddleware::class);

		// Register the ChatCompatMiddleware (or-chat-proxy-deprecation): adds
		// Deprecation/Sunset/Link response headers to every chat/agents/
		// conversations controller response and forwards those requests
		// server-side to hermiq. ON by default since
		// or-chat-engine-decommission; operators opt out via the
		// `openregister.chat.proxyTo` appconfig value (any value != 'hermiq').
		// Any failure falls back to serving the request locally unchanged.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ChatCompatMiddleware::class);

		// Register the LoadSheddingMiddleware (operate-load-shedding D-5): maps
		// DependencyUnavailableException — thrown when a dependency's circuit
		// breaker is open — onto 503 with a Retry-After and a problem document
		// that names only the dependency class. BEFORE ObjectSourceErrorMiddleware
		// so an open source breaker's refusal is not rewritten into a plain
		// source error.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\LoadSheddingMiddleware::class);
	}//end registerErrorMappers()
	/**
	 * Register the middlewares that turn a thrown refusal into its HTTP answer: source errors,
	 * encrypted fields, portal properties, condition groups, metadata fields and related rows.
	 *
	 * Registered right after registerErrorMappers(), so the registration order is unchanged.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerRefusalMappers(IRegistrationContext $context): void {
		// Register the ObjectSourceErrorMiddleware (dbal-virtual-registers D8):
		// maps DbalObjectSourceException thrown during reads against an
		// external-database-backed schema onto its declared 502/503 status —
		// an unreachable or failing external database must never surface as a
		// bare 500. All other exceptions are rethrown untouched.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ObjectSourceErrorMiddleware::class);

		// Register the EncryptedFieldFilterMiddleware (field-level-object-encryption):
		// maps EncryptedFieldFilterException — thrown when a caller filters/
		// searches/facets on a field flagged `x-openregister-encrypted` — onto a
		// clear HTTP 400 instead of a silent zero-row result or a bare 500.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\EncryptedFieldFilterMiddleware::class);

		// A request on behalf of a portal subject (X-Portal-Subject) reads only
		// the properties marked `portal: read|edit` and changes only `edit` ones
		// (a-property-says-what-the-portal-may-do-with-it).
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\PortalPropertyMiddleware::class);

		// A refused `_where` condition tree answers 400 with the node path of
		// the refused node (list-query-condition-groups).
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\ConditionGroupMiddleware::class);

		// A filter or sort on a calculation that is not stored and that the
		// query cannot express answers 400 naming the calculation
		// (temporal-values-without-sweep D-3).
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\UntranslatableCalculationMiddleware::class);

		// Register the UnknownMetadataFieldMiddleware: maps
		// UnknownMetadataFieldException — thrown when a `@self` filter names a
		// field that no metadata column corresponds to — onto an HTTP 400 that
		// names the field and lists the filterable ones, instead of the opaque
		// driver-level 500 an unresolvable column name used to produce.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\UnknownMetadataFieldMiddleware::class);

		// Register the RelatedRowFilterMiddleware: maps
		// RelatedRowFilterNotSupportedException — a `_related`/`_referenced`
		// filter on a multi-schema facet route that cannot honour it — onto an
		// HTTP 400 with the exception's message, not an uncaught 500.
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\RelatedRowFilterMiddleware::class);
	}//end registerRefusalMappers()
}//end class
