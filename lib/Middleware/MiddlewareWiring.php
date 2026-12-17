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
 * registration order, so the order below is part of their behaviour.
 *
 * Application::register() calls register() once.
 */
final class MiddlewareWiring {

	/**
	 * Register the middlewares, in the order Nextcloud runs them.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	public static function register(IRegistrationContext $context): void {
		self::registerRequestGuards(context: $context);
		self::registerResponseMiddlewares(context: $context);
		self::registerErrorMappers(context: $context);
		self::registerRefusalMappers(context: $context);
		self::registerApiSurface(context: $context);
		self::registerResponseShaping(context: $context);
	}//end register()

	/**
	 * Register the middlewares that guard a request before it reaches a controller, first among them the problem-details renderer.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerRequestGuards(IRegistrationContext $context): void {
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
	 * Register the parameter range check, the rate limiter, CORS, chat compatibility and load shedding.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerErrorMappers(IRegistrationContext $context): void {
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
	private static function registerRefusalMappers(IRegistrationContext $context): void {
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

	/**
	 * Register the maintenance gate and the API version and caller middlewares, in that order.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerApiSurface(IRegistrationContext $context): void {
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
	private static function registerResponseShaping(IRegistrationContext $context): void {
		// Names a breaking change of the last 30 days on that schema's object
		// read and list responses (schema-breaking-change-notice).
		$context->registerMiddleware(\OCA\OpenRegister\Middleware\SchemaChangeHeaderMiddleware::class);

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

	/**
	 * Register the middlewares that act on what the request collected.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerResponseMiddlewares(IRegistrationContext $context): void {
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
