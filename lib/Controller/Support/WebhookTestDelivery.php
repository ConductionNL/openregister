<?php

/**
 * OpenRegister webhook test delivery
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

use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookServiceInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Fires a test payload at a webhook and answers how it went.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookTestDelivery {

	/**
	 * Webhook mapper.
	 *
	 * @var WebhookMapperInterface
	 */
	private readonly WebhookMapperInterface $webhookMapper;

	/**
	 * Delivers a webhook.
	 *
	 * @var WebhookServiceInterface
	 */
	private readonly WebhookServiceInterface $webhookService;

	/**
	 * Logs a failure and answers it.
	 *
	 * @var WebhookFailures
	 */
	private readonly WebhookFailures $failures;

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
		$this->webhookMapper = $services->mappers->webhookMapper;
		$this->webhookService = $services->mappers->webhookService;
		$this->failures = new WebhookFailures(services: $services);
		$this->failedDelivery = new WebhookFailedDelivery(services: $services);
	}//end __construct()

	/**
	 * Send the test payload to a webhook and answer with the outcome.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return JSONResponse 200 on success, or the failure with what the latest log says.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException when the webhook does not exist; WebhooksController::test() answers 404
	 * @throws \GuzzleHttp\Exception\GuzzleException when the delivery request fails; WebhooksController::test() answers the failure
	 * @throws \Exception when anything else goes wrong; WebhooksController::test() answers the failure
	 */
	public function deliver(int $id): JSONResponse {
		$success = $this->deliverPayload(webhook: $this->webhookMapper->find($id));

		return $this->outcome(webhookId: $id, success: $success);
	}//end deliver()

	/**
	 * Log a test delivery the HTTP client refused and answer 500 with its message.
	 *
	 * @param int             $id The webhook id.
	 * @param GuzzleException $e  What went wrong.
	 *
	 * @return JSONResponse The 500 response.
	 */
	public function failed(int $id, GuzzleException $e): JSONResponse {
		$this->failures->logged(
			message: '[WebhooksController] Error testing webhook: ' . $e->getMessage(),
			context: ['id' => $id, 'trace' => $e->getTraceAsString()]
		);

		return $this->failures->answered(data: ['success' => false, 'message' => 'Test webhook delivery failed: ' . $e->getMessage()]);
	}//end failed()

	/**
	 * The response to a test delivery: success, or the failed-delivery response.
	 *
	 * @param int  $webhookId The webhook id.
	 * @param bool $success   Whether the test payload was delivered.
	 *
	 * @return JSONResponse
	 */
	private function outcome(int $webhookId, bool $success): JSONResponse {
		if ($success === true) {
			return new JSONResponse(data: ['success' => true, 'message' => 'Test webhook delivered successfully']);
		}

		return $this->failedDelivery->response(webhookId: $webhookId, message: 'Test webhook delivery failed');
	}//end outcome()

	/**
	 * Deliver the test payload to a webhook.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return bool Whether it was delivered.
	 *
	 * @throws GuzzleException When the transport fails.
	 */
	private function deliverPayload(Webhook $webhook): bool {
		$testPayload = [
			'test' => true,
			'message' => 'This is a test webhook from OpenRegister',
			'timestamp' => date('c'),
		];

		return $this->webhookService->deliverWebhook(
			new WebhookDelivery(webhook: $webhook, event: new WebhookEvent(name: 'OCA\OpenRegister\Event\TestEvent', payload: $testPayload), attempt: 1)
		);
	}//end deliverPayload()
}//end class
