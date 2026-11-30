<?php

/**
 * Answers several object list reads in one request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use Exception;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ControllerMiddlewareReplayInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUser;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use Throwable;

/**
 * `POST /api/objects/reads`: each read answered by ObjectsController::index().
 *
 * A read is `{register, schema, query}`, where `query` is the query string
 * its GET would send. Each read runs through a fresh ObjectsController
 * built on an ObjectReadRequest (the read's parameters, path and URI; the
 * batch's caller), and its exception and response pass through
 * OpenRegister's own middlewares (afterException, afterController) in the
 * order Nextcloud's dispatcher hands them on (ControllerMiddlewareReplayInterface), so a refusal keeps the status
 * and body its GET would have had and a redacted read stays redacted. Each read is
 * counted against the GET's own user rate limit. Identical reads are
 * answered once.
 *
 * A read carrying a parameter that code below the controller reads from the
 * request itself (translations, language, purpose, validation, recurrence
 * expansion), or any read of a batch sent with the portal subject header,
 * is not batched: its result is a 422 marked `batchable: false`, and the
 * client sends that read as its GET.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
 */
final class ObjectReadBatch {

	/**
	 * Most reads one batch carries.
	 *
	 * @var int
	 */
	public const MAX_READS = 50;

	/**
	 * Query parameters read from the request below ObjectsController::index().
	 *
	 * Those readers hold the batch request, not the read's, so a batched read
	 * carrying one would be answered as if it did not: such a read is refused
	 * with `batchable: false` and sent as its GET. `register`, `schema`, `id`
	 * and `uuid` name the route itself and may not be overridden by a query.
	 *
	 * @var list<string>
	 */
	public const UNBATCHABLE_PARAMS = [
		'_translations',
		'_translationMeta',
		'_lang',
		'language',
		'_purpose',
		'_validate',
		'recurrenceOccurrences',
		'register',
		'schema',
		'id',
		'uuid',
		'_route',
	];

