<?php

/**
 * Where a related-row subquery reads from and joins to, and in which SQL dialect.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

/**
 * How the related rows of a query are stored: JSON in the objects table or columns in a magic table, and which magic-table columns hold text.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class RelatedRowStorage {

	/**
	 * Bundle the storage layout.
	 *
	 * @param string             $shape       `RelatedRowExistsClause::STORAGE_JSON` or `STORAGE_COLUMNS`.
	 * @param array<int, string> $textColumns The properties a magic table stores as text.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public string $shape = RelatedRowExistsClause::STORAGE_JSON,
		public array $textColumns = [],
	) {
	}//end __construct()
}//end class
