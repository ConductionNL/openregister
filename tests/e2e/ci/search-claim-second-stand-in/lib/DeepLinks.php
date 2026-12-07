<?php

/**
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Test fixture: OpenRegister's generic deep-link listener, bound to this app.
 */

declare(strict_types=1);

namespace OCA\SearchClaimSecondStandIn;

use OCA\OpenRegister\AppHost\Listener\GenericDeepLinkRegistrationListener;
use OCP\App\IAppManager;
use Psr\Log\LoggerInterface;

/**
 * Registers the deep links of this app's src/manifest.json.
 */
class DeepLinks extends GenericDeepLinkRegistrationListener {
	public function __construct(IAppManager $appManager, LoggerInterface $logger) {
		parent::__construct(appId: 'search_claim_second_stand_in', appManager: $appManager, logger: $logger);
	}
}
