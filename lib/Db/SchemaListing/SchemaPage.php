<?php

/**
 * SchemaPage: one page of a SchemaMapper listing and whether the organisation filter applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaListing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaListing;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * The page a listing or slug read asks for, with its tenancy flag.
 *
 * @spec exclude schema read plumbing of SchemaMapper, not a capability of its own
 */
final class SchemaPage {
	/**
	 * Constructor
	 *
	 * @param ListQuery $query        The limit, offset and column filters.
	 * @param bool      $multitenancy Whether the organisation filter applies.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ListQuery $query,
		public readonly bool $multitenancy,
	) {
	}//end __construct()

	/**
	 * The row to start reading from: the query's offset, 0 when it has none.
	 *
	 * @return int
	 *
	 * @spec exclude schema read plumbing of SchemaMapper, not a capability of its own
	 */
	public function offset(): int {
		return ($this->query->offset ?? 0);
	}//end offset()
}//end class
