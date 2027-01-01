<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\E2eWebhookEvents\AppInfo;

use OCA\E2eWebhookEvents\Event\ParcelDeliveredEvent;
use OCA\OpenRegister\Event\AppWebhookEvents;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Declares ParcelDeliveredEvent for OpenRegister's webhooks on every request,
 * the way a leaf app does it from boot().
 */
class Application extends App implements IBootstrap {
	public const APP_ID = 'e2ewebhookevents';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
	}

	public function boot(IBootContext $context): void {
		if (class_exists(AppWebhookEvents::class) === false) {
			return;
		}

		AppWebhookEvents::declare(
			dispatcher: $context->getServerContainer()->get(IEventDispatcher::class),
			event: ParcelDeliveredEvent::class,
			name: 'Parcel delivered',
			description: 'A parcel reached its recipient (e2e stand-in)',
			category: 'E2E parcels',
			payload: 'getPayload',
		);
	}
}
