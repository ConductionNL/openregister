<?php

/**
 * What the flow webhook endpoint answers once a run is queued.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowWebhookResponse;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Answers 202 with the run id, or the answer the trigger declares after advancing the run inline.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
final class FlowWebhookAnswers {

	/**
	 * Constructor.
	 *
	 * @param FlowWebhookRunning $running The inline advancer and the logger.
	 */
	public function __construct(
		private readonly FlowWebhookRunning $running,
	) {
	}//end __construct()

	/**
	 * Answer a queued run.
	 *
	 * @param array   $config The trigger node's config.
	 * @param FlowRun $run    The queued run.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function respond(array $config, FlowRun $run): JSONResponse {
		$response = FlowWebhookResponse::declared(config: $config);
		if ($response === null) {
			return self::accepted(run: $run);
		}

		return $this->answer(response: $response, run: $run);
	}//end respond()

	/**
	 * The plain 202 with the run id.
	 *
	 * @param FlowRun $run The queued run.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public static function accepted(FlowRun $run): JSONResponse {
		return new JSONResponse(['runId' => (string)$run->getUuid()], Http::STATUS_ACCEPTED);
	}//end accepted()

	/**
	 * Advance the run inline and answer what the trigger declares.
	 *
	 * @param array   $response The declared response.
	 * @param FlowRun $run      The queued run.
	 *
	 * @return JSONResponse
	 */
	private function answer(array $response, FlowRun $run): JSONResponse {
		$answer = FlowWebhookResponse::failed(run: $run);
		if ($this->running->advancer !== null) {
			try {
				$answer = FlowWebhookResponse::render(response: $response, run: $this->running->advancer->advance(run: $run, rethrow: true));
			} catch (Throwable $e) {
				$this->running->logger->warning(
					message: '[FlowWebhookController] A call that expects an answer failed: ' . $e->getMessage(),
					context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid()]
				);
			}
		}

		return self::rendered(answer: $answer);
	}//end answer()

	/**
	 * A rendered answer as a JSON response.
	 *
	 * @param array{status: int, headers: array<string, string>, body: mixed} $answer The status, headers and body.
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
	 * A body JSONResponse can carry.
	 *
	 * @param mixed $body The rendered body.
	 *
	 * @return array|string|int|float|bool|\stdClass|\JsonSerializable|null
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
