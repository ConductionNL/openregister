<?php

/**
 * MagicTableAlreadyExists: recognises a CREATE TABLE that lost a race.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Exception\DatabaseErrorChain;
use Throwable;

/**
 * Whether a failed CREATE TABLE failed because the table was just created by another request.
 *
 * PostgreSQL answers a concurrent `CREATE TABLE IF NOT EXISTS` with 42P07
 * (relation already exists) or with 23505 on its type catalogue
 * (`pg_type_typname_nsp_index`); MySQL and MariaDB answer 42S01.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableAlreadyExists {

	/**
	 * Whether the failure is a table that already exists.
	 *
	 * @param Throwable $failure The failure of the CREATE TABLE.
	 *
	 * @return bool True when the table exists now.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public static function isCause(Throwable $failure): bool {
		$state = DatabaseErrorChain::sqlState(failure: $failure);
		if ($state === '42P07' || $state === '42S01') {
			return true;
		}

		if ($state !== '23505') {
			return false;
		}

		for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
			if (str_contains($cause->getMessage(), 'pg_type_typname_nsp_index') === true) {
				return true;
			}
		}

		return false;
	}//end isCause()
}//end class