	/**
	 * Build the batch for one request.
	 *
	 * @param IRequest           $request   The batch request.
	 * @param ContainerInterface $container OpenRegister's container (controller services, middlewares).
	 * @param ILimiter           $limiter   Nextcloud's rate limiter.
	 * @param IUser|null         $user      The caller.
	 * @param LoggerInterface    $logger    The logger.
	 * @param ControllerMiddlewareReplayInterface $replay The dispatcher's after-action steps over OpenRegister's middlewares.
	 * @param Closure|null       $controllerFor Builds a read's controller from its request (default: an ObjectsController).
	 * @param Closure|null       $index     Answers a read with its controller (default: ObjectsController::index()).
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ContainerInterface $container,
		private readonly ILimiter $limiter,
		private readonly ?IUser $user,
		private readonly LoggerInterface $logger,
		private readonly ControllerMiddlewareReplayInterface $replay,
		private readonly ?Closure $controllerFor = null,
		private readonly ?Closure $index = null,
	) {
	}//end __construct()

	/**
	 * The controller that answers one read.
	 *
	 * @param ObjectReadRequest $readRequest The read's request.
	 *
	 * @return Controller The controller.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function controllerFor(ObjectReadRequest $readRequest): Controller {
		if ($this->controllerFor !== null) {
			return ($this->controllerFor)($readRequest);
		}

		return new ObjectsController(
			appName: 'openregister',
			request: $readRequest,
			session: $this->container->get(ControllerSession::class),
			services: $this->container->get(ObjectsControllerServices::class)
		);
	}//end controllerFor()

	/**
	 * Answer one read with its controller, as its GET is answered.
	 *
	 * @param Controller $controller The read's controller.
	 * @param string     $register   The register the read names.
	 * @param string     $schema     The schema the read names.
	 *
	 * @return Response The read's response.
	 *
	 * @throws Exception What the action throws.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function index(Controller $controller, string $register, string $schema): Response {
		if ($this->index !== null) {
			return ($this->index)($controller, $register, $schema);
		}

		/** @var ObjectsController $controller */
		return $controller->index(
			register: $register,
			schema: $schema,
			objectService: $this->container->get(ObjectOperationsInterface::class)
		);
	}//end index()

	/**
	 * Answer the reads, in the order asked.
	 *
	 * @param mixed $reads The `reads` body parameter.
	 *
	 * @return JSONResponse `{results: [{status, data, headers}]}`, or a 400 for a malformed batch.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	public function respond(mixed $reads): JSONResponse {
		if ($reads === null || $reads === []) {
			return new JSONResponse(data: ['results' => []]);
		}

		$refusal = self::refusalFor(reads: $reads);
		if ($refusal !== null) {
			return $refusal;
		}

		$answered = [];
		$results  = [];
		foreach ($reads as $read) {
			$key = self::readKey(read: $read);
			if (array_key_exists($key, $answered) === false) {
				$answered[$key] = $this->answer(read: $read);
			}

			$results[] = $answered[$key];
		}

		return new JSONResponse(data: ['results' => $results]);
	}//end respond()

	/**
	 * The 400 for a batch that is not a list of well-formed reads, or null.
	 *
	 * @param mixed $reads The `reads` body parameter.
	 *
	 * @return JSONResponse|null The refusal, or null when the batch may run.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	private static function refusalFor(mixed $reads): ?JSONResponse {
		if (is_array($reads) === false || array_is_list($reads) === false) {
			return self::badRequest(message: 'reads must be a list of { register, schema, query } entries');
		}

		if (count($reads) > self::MAX_READS) {
			return self::badRequest(message: 'A batch carries at most ' . self::MAX_READS . ' reads');
		}

		foreach ($reads as $index => $read) {
			if (self::isWellFormed(read: $read) === false) {
				return self::badRequest(
					message: 'Malformed read at index ' . $index . ': register and schema are required scalars and query is a string'
				);
			}
		}

		return null;
	}//end refusalFor()

	/**
	 * Whether a read names a register and a schema, with an optional query string.
	 *
	 * @param mixed $read One entry of `reads`.
	 *
	 * @return bool Whether it is well formed.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	public static function isWellFormed(mixed $read): bool {
		if (is_array($read) === false) {
			return false;
		}

		foreach (['register', 'schema'] as $ref) {
			$value = ($read[$ref] ?? null);
			if ((is_string($value) === false && is_int($value) === false) || (string)$value === '') {
				return false;
			}
		}

		return array_key_exists('query', $read) === false || is_string($read['query']) === true;
	}//end isWellFormed()

	/**
	 * The parameter that keeps a read out of the batch, or null.
	 *
	 * @param string $query The read's query string.
	 *
	 * @return string|null The first unbatchable parameter it carries.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-read-the-batch-cannot-answer-like-its-get-is-sent-as-its-get
	 */
	public static function unbatchableParam(string $query): ?string {
		$params = [];
		parse_str($query, $params);
		foreach (self::UNBATCHABLE_PARAMS as $name) {
			if (array_key_exists($name, $params) === true) {
				return $name;
			}
		}

		return null;
	}//end unbatchableParam()

	/**
	 * One read's result: its GET's status, body and headers.
	 *
	 * @param array $read A well-formed read.
	 *
	 * @psalm-param array{register: string|int, schema: string|int, query?: string} $read
	 *
	 * @return array{status: int, data: mixed, headers: array<string, string>} The result.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function answer(array $read): array {
		$register = (string)$read['register'];
		$schema   = (string)$read['schema'];
		$query    = (string)($read['query'] ?? '');

		$unbatchable = self::unbatchableParam(query: $query);
		if ($unbatchable === null) {
			$unbatchable = $this->replay->refusesInnerActions(request: $this->request);
		}

		if ($unbatchable !== null) {
			return self::result(
				response: new JSONResponse(
					data: ['error' => 'A read with ' . $unbatchable . ' is sent as its own GET', 'batchable' => false],
					statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
				)
			);
		}

		$readRequest = new ObjectReadRequest(request: $this->request, query: $query, register: $register, schema: $schema);
		$controller  = $this->controllerFor(readRequest: $readRequest);

		try {
			$this->countAgainstRateLimit();
			$response = $this->index(controller: $controller, register: $register, schema: $schema);
		} catch (IRateLimitExceededException $e) {
			$response = new JSONResponse(data: ['message' => 'Rate limit exceeded'], statusCode: Http::STATUS_TOO_MANY_REQUESTS);
		} catch (Exception $e) {
			$response = $this->mapException(controller: $controller, exception: $e);
		} catch (Throwable $e) {
			$response = $this->serverError(exception: $e);
		}

		return self::withReadInstance(
			result: self::result(response: $this->shaped(controller: $controller, response: $response)),
			uri: $readRequest->getRequestUri()
		);
	}//end answer()

	/**
	 * Hand a read's response through OpenRegister's middlewares, as the dispatcher would.
	 *
	 * Nextcloud passes every response, also one made of an exception, through
	 * afterController() in reverse registration order: that is where a refusal
	 * becomes problem+json, a portal or anonymous read is redacted and the
	 * version and language headers are set.
	 *
	 * @param Controller $controller The read's controller.
	 * @param Response   $response   The read's response.
	 *
	 * @return Response The shaped response, or a 500 when a middleware fails.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function shaped(Controller $controller, Response $response): Response {
		try {
			$response = $this->replay->afterController(controller: $controller, methodName: 'index', response: $response);
		} catch (Throwable $e) {
			return $this->serverError(exception: $e);
		}

		return $response;
	}//end shaped()

	/**
	 * Count one read against the user rate limit its GET carries.
	 *
	 * Nextcloud's rate-limit middleware keys a GET on
	 * `ObjectsController::index`; the read is registered under that same key,
	 * so batching never widens the limit.
	 *
	 * @return void
	 *
	 * @throws IRateLimitExceededException When the caller is over the limit.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function countAgainstRateLimit(): void {
		if ($this->user === null) {
			return;
		}

		$limit = self::indexUserRateLimit();
		if ($limit === null) {
			return;
		}

		$this->limiter->registerUserRequest(
			ObjectsController::class . '::index',
			$limit->getLimit(),
			$limit->getPeriod(),
			$this->user
		);
	}//end countAgainstRateLimit()

	/**
	 * The user rate limit ObjectsController::index() declares, or null.
	 *
	 * @return UserRateLimit|null The limit.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public static function indexUserRateLimit(): ?UserRateLimit {
		$attributes = (new ReflectionMethod(ObjectsController::class, 'index'))->getAttributes(UserRateLimit::class);
		if ($attributes === []) {
			return null;
		}

		return $attributes[0]->newInstance();
	}//end indexUserRateLimit()

	/**
	 * Hand a read's exception through OpenRegister's middlewares, as the dispatcher would.
	 *
	 * @param Controller $controller The read's controller.
	 * @param Exception  $exception  What index() threw.
	 *
	 * @return Response The response a middleware made of it, or a 500.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function mapException(Controller $controller, Exception $exception): Response {
		try {
			$response = $this->replay->afterException(controller: $controller, methodName: 'index', exception: $exception);
		} catch (Throwable $e) {
			return $this->serverError(exception: $e);
		}

		return $response ?? $this->serverError(exception: $exception);
	}//end mapException()

	/**
	 * The 500 of a read nothing answered, logged.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return JSONResponse The 500.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function serverError(Throwable $exception): JSONResponse {
		$this->logger->error(
			message: '[ObjectReadBatch] A batched list read failed: ' . $exception->getMessage(),
			context: ['exception' => $exception]
		);

		return new JSONResponse(data: ['error' => 'The read could not be answered'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end serverError()

	/**
	 * One result entry from a read's response.
	 *
	 * @param Response $response The read's response.
	 *
	 * @return array{status: int, data: mixed, headers: array<string, string>} The result.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private static function result(Response $response): array {
		$data = null;
		if ($response instanceof JSONResponse === true) {
			$data = $response->getData();
		}

		$headers = [];
		foreach ($response->getHeaders() as $name => $value) {
			if (self::isReadHeader(name: (string)$name) === true) {
				$headers[(string)$name] = (string)$value;
			}
		}

		return ['status' => $response->getStatus(), 'data' => $data, 'headers' => $headers];
	}//end result()

	/**
	 * A refusal's problem `instance` named as the read's own path.
	 *
	 * ProblemDetailsMiddleware names the request it holds, the batch; the
	 * read's GET would have named its own path (no query string).
	 *
	 * @param array  $result The read's result.
	 * @param string $uri    The read's URI.
	 *
	 * @psalm-param array{status: int, data: mixed, headers: array<string, string>} $result
	 *
	 * @return array{status: int, data: mixed, headers: array<string, string>} The result.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public static function withReadInstance(array $result, string $uri): array {
		if ($result['status'] >= 400 && is_array($result['data']) === true
			&& array_key_exists('instance', $result['data']) === true && array_key_exists('type', $result['data']) === true
		) {
			$result['data']['instance'] = (string)strtok($uri, '?');
		}

		return $result;
	}//end withReadInstance()

	/**
	 * Whether a response header describes the read (and not the transport).
	 *
	 * OpenRegister's own `X-OR-*` headers and the paging, version, deprecation
	 * and sync headers a list GET sets are passed on; Nextcloud's security and
	 * cache headers belong to the batch response.
	 *
	 * @param string $name The header name.
	 *
	 * @return bool Whether to pass it on.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public static function isReadHeader(string $name): bool {
		$lower = strtolower($name);
		if (str_starts_with($lower, 'x-or-') === true || str_starts_with($lower, 'x-openregister-') === true) {
			return true;
		}

		return in_array($lower, ['link', 'etag', 'last-modified', 'deprecation', 'sunset', 'location', 'x-total-count', 'content-language', 'api-version'], true);
	}//end isReadHeader()

	/**
	 * The key under which identical reads are answered once.
	 *
	 * @param array $read A well-formed read.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	private static function readKey(array $read): string {
		return json_encode(
			[(string)$read['register'], (string)$read['schema'], (string)($read['query'] ?? '')],
			JSON_THROW_ON_ERROR
		);
	}//end readKey()

	/**
	 * A 400 for a malformed batch.
	 *
	 * @param string $message What is wrong.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	private static function badRequest(string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: Http::STATUS_BAD_REQUEST);
	}//end badRequest()
}//end class
