<?php

/**
 * OpenRegister Owned Webhook Owners
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ActionCheckInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCP\IUserManager;

/**
 * What an owned webhook's owner is checked against: the person, their rights, and the webhook to disable.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-read
 */
final readonly class OwnedWebhookOwners {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IUserManager           $users      Looks the owner up.
	 * @param ActionCheckInterface   $actionAuth The action-rights matrix.
	 * @param WebhookMapperInterface $webhooks   Disables a webhook whose owner may no longer own it.
	 */
	public function __construct(
		public IUserManager $users,
		public ActionCheckInterface $actionAuth,
		public WebhookMapperInterface $webhooks,
	) {
	}//end __construct()
}//end class
