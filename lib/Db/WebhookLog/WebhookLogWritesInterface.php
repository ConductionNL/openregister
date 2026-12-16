<?php

/**
 * WebhookLogWritesInterface: one role of WebhookLogMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\WebhookLog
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

namespace OCA\OpenRegister\Db\WebhookLog;

use OCA\OpenRegister\Db\WebhookLog;
use OCP\AppFramework\Db\Entity;

/**
 * Insert and update webhook delivery logs.
 */
interface WebhookLogWritesInterface {

	/**
	 * Insert a new webhook log
	 *
	 * @param Entity $entity WebhookLog entity to insert
	 *
	 * @return WebhookLog The inserted log
	 *
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update a webhook log
	 *
	 * @param Entity $entity WebhookLog entity to update
	 *
	 * @return WebhookLog The updated log
	 *
	 */
	public function update(Entity $entity): Entity;
}//end interface
