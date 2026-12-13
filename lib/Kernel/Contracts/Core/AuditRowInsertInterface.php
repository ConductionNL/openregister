<?php
/**
 * AuditRowInsertInterface: insert one audit-trail row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCP\AppFramework\Db\Entity;

/**
 * Inserts one audit-trail row a caller built itself, as the manual-entity recording does for each entity
 * and for the batch it marks.
 *
 * The audit trail mapper answers it (its Core interface extends this one), so the row takes the same
 * insert path as before. A failed write is thrown.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
interface AuditRowInsertInterface {

	/**
	 * Insert the row through the mapper.
	 *
	 * @param Entity $entity The audit-trail row (an \OCA\OpenRegister\Db\AuditTrail).
	 *
	 * @return Entity The stored row.
	 *
	 * @throws \OCP\DB\Exception When the trail cannot store it.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function insert(Entity $entity): Entity;
}//end interface
