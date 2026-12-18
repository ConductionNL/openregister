<?php

/**
 * WebhookLogMetricsInterface: one role of WebhookLogMapperInterface.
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

/**
 * Delivery outcomes and durations, for the observability metrics.
 */
interface WebhookLogMetricsInterface {

	/**
	 * The successful and failed delivery attempts logged since an instant.
	 *
	 * @param DateTime $since The earliest `created` counted.
	 *
	 * @return array{successful: int, failed: int}
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function outcomesSince(DateTime $since): array;

	/**
	 * The delivery durations as cumulative buckets: how many timed attempts took at most each bound.
	 *
	 * @param array<int, int> $boundsMs The bucket upper bounds, in milliseconds.
	 *
	 * @return array{timed: int, sumMs: float, buckets: array<int, int>}
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function deliveryDurationStats(array $boundsMs): array;
}//end interface
