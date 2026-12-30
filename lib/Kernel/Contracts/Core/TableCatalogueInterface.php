<?php

/**
 * Core port: the table catalogue of a database that has no information_schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Answers a table catalogue question where `information_schema` does not exist (SQLite).
 *
 * A caller asks `applies()` first and keeps its own `information_schema` query when it is false.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
interface TableCatalogueInterface {
	/**
	 * Whether the connection is SQLite, so this catalogue is the one to ask.
	 *
	 * @return bool
	 */
	public function applies(): bool;

	/**
	 * Whether a table exists.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 *
	 * @return bool
	 */
	public function tableExists(string $fullTableName): bool;

	/**
	 * The names of the tables matching a LIKE pattern.
	 *
	 * @param string $pattern The LIKE pattern, with the prefix.
	 *
	 * @return list<string>
	 */
	public function tableNamesLike(string $pattern): array;
}//end interface
