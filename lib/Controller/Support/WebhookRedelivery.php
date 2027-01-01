<?php

/**
 * OpenRegister webhook redelivery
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookServiceInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Fires a failed delivery again from its logged payload.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookRedelivery {

	/**
	 * Delivers a webhook.
	 *
	 * @var WebhookServiceInterface
	 */
	private readonly WebhookServiceInterface $webhookService;

	/**
	 * The answer of a failed delivery.
	 *
	 * @var WebhookFailedDelivery
	 */
	private readonly WebhookFailedDelivery $failedDelivery;

	/**
	 * Constructor.
	 *
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(WebhooksControllerServices $services) {
		$this->webhookService = $services->mappers->webhookService;
		$this->failedDelivery = new WebhookFailedDelivery(services: $services);
	}//end __construct()

	/**
	 * Deliver a logged payload again, as the next attempt; the original event data when the payload wraps it.
	 *
	 * @param WebhookLog $log     The failed delivery's log entry.
	 * @param Webhook    $webhook The webhook it was delivered to.
	 *
	 * @return JSONResponse The retry result, or 400 when the log holds no payload
	 */
	public function redeliver(WebhookLog $log, Webhook $webhook): JSONResponse {
		$payload = $this->retryPayload(log: $log);
		if (empty($payload) === true) {
			return new JSONResponse(data: ['error' => 'No payload available for retry'], statusCode: 400);
		}

		$success = $this->webhookService->deliverWebhook(
			new WebhookDelivery(webhook: $webhook, event: self::retryEvent(log: $log, payload: $payload), attempt: $log->getAttempt() + 1)
		);
		if ($success === true) {
			return new JSONResponse(data: ['success' => true, 'message' => 'Webhook retry delivered successfully']);
		}

		return $this->failedDelivery->response(webhookId: $webhook->getId(), message: 'Webhook retry delivery failed');
	}//end redeliver()

	/**
	 * The logged event, to deliver again.
	 *
	 * @param WebhookLog   $log     The failed delivery's log.
	 * @param array<mixed> $payload The payload the log carried.
	 *
	 * @return WebhookEvent The event.
	 */
	private static function retryEvent(WebhookLog $log, array $payload): WebhookEvent {
		return new WebhookEvent(name: $log->getEventClass(), payload: $payload['data'] ?? $payload);
	}//end retryEvent()

	/**
	 * The payload a failed delivery is retried with: the logged request body, else the stored payload.
	 *
	 * @param WebhookLog $log The failed delivery's log entry.
	 *
	 * @return array<mixed> The payload; empty when the log holds none.
	 */
	private function retryPayload(WebhookLog $log): array {
		if ($log->getRequestBody() !== null) {
			$decoded = json_decode($log->getRequestBody(), true);
			if (is_array($decoded) === true) {
				return $decoded;
			}

			return [];
		}

		if ($log->getPayload() !== null) {
			return $log->getPayloadArray();
		}

		return [];
	}//end retryPayload()
}//end class
