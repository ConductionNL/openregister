<?php

/**
 * Runs one batched read's index() and hands the outcome through OpenRegister's middlewares.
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
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\ControllerMiddlewareReplayInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Response;
use Throwable;

/**
 * One read of a batch, as Nextcloud's dispatcher would run its GET.
 *
 * The read's controller answers index(). An exception goes through
 * OpenRegister's afterException() steps, and every response, also one made of
 * an exception, through its afterController() steps, so a refusal keeps the
 * status and body its GET would have had and a redacted read stays redacted.
 * Anything a middleware cannot turn into a response becomes a logged 500.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class ObjectReadRun {

	/**
	 * Build the runner for one batch.
	 *
	 * @param ObjectReadControllers               $controllers Runs each read's index().
	 * @param ControllerMiddlewareReplayInterface $replay      The dispatcher's after-action steps over OpenRegister's middlewares.
	 * @param ObjectReadResult                    $results     Makes the logged 500 of a read that could not be answered.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function __construct(
		private readonly ObjectReadControllers $controllers,
		private readonly ControllerMiddlewareReplayInterface $replay,
		private readonly ObjectReadResult $results,
	) {
	}//end __construct()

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
	public function run(Controller $controller, RegisterSchemaRef $table): Response {
		try {
			return $this->controllers->index(controller: $controller, register: (string)$table->register, schema: (string)$table->schema);
		} catch (Exception $e) {
			return $this->mapException(controller: $controller, exception: $e);
		} catch (Throwable $e) {
			return $this->results->serverError(exception: $e);
		}
	}//end run()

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
	public function shaped(Controller $controller, Response $response): Response {
		try {
			return $this->replay->afterController(controller: $controller, methodName: 'index', response: $response);
		} catch (Throwable $e) {
			return $this->results->serverError(exception: $e);
		}
	}//end shaped()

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
}//end class
