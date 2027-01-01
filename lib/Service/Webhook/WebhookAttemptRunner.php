<?php

/**
 * OpenRegister WebhookAttemptRunner
 *
 * Runs one delivery attempt against its receiver: refused while the receiver's breaker is open,
 * otherwise sent, counted on the breaker and recorded in the log entry.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use Closure;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use OCA\OpenRegister\Service\WebhookDeliveryAttempt;
use OCA\OpenRegister\Service\WebhookDeliveryRecorder;

/**
 * Sends one attempt through a send callback and records how it ended.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
class WebhookAttemptRunner {
	/**
	 * Build the runner.
	 *
	 * @param WebhookDeliveryRecorder $recorder      Records the outcome in the attempt's log entry.
	 * @param WebhookReceiverBreaker  $breaker       The receiver's breaker.
	 * @param Closure                 $failureStatus (RequestException|ConnectException): int, the status a failure counts as.
	 */
	public function __construct(
		private readonly WebhookDeliveryRecorder $recorder,
		private readonly WebhookReceiverBreaker $breaker,
		private readonly Closure $failureStatus,
	) {
	}//end __construct()

	/**
	 * Run the attempt: deferred while the breaker is open, otherwise sent and recorded.
	 *
	 * @param WebhookDeliveryAttempt $attempt The webhook and the log entry of this attempt.
	 * @param Closure                $send    (): array{status_code: int, body: string}, performs the request.
	 *
	 * @return bool Success status
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function run(WebhookDeliveryAttempt $attempt, Closure $send): bool {
		$key     = $this->breaker->key(webhook: $attempt->webhook);
		$refusal = $this->breaker->refusal(key: $key);
		if ($refusal !== null) {
			return $this->breaker->defer(delivery: $attempt, refusal: $refusal);
		}

		try {
			$response = $send();
			$this->breaker->count(key: $key, statusCode: (int) $response['status_code']);
			return $this->recorder->recordResponse(delivery: $attempt, response: $response);
		} catch (\Exception $e) {
			return $this->failed(attempt: $attempt, exception: $e);
		}
	}//end run()

	/**
	 * Record a failed attempt: a request failure counts against the receiver, anything else does not.
	 *
	 * A ConnectException is not a RequestException in Guzzle 7, but a failed delivery all the same,
	 * so it is counted as the receiver's failure and retried while the webhook has retries left.
	 *
	 * @param WebhookDeliveryAttempt $attempt   The attempt that failed.
	 * @param \Exception             $exception What went wrong.
	 *
	 * @return bool Success status
	 */
	private function failed(WebhookDeliveryAttempt $attempt, \Exception $exception): bool {
		if ($exception instanceof RequestException === false && $exception instanceof ConnectException === false) {
			return $this->recorder->recordUnexpectedFailure(delivery: $attempt, exception: $exception);
		}

		$this->breaker->count(
			key: $this->breaker->key(webhook: $attempt->webhook),
			statusCode: ($this->failureStatus)($exception)
		);
		return $this->recorder->recordRequestFailure(delivery: $attempt, exception: $exception);
	}//end failed()
}//end class
