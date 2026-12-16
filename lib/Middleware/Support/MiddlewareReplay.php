<?php

/**
 * Hands an action's exception and response through OpenRegister's middlewares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\ControllerMiddlewareReplayInterface;
use OCA\OpenRegister\Middleware\PortalPropertyMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use Psr\Container\ContainerInterface;

/**
 * The dispatcher's after-action steps over OpenRegister's own middlewares.
 *
 * Nextcloud hands a controller exception to the middlewares in REVERSE
 * registration order (the first that returns a response answers it, one that
 * throws hands its exception on), and then every response, also one made of
 * an exception, through afterController() in reverse order. This replays both
 * for an action the app runs inside another request. MiddlewareReplayTest
 * keeps MIDDLEWARE_ORDER equal to MiddlewareWiring.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class MiddlewareReplay implements ControllerMiddlewareReplayInterface {

	/**
	 * OpenRegister's middlewares in registration order (MiddlewareWiring).
	 *
	 * @var list<class-string<Middleware>>
	 */
	public const MIDDLEWARE_ORDER = [
		\OCA\OpenRegister\Middleware\ProblemDetailsMiddleware::class,
		\OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware::class,
		\OCA\OpenRegister\Middleware\AddressAllowlistMiddleware::class,
		\OCA\OpenRegister\Middleware\ConsumerCredentialMiddleware::class,
		\OCA\OpenRegister\Middleware\PrincipalBarMiddleware::class,
		\OCA\OpenRegister\Middleware\LanguageMiddleware::class,
		\OCA\OpenRegister\Middleware\TenantQuotaMiddleware::class,
		\OCA\OpenRegister\Middleware\RevealAuditMiddleware::class,
		\OCA\OpenRegister\Middleware\ScheduleRefusalMiddleware::class,
		\OCA\OpenRegister\Middleware\ParameterRangeMiddleware::class,
		\OCA\OpenRegister\Middleware\RateLimitMiddleware::class,
		\OCA\OpenRegister\Middleware\PublicApiCorsMiddleware::class,
		\OCA\OpenRegister\Middleware\ChatCompatMiddleware::class,
		\OCA\OpenRegister\Middleware\LoadSheddingMiddleware::class,
		\OCA\OpenRegister\Middleware\ObjectSourceErrorMiddleware::class,
		\OCA\OpenRegister\Middleware\EncryptedFieldFilterMiddleware::class,
		\OCA\OpenRegister\Middleware\PortalPropertyMiddleware::class,
		\OCA\OpenRegister\Middleware\ConditionGroupMiddleware::class,
		\OCA\OpenRegister\Middleware\UnknownMetadataFieldMiddleware::class,
		\OCA\OpenRegister\Middleware\RelatedRowFilterMiddleware::class,
		\OCA\OpenRegister\Middleware\MaintenanceModeMiddleware::class,
		\OCA\OpenRegister\Middleware\LeanListenerManifestMiddleware::class,
		\OCA\OpenRegister\Middleware\ApiVersionMiddleware::class,
		\OCA\OpenRegister\Middleware\UnversionedPathDeprecationMiddleware::class,
		\OCA\OpenRegister\Middleware\ApiCallerMiddleware::class,
		\OCA\OpenRegister\Middleware\SchemaChangeHeaderMiddleware::class,
		\OCA\OpenRegister\Middleware\PersonalTokenGrantMiddleware::class,
		\OCA\OpenRegister\Middleware\SaveWarningsMiddleware::class,
		\OCA\OpenRegister\Middleware\RequestMetricsMiddleware::class,
		\OCA\OpenRegister\Middleware\AnonymousEnvelopeMiddleware::class,
	];

	/**
	 * Middlewares that record the HTTP request itself, not the answer.
	 *
	 * Call records, request metrics, load-shedding pressure, the rate-limit
	 * success count and the bandwidth owner describe the one request Nextcloud
	 * dispatched and are written for it once; replaying them per inner action
	 * would count that request as many times as it carries actions.
	 *
	 * @var list<class-string<Middleware>>
	 */
	public const TRANSPORT_RECORDERS = [
		\OCA\OpenRegister\Middleware\ApiCallerMiddleware::class,
		\OCA\OpenRegister\Middleware\LoadSheddingMiddleware::class,
		\OCA\OpenRegister\Middleware\RateLimitMiddleware::class,
		\OCA\OpenRegister\Middleware\RequestMetricsMiddleware::class,
		\OCA\OpenRegister\Middleware\TenantQuotaMiddleware::class,
	];

	/**
	 * Build the replay on OpenRegister's container.
	 *
	 * @param ContainerInterface $container The container the dispatcher takes the middlewares from.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The middlewares an inner action is handed through, in registration order.
	 *
	 * @return list<class-string<Middleware>> Every middleware but the transport recorders.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public static function replayed(): array {
		return array_values(array_diff(self::MIDDLEWARE_ORDER, self::TRANSPORT_RECORDERS));
	}//end replayed()

	/**
	 * The response the middlewares make of an action's exception, or null when none answers it.
	 *
	 * @param Controller $controller The action's controller.
	 * @param string     $methodName The action.
	 * @param Exception  $exception  What the action threw.
	 *
	 * @return Response|null The response, or null when the exception was not answered.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function afterException(Controller $controller, string $methodName, Exception $exception): ?Response {
		foreach (array_reverse(self::replayed()) as $class) {
			try {
				return $this->middleware(class: $class)->afterException($controller, $methodName, $exception);
			} catch (Exception $handedOn) {
				$exception = $handedOn;
			}
		}

		return null;
	}//end afterException()

	/**
	 * The response after every replayed middleware's afterController(), in reverse registration order.
	 *
	 * @param Controller $controller The action's controller.
	 * @param string     $methodName The action.
	 * @param Response   $response   The action's response.
	 *
	 * @return Response The shaped response.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	#[\Override]
	public function afterController(Controller $controller, string $methodName, Response $response): Response {
		foreach (array_reverse(self::replayed()) as $class) {
			$response = $this->middleware(class: $class)->afterController($controller, $methodName, $response);
		}

		return $response;
	}//end afterController()

	/**
	 * The portal subject header when the request carries it, or null.
	 *
	 * @param IRequest $request The outer request.
	 *
	 * @return string|null What keeps the inner actions out, or null.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-read-the-batch-cannot-answer-like-its-get-is-sent-as-its-get
	 */
	#[\Override]
	public function refusesInnerActions(IRequest $request): ?string {
		if (trim($request->getHeader(PortalPropertyMiddleware::HEADER)) !== '') {
			return PortalPropertyMiddleware::HEADER;
		}

		return null;
	}//end refusesInnerActions()

	/**
	 * The middleware instance the dispatcher uses.
	 *
	 * @param class-string<Middleware> $class The middleware.
	 *
	 * @return Middleware The instance.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function middleware(string $class): Middleware {
		return $this->container->get($class);
	}//end middleware()
}//end class
