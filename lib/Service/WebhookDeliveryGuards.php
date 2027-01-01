<?php

/**
 * OpenRegister webhook delivery guards
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Webhook\WebhookDeliveryWithhold;

/**
 * The two checks a delivery passes before it is sent: what an owned webhook may see, and whether an app withholds it.
 */
final class WebhookDeliveryGuards {
	/**
	 * Bundle the guards.
	 *
	 * @param OwnedWebhookView|null        $ownedView What an owned webhook may deliver; without it an owned webhook delivers nothing
	 * @param WebhookDeliveryWithhold|null $withhold  Asks the apps whether a delivery may be sent; without it every delivery goes
	 */
	public function __construct(
		public readonly ?OwnedWebhookView $ownedView = null,
		public readonly ?WebhookDeliveryWithhold $withhold = null,
	) {
	}//end __construct()
}//end class
