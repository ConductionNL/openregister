<?php

/**
 * OpenRegister MagicSearchSettings
 *
 * The configuration and cache a magic table search reads its text matching settings from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\IAppConfig;
use OCP\ICache;

/**
 * The configuration and cache a magic table search reads its text matching settings from.
 */
final readonly class MagicSearchSettings {
	/**
	 * @param IAppConfig|null              $appConfig Holds the administrator's accent folding choice
	 * @param TextSearchConfiguration|null $textSearch The configuration an operator-free `_search` is also matched with on PostgreSQL
	 * @param ICache|null                  $probeCache Keeps the catalogue probes' present answers across requests
	 */
	public function __construct(
		public ?IAppConfig $appConfig = null,
		public ?TextSearchConfiguration $textSearch = null,
		public ?ICache $probeCache = null,
	) {
	}//end __construct()
}//end class
