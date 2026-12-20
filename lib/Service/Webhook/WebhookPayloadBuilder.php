<?php

/**
 * OpenRegister WebhookPayloadBuilder
 *
 * The payload a webhook delivery sends for one event.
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
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-entity-must-support-an-optional-mapping-reference-for-payload-transformation
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventAttributes;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookEvent;

/**
 * Builds the payload of a webhook delivery: payload as is, mapped, CloudEvents or standard.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-entity-must-support-an-optional-mapping-reference-for-payload-transformation
 */
class WebhookPayloadBuilder {

	/**
	 * Constructor
	 *
	 * @param WebhookMappingRunner               $mappings The runner of the webhook's Mapping
	 * @param CloudEventFormatterInterface|null $formatter The CloudEvents formatter, when installed
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WebhookMappingRunner $mappings,
		private readonly ?CloudEventFormatterInterface $formatter = null,
	) {
	}//end __construct()

	/**
	 * The payload a delivery of this webhook would send for one event, without sending it
	 *
	 * The body comes from build(), the method a delivery uses, so the
	 * preview cannot drift from what is sent. `mapped` says whether the mapping
	 * shaped it: a delivery whose mapping is missing or fails falls back to the
	 * standard payload, and the preview must not show that fallback as mapped.
	 *
	 * @param Webhook      $webhook The webhook, saved or as the dialog holds it.
	 * @param WebhookEvent $event   The event name and payload.
	 *
	 * @return array{payload: array, mapped: bool}
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function preview(Webhook $webhook, WebhookEvent $event): array {
		$delivery = new WebhookDelivery(webhook: $webhook, event: $event);
		$mapped = false;
		$mappingId = $webhook->getMapping();
		if ($mappingId !== null) {
			$mapped = $this->mappings->apply(delivery: $delivery, mappingId: $mappingId) !== null;
		}

		return [
			'payload' => $this->build(delivery: $delivery),
			'mapped' => $mapped,
		];
	}//end preview()

	/**
	 * Build webhook payload
	 *
	 * Builds the webhook payload using one of three strategies (in priority order):
	 * 1. Mapping transformation — if webhook references a Mapping entity
	 * 2. CloudEvents format — if configured via useCloudEvents
	 * 3. Standard format — default
	 *
	 * @param WebhookDelivery $delivery The webhook, the event and the delivery attempt number
	 *
	 * @return array Webhook payload in mapped, CloudEvents, or standard format.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-entity-must-support-an-optional-mapping-reference-for-payload-transformation
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-a-webhook-may-send-the-event-payload-as-it-is-req-ptd-002
	 */
	public function build(WebhookDelivery $delivery): array {
		// Strategy 0: the receiver reads the event payload itself (configuration.payloadAsIs).
		if ($delivery->webhook->sendsPayloadAsIs() === true) {
			return $delivery->event->payload;
		}

		// Strategy 1: Apply mapping transformation if webhook references a Mapping entity;
		// fall through to the other formats when there is none or it failed.
		$mappedPayload = $this->mappedPayload(delivery: $delivery);
		if ($mappedPayload !== null) {
			return $mappedPayload;
		}

		// Strategy 2: Use CloudEvents format if configured and formatter is available.
		$config = $delivery->webhook->getConfigurationArray();
		if ($this->usesCloudEvents(config: $config) === true) {
			return $this->cloudEventPayload(delivery: $delivery, config: $config);
		}

		// Strategy 3: Use standard format.
		return self::standardPayload(delivery: $delivery);
	}//end build()

	/**
	 * The payload the webhook's Mapping makes of the event, if it references one.
	 *
	 * @param WebhookDelivery $delivery The webhook, the event and the delivery attempt number
	 *
	 * @return array|null The mapped payload, or null when there is no mapping or it failed.
	 */
	private function mappedPayload(WebhookDelivery $delivery): ?array {
		$mappingId = $delivery->webhook->getMapping();
		if ($mappingId === null) {
			return null;
		}

		return $this->mappings->apply(delivery: $delivery, mappingId: $mappingId);
	}//end mappedPayload()

	/**
	 * Whether the webhook asks for CloudEvents and a formatter is there to make them.
	 *
	 * @param array $config The webhook's configuration.
	 *
	 * @return bool True when the payload is sent in CloudEvents format.
	 */
	private function usesCloudEvents(array $config): bool {
		return ($config['useCloudEvents'] ?? false) === true && $this->formatter !== null;
	}//end usesCloudEvents()

	/**
	 * The standard payload: the event, the webhook, the data, a timestamp and the attempt.
	 *
	 * @param WebhookDelivery $delivery The webhook, the event and the delivery attempt number
	 *
	 * @return array The standard payload.
	 */
	private static function standardPayload(WebhookDelivery $delivery): array {
		return [
			'event' => $delivery->event->name,
			'webhook' => [
				'id' => $delivery->webhook->getUuid(),
				'name' => $delivery->webhook->getName(),
			],
			'data' => $delivery->event->payload,
			'timestamp' => date('c'),
			'attempt' => $delivery->attempt,
		];
	}//end standardPayload()

	/**
	 * The event payload, enriched with the webhook and attempt, as a CloudEvent.
	 *
	 * @param WebhookDelivery      $delivery The webhook, the event and the delivery attempt number.
	 * @param array<string, mixed> $config   The webhook configuration (cloudEventSource, cloudEventSubject).
	 *
	 * @return array The CloudEvents payload.
	 */
	private function cloudEventPayload(WebhookDelivery $delivery, array $config): array {
		return $this->formatter->formatAsCloudEvent(
			attributes: new CloudEventAttributes(
				type: $delivery->event->name,
				source: $config['cloudEventSource'] ?? null,
				subject: $config['cloudEventSubject'] ?? null
			),
			payload: self::enrichedPayload(delivery: $delivery)
		);
	}//end cloudEventPayload()

	/**
	 * The event payload with the webhook and the delivery attempt added.
	 *
	 * @param WebhookDelivery $delivery The webhook, the event and the delivery attempt number.
	 *
	 * @return array<string, mixed> The enriched payload.
	 */
	private static function enrichedPayload(WebhookDelivery $delivery): array {
		return array_merge(
			$delivery->event->payload,
			[
				'webhook' => ['id' => $delivery->webhook->getUuid(), 'name' => $delivery->webhook->getName()],
				'attempt' => $delivery->attempt,
			]
		);
	}//end enrichedPayload()
}//end class
