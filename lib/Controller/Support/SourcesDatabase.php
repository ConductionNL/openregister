<?php

/**
 * OpenRegister sources database
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;

/**
 * The database side of the sources API: reading a database source and previewing its queries.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourcesDatabase {
	/**
	 * Bundle the services.
	 *
	 * @param SourcesDatabaseReading $reading      The connections and the introspection
	 * @param QueryPreviewInterface  $queryPreview Previews a query-backed schema's SQL
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public readonly SourcesDatabaseReading $reading,
		public readonly QueryPreviewInterface $queryPreview,
	) {
	}//end __construct()
}//end class
