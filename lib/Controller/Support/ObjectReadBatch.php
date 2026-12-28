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

use Exception;
use OCA\OpenRegister\Kernel\Contracts\ControllerMiddlewareReplayInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Throwable;

/**
 * `POST /api/objects/reads`: each read answered by ObjectsController::index().
 *
 * A read is `{register, schema, query}`, where `query` is the query string
 * its GET would send. Each read runs through a fresh ObjectsController
 * built on an ObjectReadRequest (the read's parameters, path and URI; the
 * batch's caller), and its exception and response pass through
 * OpenRegister's own middlewares (afterException, afterController) in the
 * order Nextcloud's dispatcher hands them on (ControllerMiddlewareReplayInterface),
 * so a refusal keeps the status and body its GET would have had and a
 * redacted read stays redacted. Each read is counted against the GET's own
 * user rate limit. Identical reads are answered once.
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
	 * The shape of the reads.
	 *
	 * @var ObjectReadList
	 */
	private readonly ObjectReadList $list;


	/**
	 * Build the batch for one request.
	 *
	 * @param IRequest                            $request     The batch request.
	 * @param ObjectReadControllers               $controllers Builds and runs each read's controller.
	 * @param ObjectReadRateLimit                 $rateLimit   Counts each read against its GET's limit.
	 * @param ControllerMiddlewareReplayInterface $replay      The dispatcher's after-action steps over OpenRegister's middlewares.
	 * @param ObjectReadResult                    $results     Shapes each result (and logs an unanswered read).
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ObjectReadControllers $controllers,
		private readonly ObjectReadRateLimit $rateLimit,
		private readonly ControllerMiddlewareReplayInterface $replay,
		private readonly ObjectReadResult $results,
	) {
		$this->list = new ObjectReadList();
	}//end __construct()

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

		$refusal = $this->list->refusal(reads: $reads);
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse(data: ['results' => $this->results(reads: $reads)]);
	}//end respond()

	/**
	 * Each read's result, in the order asked; a read asked twice is answered once.
	 *
	 * @param mixed $reads The well-formed `reads` body parameter.
	 *
	 * @return array<int, mixed> The results.
	 */
	private function results(mixed $reads): array {
		$answered = [];
		$results  = [];
		foreach ($reads as $read) {
			$key = $this->list->key(read: $read);
			if (array_key_exists($key, $answered) === false) {
				$answered[$key] = $this->answer(read: $read);
			}

			$results[] = $answered[$key];
		}

		return $results;
	}//end results()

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
		$register    = (string)$read['register'];
		$schema      = (string)$read['schema'];
		$query       = (string)($read['query'] ?? '');
		$readRequest = $this->controllers->readRequest(request: $this->request, query: $query, register: $register, schema: $schema);

		$carried     = $this->list->batchParams(requestParams: $this->request->getParams());
		$unbatchable = ($this->list->unbatchableParam(query: $query, batchParams: $carried) ?? $this->replay->refusesInnerActions(request: $this->request));
		if ($unbatchable !== null) {
			return $this->results->fromResponse(response: $this->results->notBatchable(reason: $unbatchable), uri: $readRequest->getRequestUri());
		}

		$controller = $this->controllers->controllerFor(readRequest: $readRequest);
		$table      = new RegisterSchemaRef(register: $register, schema: $schema);
		$response   = ($this->rateLimit->refusal() ?? $this->run(controller: $controller, table: $table));

		return $this->results->fromResponse(response: $this->shaped(controller: $controller, response: $response), uri: $readRequest->getRequestUri());
	}//end answer()

	/**
	 * The read's response, or what OpenRegister's middlewares make of its exception.
	 *
	 * @param Controller        $controller The read's controller.
	 * @param RegisterSchemaRef $table      The register and the schema the read names.
	 *
	 * @return Response The response.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function run(Controller $controller, RegisterSchemaRef $table): Response {
		try {
			return $this->controllers->index(controller: $controller, register: (string)$table->register, schema: (string)$table->schema);
		} catch (Exception $e) {
			return $this->mapException(controller: $controller, exception: $e);
		} catch (Throwable $e) {
			return $this->results->serverError(exception: $e);
		}
	}//end run()

	/**
	 * Hand a read's exception through OpenRegister's middlewares, as the dispatcher would.
	 *
	 * @param Controller $controller The read's controller.
	 * @param Exception  $exception  What index() threw.
	 *
	 * @return Response The response a middleware made of it, or a logged 500.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function mapException(Controller $controller, Exception $exception): Response {
		try {
			$response = $this->replay->afterException(controller: $controller, methodName: 'index', exception: $exception);
		} catch (Throwable $e) {
			return $this->results->serverError(exception: $e);
		}

		return ($response ?? $this->results->serverError(exception: $exception));
	}//end mapException()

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
	 * @return Response The shaped response, or a logged 500 when a middleware fails.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	private function shaped(Controller $controller, Response $response): Response {
		try {
			return $this->replay->afterController(controller: $controller, methodName: 'index', response: $response);
		} catch (Throwable $e) {
			return $this->results->serverError(exception: $e);
		}
	}//end shaped()
}//end class
