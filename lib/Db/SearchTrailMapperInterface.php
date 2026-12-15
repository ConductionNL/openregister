<?php

/**
 * SearchTrailMapperInterface: what callers outside the Db component use of SearchTrailMapper.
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

use OCA\OpenRegister\Db\SearchTrail\SearchTrailLogInterface;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailRowsInterface;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailSessionMetricsInterface;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailStatisticsInterface;

/**
 * Every role of SearchTrailMapper together. Callers depend on the thinnest role that covers their use.
 */
interface SearchTrailMapperInterface extends
	SearchTrailRowsInterface,
	SearchTrailLogInterface,
	SearchTrailStatisticsInterface,
	SearchTrailSessionMetricsInterface,
	SearchTrailCleanupInterface {
}//end interface
