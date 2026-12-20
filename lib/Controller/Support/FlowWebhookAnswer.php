<?php

/**
 * FlowWebhookAnswer: the answer to an accepted flow webhook call.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowWebhookResponse;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * The answer to an accepted flow webhook call: 202 with the run id, or the response the trigger node declares,
 * rendered from the run. Split out of FlowWebhookController.
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookAnswer {

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookControllerServices $services The run advancer and the logger.
	 */
	public function __construct(
		private readonly FlowWebhookControllerServices $services,
	) {
	}//end __construct()


	/**
	 * Answer a queued run: the trigger's declared response when it has one, else the 202.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 * @param FlowRun              $run    The queued run.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	public function respond(array $config, FlowRun $run): JSONResponse {
		$response = FlowWebhookResponse::declared(config: $config);
		if ($response === null) {
			return self::accepted(run: $run);
		}

		return $this->answer(response: $response, run: $run);
	}//end respond()

	/**
	 * The 202 for a queued run.
	 *
	 * @param FlowRun $run The queued run.
	 *
	 * @return JSONResponse
	 */
	private static function accepted(FlowRun $run): JSONResponse {
		return new JSONResponse(['runId' => (string)$run->getUuid()], Http::STATUS_ACCEPTED);
	}//end accepted()

	/**
	 * Run a queued call inline and answer with the trigger's declared response.
	 *
	 * A run that throws or does not complete answers 500 with its id, never a
	 * success with an empty body.
	 *
	 * @param array<string, mixed> $response The declared response.
	 * @param FlowRun              $run      The queued run.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-returns-a-result
	 */
	private function answer(array $response, FlowRun $run): JSONResponse {
		$answer = FlowWebhookResponse::failed(run: $run);
		if ($this->services->running->advancer !== null) {
			try {
				$answer = FlowWebhookResponse::render(response: $response, run: $this->services->running->advancer->advance(run: $run, rethrow: true));
			} catch (Throwable $e) {
				$this->services->running->logger->warning(
					message: '[FlowWebhookController] A call that expects an answer failed: ' . $e->getMessage(),
					context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid()]
				);
			}
		}

		return self::rendered(answer: $answer);
	}//end answer()

	/**
	 * A rendered answer as a JSON response, with its headers.
	 *
	 * @param array{body: mixed, status: int, headers: array<string, string>} $answer The rendered answer.
	 *
	 * @return JSONResponse
	 */
	private static function rendered(array $answer): JSONResponse {
		$json = new JSONResponse(self::jsonBody(body: $answer['body']), $answer['status']);
		foreach ($answer['headers'] as $name => $value) {
			$json->addHeader($name, $value);
		}

		return $json;
	}//end rendered()

	/**
	 * A rendered body as a value JSONResponse encodes the same way.
	 *
	 * An expression yields JSON values; any other object is encoded as its
	 * public properties, which is what json_encode() makes of it, and a
	 * resource has no JSON form.
	 *
	 * @param mixed $body The rendered body.
	 *
	 * @return array<array-key, mixed>|string|int|float|bool|\stdClass|\JsonSerializable|null
	 */
	private static function jsonBody(mixed $body): array|string|int|float|bool|\stdClass|\JsonSerializable|null {
		return match (true) {
			$body === null, is_scalar($body) === true, is_array($body) === true => $body,
			$body instanceof \stdClass, $body instanceof \JsonSerializable => $body,
			is_object($body) === true => get_object_vars($body),
			default => null,
		};
	}//end jsonBody()
}//end class
