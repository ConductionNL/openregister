<?php

/**
 * OpenRegister WebhookMappingRunner
 *
 * Runs an event payload through the Mapping a webhook references.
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

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookStores;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * Loads a webhook's Mapping and runs the event payload through it.
 *
 * Every failure is logged and answered with null so the caller falls back to
 * another payload format.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-entity-must-support-an-optional-mapping-reference-for-payload-transformation
 */
class WebhookMappingRunner {

	/**
	 * Constructor
	 *
	 * @param WebhookStores   $stores The mapping mapper and mapping service
	 * @param LoggerInterface $logger The logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WebhookStores $stores,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Apply mapping transformation to event payload
	 *
	 * Loads the referenced Mapping entity and runs the event payload through
	 * MappingService.executeMapping(). Returns null on failure so the caller
	 * can fall back to other formats.
	 *
	 * @param WebhookDelivery $delivery  The webhook (for context) and the raw event
	 * @param int             $mappingId Mapping entity ID
	 *
	 * @return array|null Transformed payload, or null on failure
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-entity-must-support-an-optional-mapping-reference-for-payload-transformation
	 */
	public function apply(WebhookDelivery $delivery, int $mappingId): ?array {
		$mapping = $this->loadMapping(delivery: $delivery, mappingId: $mappingId);
		if ($mapping === null) {
			return null;
		}

		return $this->executeMapping(delivery: $delivery, mapping: $mapping);
	}//end apply()

	/**
	 * Run the event payload through a mapping; null (logged) when the mapping fails.
	 *
	 * @param WebhookDelivery $delivery The webhook (for context) and the raw event.
	 * @param Mapping         $mapping  The mapping the webhook references.
	 *
	 * @return array|null Transformed payload, or null on failure.
	 */
	private function executeMapping(WebhookDelivery $delivery, Mapping $mapping): ?array {
		try {
			return $this->stores->mappingService->executeMapping(mapping: $mapping, input: $this->mappingInput(delivery: $delivery));
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[WebhookService] Mapping transformation failed, falling back to raw payload',
				context: ['file' => __FILE__, 'line' => __LINE__] + $this->mappingLogContext(delivery: $delivery, mappingId: (int) $mapping->getId()) + [
					'mapping_name' => $mapping->getName(),
					'error' => $e->getMessage(),
				]
			);
			return null;
		}
	}//end executeMapping()

	/**
	 * The mapping input: the event payload with the full event context (short event name, timestamp).
	 *
	 * @param WebhookDelivery $delivery The delivery whose event is mapped.
	 *
	 * @return array<string, mixed> The mapping input.
	 */
	private function mappingInput(WebhookDelivery $delivery): array {
		return array_merge(
			$delivery->event->payload,
			[
				'event' => $this->getShortEventName(eventName: $delivery->event->name),
				'timestamp' => date('c'),
			]
		);
	}//end mappingInput()

	/**
	 * The mapping a webhook references, or null (logged) when it is missing or cannot be loaded.
	 *
	 * @param WebhookDelivery $delivery  The delivery (for the webhook in the log).
	 * @param int             $mappingId Mapping entity ID.
	 *
	 * @return Mapping|null The mapping, or null.
	 */
	private function loadMapping(WebhookDelivery $delivery, int $mappingId): ?Mapping {
		try {
			return $this->stores->mappingMapper->find($mappingId);
		} catch (\Exception $e) {
			[$message, $error] = $this->loadFailure(failure: $e);
			$this->logger->warning(
				message: $message,
				context: ['file' => __FILE__, 'line' => __LINE__] + $this->mappingLogContext(delivery: $delivery, mappingId: $mappingId) + $error
			);
			return null;
		}
	}//end loadMapping()

	/**
	 * The log message and extra context for a mapping that could not be loaded.
	 *
	 * @param \Exception $failure What the mapper threw.
	 *
	 * @return array{0: string, 1: array<string, string>} The message and the error context.
	 */
	private function loadFailure(\Exception $failure): array {
		if ($failure instanceof DoesNotExistException) {
			return ['[WebhookService] Webhook references missing mapping, falling back to raw payload', []];
		}

		return ['[WebhookService] Failed to load mapping entity', ['error' => $failure->getMessage()]];
	}//end loadFailure()

	/**
	 * The webhook and mapping ids every mapping log line carries.
	 *
	 * @param WebhookDelivery $delivery  The delivery.
	 * @param int             $mappingId Mapping entity ID.
	 *
	 * @return array{webhook_id: int, mapping_id: int}
	 */
	private function mappingLogContext(WebhookDelivery $delivery, int $mappingId): array {
		return ['webhook_id' => $delivery->webhook->getId(), 'mapping_id' => $mappingId];
	}//end mappingLogContext()

	/**
	 * Get short event class name from fully qualified class name
	 *
	 * @param string $eventName Fully qualified event class name
	 *
	 * @return string Short class name (e.g., "ObjectCreatedEvent")
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	private function getShortEventName(string $eventName): string {
		$parts = explode('\\', $eventName);
		return end($parts);
	}//end getShortEventName()
}//end class
