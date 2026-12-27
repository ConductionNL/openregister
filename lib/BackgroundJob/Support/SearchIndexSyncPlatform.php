<?php

/**
 * OpenRegister search index sync platform
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCP\IConfig;
use OCP\IDBConnection;

/**
 * The database and app config the search index sync reads its watermark and rows through.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SearchIndexSyncPlatform {
	/**
	 * Bundle the services.
	 *
	 * @param IDBConnection $db     Database connection the sync reads changed rows through.
	 * @param IConfig       $config App config holding the sync settings.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly IConfig $config,
	) {
	}//end __construct()
}//end class
