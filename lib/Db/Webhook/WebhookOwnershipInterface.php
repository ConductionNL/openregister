<?php

/**
 * WebhookOwnershipInterface: one role of WebhookMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Webhook;

use OCA\OpenRegister\Db\Webhook;

/**
 * Webhooks a user owns: create one for them, list them, and disable them all.
 *
 * A role of {@see \OCA\OpenRegister\Db\WebhookMapperInterface}, which extends it.
 */
interface WebhookOwnershipInterface {

	/**
	 * Create a webhook owned by a person from array.
	 *
	 * The owner is set from the given user id, never from the data.
	 *
	 * @param array  $data  Webhook data
	 * @param string $owner The owner's user id
	 *
	 * @return Webhook
	 *
	 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	public function createOwnedFromArray(array $data, string $owner): Webhook;

	/**
	 * The webhooks one user owns, in the active organisation.
	 *
	 * @param string $uid The owner's user id
	 *
	 * @return Webhook[]
	 *
	 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	public function findOwnedBy(string $uid): array;

	/**
	 * Disable every webhook one user owns, in every organisation.
	 *
	 * @param string $uid The owner's user id
	 *
	 * @return int How many webhooks were disabled
	 *
	 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-read
	 */
	public function disableOwnedBy(string $uid): int;
}//end interface
