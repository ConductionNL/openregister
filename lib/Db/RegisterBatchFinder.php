<?php

/**
 * The registers of a batch of ids, leaving out the ids that do not resolve.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception as DbException;
use Psr\Log\LoggerInterface;

/**
 * Finds each id of a batch through RegisterMapper::find() and keeps the ones that resolve.
 *
 * RegisterMapper::findMultiple() builds one per call. An id that does not
 * resolve to exactly one register is left out and logged at debug level; a
 * database error drops that id rather than failing the whole batch, and is
 * logged as a warning.
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */
final class RegisterBatchFinder {

	/**
	 * Logged at debug level when an id does not resolve to one register.
	 */
	public const SKIP_UNRESOLVED = '[RegisterMapper] findMultiple skips a register id that does not resolve';

	/**
	 * Logged as a warning when an id is left out after a database error.
	 */
	public const SKIP_DB_ERROR = '[RegisterMapper] findMultiple skips a register after a database error';

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger the skipped ids are written to.
	 * @param \Closure        $find   RegisterMapper::find(), which finds one register or throws.
	 *
	 * @phpstan-param \Closure(int|string $id, bool $_rbac, bool $_multitenancy): Register $find
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly \Closure $find,
	) {
	}//end __construct()

	/**
	 * The registers of these ids that resolve, in the order of the ids.
	 *
	 * @param array $ids          The register ids, slugs or uuids.
	 * @param bool  $rbac         Whether to apply RBAC permission checks.
	 * @param bool  $multitenancy Whether to apply multi-tenancy filtering.
	 *
	 * @return list<Register> The registers found.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flags are RegisterMapper::findMultiple()'s, passed on.
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function registers(array $ids, bool $rbac, bool $multitenancy): array {
		$result = [];
		foreach ($ids as $id) {
			$register = $this->findOrSkip(lookup: new RegisterLookup(id: $id, rbac: $rbac, multitenancy: $multitenancy));
			if ($register !== null) {
				$result[] = $register;
			}
		}

		return $result;
	}//end registers()

	/**
	 * Find one register of the batch, or null when it is left out.
	 *
	 * @param RegisterLookup $lookup The id and filter flags.
	 *
	 * @return Register|null The register, or null when it is skipped.
	 */
	private function findOrSkip(RegisterLookup $lookup): ?Register {
		try {
			return ($this->find)($lookup->id, $lookup->rbac, $lookup->multitenancy);
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			// Ids that do not resolve to exactly one register are left out of the result.
			$this->logger->debug(message: self::SKIP_UNRESOLVED, context: ['id' => $lookup->id, 'exception' => $e->getMessage()]);
		} catch (DbException $e) {
			// A database error drops this id from the result rather than failing the whole batch.
			$this->logger->warning(message: self::SKIP_DB_ERROR, context: ['id' => $lookup->id, 'exception' => $e->getMessage()]);
		}

		return null;
	}//end findOrSkip()
}//end class
