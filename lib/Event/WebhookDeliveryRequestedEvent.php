<?php

/**
 * OpenRegister WebhookDeliveryRequestedEvent
 *
 * Dispatched by `WebhookService` right before it sends one delivery to one
 * webhook, on the first attempt and on every retry. An app that guards what
 * leaves the municipality (for example pipelinq's BRP opt-out, which keeps a
 * shielded contact away from third parties) listens for it and calls
 * `withhold()` with a reason; the delivery is then skipped and logged with
 * that reason, and no request is sent. Other webhooks of the same event are
 * not affected.
 *
 * The listener reads the target (id, URL, configuration, so a webhook
 * flagged as the municipality's own system can be exempted), the event name
 * and the payload. It cannot change them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/webhook-delivery-withhold/specs/webhook-payload-mapping/spec.md#requirement-an-app-can-withhold-one-webhook-delivery-before-it-is-sent
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * One webhook delivery about to be sent; a listener may withhold it.
 *
 * @spec openspec/changes/webhook-delivery-withhold/specs/webhook-payload-mapping/spec.md#requirement-an-app-can-withhold-one-webhook-delivery-before-it-is-sent
 */
class WebhookDeliveryRequestedEvent extends Event {

	/**
	 * Why the delivery is withheld, or null while it may go ahead.
	 *
	 * @var string|null
	 */
	private ?string $withheld = null;

	/**
	 * Constructor.
	 *
	 * @param int|null             $webhookId     The webhook's id.
	 * @param string               $url           The URL the delivery would go to.
	 * @param array<string, mixed> $configuration The webhook's configuration, e.g. an `ownSystem` flag.
	 * @param string               $eventName     The event being delivered.
	 * @param array<string, mixed> $payload       The event's payload, before the webhook's mapping.
	 */
	public function __construct(
		private readonly ?int $webhookId,
		private readonly string $url,
		private readonly array $configuration,
		private readonly string $eventName,
		private readonly array $payload,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Withhold this delivery. The first reason given is kept.
	 *
	 * @param string $reason Why, as it goes into the delivery log.
	 *
	 * @return void
	 */
	public function withhold(string $reason): void {
		if ($this->withheld !== null) {
			return;
		}

		$reason         = trim($reason);
		$this->withheld = 'withheld by a listener';
		if ($reason !== '') {
			$this->withheld = $reason;
		}
	}//end withhold()

	/**
	 * Whether a listener withheld the delivery.
	 *
	 * @return bool
	 */
	public function isWithheld(): bool {
		return $this->withheld !== null;
	}//end isWithheld()

	/**
	 * The reason the delivery is withheld, or null when it may go ahead.
	 *
	 * @return string|null
	 */
	public function withheldReason(): ?string {
		return $this->withheld;
	}//end withheldReason()

	/**
	 * The webhook's id.
	 *
	 * @return int|null
	 */
	public function webhookId(): ?int {
		return $this->webhookId;
	}//end webhookId()

	/**
	 * The URL the delivery would go to.
	 *
	 * @return string
	 */
	public function url(): string {
		return $this->url;
	}//end url()

	/**
	 * The webhook's configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function configuration(): array {
		return $this->configuration;
	}//end configuration()

	/**
	 * The event being delivered.
	 *
	 * @return string
	 */
	public function eventName(): string {
		return $this->eventName;
	}//end eventName()

	/**
	 * The event's payload.
	 *
	 * @return array<string, mixed>
	 */
	public function payload(): array {
		return $this->payload;
	}//end payload()
}//end class
