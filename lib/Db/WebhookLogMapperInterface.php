<?php

/**
 * WebhookLogMapperInterface: what callers outside the Db component use of WebhookLogMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\WebhookLog\WebhookLogFinderInterface;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogMetricsInterface;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogRetriesInterface;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogWritesInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\WebhookLogStatisticsInterface;

/**
 * Every public method of WebhookLogMapper, as the union of its roles; getStatistics() is declared on the Search contract it also extends.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface WebhookLogMapperInterface extends
	WebhookLogStatisticsInterface, WebhookLogFinderInterface, WebhookLogRetriesInterface,
	WebhookLogMetricsInterface, WebhookLogWritesInterface
{
}//end interface
