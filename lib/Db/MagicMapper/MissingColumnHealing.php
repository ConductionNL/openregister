<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Database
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

use Closure;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use Throwable;

/**
 * Decides whether a failed row write is a missing declared column, and mends the table once.
 *
 * A passed column check is remembered, so a column that disappears underneath (renamed or
 * dropped outside OpenRegister) is not noticed by the write. The failure is then an
 * undefined-column error. This class recognises it, runs the mend (forget the remembered
 * check, verify the columns again, add what is missing) and lets the write try once more.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MissingColumnHealing
{

	/**
	 * Constructor.
	 *
	 * @param Closure $mend Receives the register and the schema; forgets the remembered check and verifies the columns again.
	 */
	public function __construct(private readonly Closure $mend)
	{
	}//end __construct()

	/**
	 * Whether the failure says a column the statement names does not exist.
	 *
	 * Covers PostgreSQL (42703, "Undefined column"), MySQL and MariaDB (1054, "Unknown column")
	 * and SQLite ("no such column").
	 *
	 * @param Throwable $error The failure of the write.
	 *
	 * @return bool True for an undefined-column failure.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function isMissingColumn(Throwable $error): bool
	{
		for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
			if (preg_match('/SQLSTATE\[(42703|42S22)\]|Undefined column|Unknown column|no such column/i', $cause->getMessage()) === 1) {
				return true;
			}
		}

		return false;
	}//end isMissingColumn()

	/**
	 * Mend the table when the write failed on a missing column, at most once per write.
	 *
	 * @param Throwable     $error    The failure of the write.
	 * @param MagicRowWrite $write    The write that failed; marked as mended so it retries once.
	 *
	 * @return bool True when the table was mended and the write should run again.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function mends(Throwable $error, MagicRowWrite $write): bool
	{
		if ($write->healed === true || $this->isMissingColumn(error: $error) === false) {
			return false;
		}

		$write->healed = true;
		($this->mend)($write->register, $write->schema);

		return true;
	}//end mends()
}//end class
