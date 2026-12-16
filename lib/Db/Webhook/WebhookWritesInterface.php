<?php

/**
 * WebhookWritesInterface: one role of WebhookMapperInterface.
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
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Create, update and delete webhooks, and record a delivery's outcome.
 *
 * A role of {@see \OCA\OpenRegister\Db\WebhookMapperInterface}, which extends it.
 */
interface WebhookWritesInterface {

	/**
	 * Create webhook from array
	 *
	 * @param array $data Webhook data
	 *
	 * @return Webhook
	 */
	public function createFromArray(array $data): Webhook;

	/**
	 * Update webhook from array
	 *
	 * @param int $id Webhook ID
	 * @param array $data Webhook data
	 *
	 * @return Webhook
	 * @throws DoesNotExistException
	 * @throws MultipleObjectsReturnedException
	 */
	public function updateFromArray(int $id, array $data): Webhook;

	/**
	 * Update webhook statistics
	 *
	 * @param Webhook $webhook Webhook to update
	 * @param bool $success Was delivery successful
	 *
	 * @return Webhook
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 */
	public function updateStatistics(Webhook $webhook, bool $success): Webhook;

	/**
	 * Delete a webhook
	 *
	 * @param Entity $entity Webhook entity to delete
	 *
	 * @return Webhook The deleted webhook
	 * @throws \Exception
	 */
	public function delete(Entity $entity): Entity;
}//end interface
