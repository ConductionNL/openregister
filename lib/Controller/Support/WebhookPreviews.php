<?php

/**
 * OpenRegister webhook previews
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
use OCA\OpenRegister\Service\WebhookEvent;
use OCA\OpenRegister\Service\WebhookServiceInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Previews the payload a webhook mapping would send for an event.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookPreviews {

	/**
	 * Maps and delivers a webhook.
	 *
	 * @var WebhookServiceInterface
	 */
	private readonly WebhookServiceInterface $webhookService;

	/**
	 * Constructor.
	 *
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(WebhooksControllerServices $services) {
		$this->webhookService = $services->mappers->webhookService;
	}//end __construct()

	/**
	 * Map an event through a draft webhook's mapping and answer what would be sent.
	 *
	 * @param array<string, mixed> $data The request's parameters: event, payload, mapping and configuration.
	 *
	 * @return JSONResponse The previewed payload and the event name.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function preview(array $data): JSONResponse {
		$eventName = (string)($data['event'] ?? 'OCA\OpenRegister\Event\ObjectCreatedEvent');
		$payload = $data['payload'] ?? null;
		if (is_array($payload) === false) {
			$payload = $this->samplePayload();
		}

		$webhook = $this->draftWebhook(data: $data);
		$preview = $this->webhookService->previewPayload(webhook: $webhook, event: new WebhookEvent(name: $eventName, payload: $payload));

		return new JSONResponse(data: $preview + ['event' => $eventName]);
	}//end preview()

	/**
	 * A created object, in the shape the webhook listener hands a delivery
	 *
	 * @return array
	 */
	private function samplePayload(): array {
		$uuid = '00000000-0000-4000-8000-000000000000';

		return [
			'objectType' => 'object',
			'action' => 'create',
			'object' => ['id' => $uuid, 'title' => 'Sample object'],
			'objectUuid' => $uuid,
			'register' => null,
			'schema' => null,
			'timestamp' => date('c'),
		];
	}//end samplePayload()

	/**
	 * An unsaved webhook carrying the mapping and configuration a preview asks about.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return Webhook The draft.
	 */
	private function draftWebhook(array $data): Webhook {
		$webhook = new Webhook();
		$webhook->hydrate(
			[
				'mapping' => ($data['mapping'] ?? null),
				'configuration' => ($data['configuration'] ?? []),
			]
		);

		return $webhook;
	}//end draftWebhook()
}//end class
