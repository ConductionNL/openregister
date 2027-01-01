<?php

/**
 * WebhookLogRetriesInterface: one role of WebhookLogMapperInterface.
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

use DateTime;
use OCA\OpenRegister\Db\WebhookLog;

/**
 * The failed deliveries that wait for a retry.
 */
interface WebhookLogRetriesInterface {

	/**
	 * Find failed logs that need retry
	 *
	 * @param DateTime $before Before timestamp
	 *
	 * @return WebhookLog[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\WebhookLog>
	 */
	public function findFailedForRetry(DateTime $before): array;

	/**
	 * How many failed deliveries are waiting for a retry that is not yet due.
	 *
	 * @param DateTime $now The clock instant.
	 *
	 * @return int The count.
	 */
	public function countPendingRetries(DateTime $now): int;
}//end interface
