<?php

/**
 * MagicColumnDriftRetry
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/archive/2026-12-05-a-read-repairs-a-missing-column/specs/magic-table-reads/spec.md#requirement-a-read-on-a-table-missing-a-schema-column-repairs-the-table-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\DB\Exception as DbException;
use Throwable;

/**
 * Runs a read on a magic table and, when the database refuses it because a
 * column the schema declares is missing, syncs the table once and reads again.
 *
 * A table falls behind its schema when the schema changes and nothing has
 * synced the table yet (a property renamed by a re-import, a schema edited on
 * another node). Reads do not sync on every request, for speed, so until the
 * next write or import every list and count of that schema failed with
 * "Unknown column". The happy path costs nothing: the sync runs only after
 * the database has named the problem, and only once per read.
 *
 * @spec openspec/changes/archive/2026-12-05-a-read-repairs-a-missing-column/specs/magic-table-reads/spec.md#requirement-a-read-on-a-table-missing-a-schema-column-repairs-the-table-once
 */
final class MagicColumnDriftRetry {
	/**
	 * The Doctrine exception a missing column raises, named so no Doctrine type is imported.
	 */
	private const DOCTRINE_INVALID_FIELD = 'Doctrine\\DBAL\\Exception\\InvalidFieldNameException';

	/**
	 * Run the read; on a missing column, run the repair once and read again.
	 *
	 * A second failure, or a failure of the repair itself, is thrown as the
	 * original read failure would have been.
	 *
	 * @param callable(): mixed $read   The read.
	 * @param callable(): void  $repair Brings the table's columns in line with its schema.
	 *
	 * @return mixed What the read returns.
	 *
	 * @throws Throwable The read's failure when it is not a missing column, or the retry's.
	 *
	 * @spec openspec/changes/archive/2026-12-05-a-read-repairs-a-missing-column/specs/magic-table-reads/spec.md#requirement-a-read-on-a-table-missing-a-schema-column-repairs-the-table-once
	 */
	public function run(callable $read, callable $repair): mixed {
		try {
			return $read();
		} catch (Throwable $error) {
			if (self::isMissingColumn(error: $error) === false) {
				throw $error;
			}

			try {
				$repair();
			} catch (Throwable) {
				throw $error;
			}

			return $read();
		}
	}//end run()

	/**
	 * Whether a failure, or any failure it wraps, is the database naming a column that does not exist.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return bool True for a missing column.
	 *
	 * @spec openspec/changes/archive/2026-12-05-a-read-repairs-a-missing-column/specs/magic-table-reads/spec.md#requirement-a-read-on-a-table-missing-a-schema-column-repairs-the-table-once
	 */
	public static function isMissingColumn(Throwable $error): bool {
		for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
			if ($cause instanceof DbException && $cause->getReason() === DbException::REASON_INVALID_FIELD_NAME) {
				return true;
			}

			if (is_a($cause, self::DOCTRINE_INVALID_FIELD) === true) {
				return true;
			}
		}

		return false;
	}//end isMissingColumn()
}//end class
