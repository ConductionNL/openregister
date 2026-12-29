<?php

/**
 * ScanTable: the magic table a scan reads and the database platform it renders for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The magic table a scan reads, and the platform its predicates are rendered for.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanTable {

	/**
	 * Name a scanned table.
	 *
	 * @param string $name     The magic table name, without the table prefix
	 * @param string $platform The platform short name: postgres, mysql or sqlite
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $platform,
	) {
	}//end __construct()

	/**
	 * A column name in the platform's identifier quotes: backticks on MySQL, double quotes elsewhere.
	 *
	 * @param string $column The column name, already sanitised
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function quoted(string $column): string {
		$quote = '"';
		if ($this->platform === 'mysql') {
			$quote = '`';
		}

		return $quote.$column.$quote;
	}//end quoted()

	/**
	 * Whether the table lives on Postgres.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function isPostgres(): bool {
		return $this->platform === 'postgres';
	}//end isPostgres()
}//end class
