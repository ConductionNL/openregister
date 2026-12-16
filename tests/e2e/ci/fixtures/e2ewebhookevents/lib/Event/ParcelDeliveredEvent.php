<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\E2eWebhookEvents\Event;

use OCP\EventDispatcher\Event;

/**
 * The stand-in app's own event: it carries no OpenRegister type, only a
 * public payload method.
 */
class ParcelDeliveredEvent extends Event {
	public function __construct(
		private string $parcel,
	) {
		parent::__construct();
	}

	/**
	 * @return array{parcel: string, status: string, recipient: string}
	 */
	public function getPayload(): array {
		return [
			'parcel' => $this->parcel,
			'status' => 'delivered',
			'recipient' => 'Fenna Jansen',
		];
	}
}
