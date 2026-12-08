<?php

/**
 * Whether an object id can name a row of a table, by the types of its id columns.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Db\Schema;

/**
 * Answers, before any query, whether an id fits the table's integer id columns.
 *
 * A slug-shaped id (`public_sector`) against an integer primary key made
 * PostgreSQL raise a type error, which the provider reported as a 502 "the
 * external database returned an error" for what is simply an object that
 * does not exist (#2157). An id part that is not an integer cannot match an
 * integer column, so the read is answered "not found" without a query.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalIdShape {

	/**
	 * Whether every part of the id fits the type its id column declares.
	 *
	 * Only `integer` columns are checked: a string column accepts anything,
	 * and a column the schema does not describe is left to the database.
	 *
	 * @param Schema                                $schema The sourced schema, whose properties carry the column types.
	 * @param array<int, array{0: string, 1: string}> $pairs  The column and value pairs of the id ({@see DbalObjectSourceProvider}).
	 *
	 * @return bool True when the id can name a row.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function fits(Schema $schema, array $pairs): bool {
		$properties = (array)$schema->getProperties();
		foreach ($pairs as [$column, $value]) {
			$definition = ($properties[$column] ?? null);
			if (is_array($definition) === false || ($definition['type'] ?? null) !== 'integer') {
				continue;
			}

			if (preg_match('/^-?\d+$/', $value) !== 1) {
				return false;
			}
		}

		return true;
	}//end fits()
}//end class
