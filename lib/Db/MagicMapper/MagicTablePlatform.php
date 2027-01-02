<?php

/**
 * MagicTablePlatform: the database platform a magic table's DDL is written for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Whether the platform is PostgreSQL, and how it stores JSON columns.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTablePlatform {

	/**
	 * Constructor.
	 *
	 * @param bool $isPostgres        Whether the platform is PostgreSQL.
	 * @param bool $jsonAsText        Whether JSON is stored as checked text, as on MariaDB.
	 * @param bool $orderedJsonAsText Whether order-preserving JSON is stored as checked text, as on MySQL.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Optional: only MariaDB and MySQL differ
	 */
	public function __construct(
		public readonly bool $isPostgres,
		public readonly bool $jsonAsText=false,
		public readonly bool $orderedJsonAsText=false,
	) {
	}//end __construct()
}//end class
