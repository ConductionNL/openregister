<?php

/**
 * One object by any of its identifiers, with its register and schema, across every magic table.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Resolves an identifier to the object and the register and schema that hold it.
 *
 * Every method is described on the implementation of MagicCrossTableReaderInterface.
 */
interface MagicIdentifierLookupInterface {

	/**
	 * Find an object across all magic tables without knowing register/schema upfront.
	 *
	 * This method searches all existing magic tables for an object by its identifier.
	 * It's useful for operations like lock/unlock where the caller doesn't know
	 * which storage backend contains the object.
	 *
	 * @param MagicIdentifierFind $find          The identifier, whether deleted objects count, and the register
	 *                                           to narrow to: a caller that named a register has already said
	 *                                           where the object lives, and null keeps the scan over every table.
	 * @param bool                $_rbac         Whether to apply RBAC checks.
	 * @param bool                $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array{object: ObjectEntity, register: Register|null, schema: Schema|null}
	 * @throws DoesNotExistException If the object is in no magic table.
	 * @spec openspec/specs/magic-table-reads/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function findAcross(MagicIdentifierFind $find, bool $_rbac=true, bool $_multitenancy=true): array;
}//end interface
