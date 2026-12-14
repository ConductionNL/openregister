<?php

/**
 * OpenRegister search query handler services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Everything the search query handler injects, grouped by what it serves.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class SearchQueryHandlerServices {
	/**
	 * Bundle the services.
	 *
	 * @param SearchQuerySchemaLookup $schemas The schema, register and reference readers.
	 * @param SearchQueryLensServices $lenses  The view scope, caller and read history.
	 * @param SearchQueryTermServices $terms   The branch-filter expander and the languages.
	 * @param SearchTrailServices     $trail   The settings, trail recorder and logger.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly SearchQuerySchemaLookup $schemas,
		public readonly SearchQueryLensServices $lenses,
		public readonly SearchQueryTermServices $terms,
		public readonly SearchTrailServices $trail,
	) {
	}//end __construct()
}//end class
