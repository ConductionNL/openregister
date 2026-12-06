<?php

/**
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Test fixture: a leaf app that claims one register and schema pair, the way
 * a fleet app does, so the platform search e2e has an app to search alone.
 */

declare(strict_types=1);

namespace OCA\SearchClaimSecondStandIn\AppInfo;

use OCA\SearchClaimSecondStandIn\DeepLinks;
use OCA\OpenRegister\Event\DeepLinkRegistrationEvent;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers OpenRegister's generic deep-link listener for this app's manifest.
 */
class Application extends App implements IBootstrap {
	public const APP_ID = 'search_claim_second_stand_in';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerEventListener(DeepLinkRegistrationEvent::class, DeepLinks::class);
	}

	public function boot(IBootContext $context): void {
	}
}
