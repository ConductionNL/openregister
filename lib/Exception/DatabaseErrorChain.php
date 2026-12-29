<?php

/**
 * Finds a database error in an exception's chain.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Doctrine\DBAL\Exception as DbalException;
use OCP\DB\Exception as DBException;
use PDOException;
use Throwable;

/**
 * A database error's text names tables, columns and SQL, so it must not reach a client.
 */
final class DatabaseErrorChain {

	/**
	 * The first database error in the failure's chain, or null.
	 *
	 * @param Throwable $failure The failure.
	 *
	 * @return \Exception|null The database error.
	 */
	public static function causeOf(Throwable $failure): \Exception|null {
		for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
			if ($cause instanceof DBException || $cause instanceof DbalException || $cause instanceof PDOException) {
				return $cause;
			}
		}

		return null;
	}//end causeOf()

	/**
	 * The SQLSTATE the failure's chain names, or null.
	 *
	 * Read from the messages, because the drivers and Nextcloud's wrapper all
	 * carry it there as `SQLSTATE[xxxxx]` while only some expose it as a field.
	 *
	 * @param Throwable $failure The failure.
	 *
	 * @return string|null The five-character SQLSTATE.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public static function sqlState(Throwable $failure): ?string {
		for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
			if (preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $cause->getMessage(), $match) === 1) {
				return $match[1];
			}
		}

		return null;
	}//end sqlState()
}//end class
