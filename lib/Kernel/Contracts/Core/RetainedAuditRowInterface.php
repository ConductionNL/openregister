<?php
/**
 * RetainedAuditRowInterface: stamp a caller-built audit row with its retention expiry and insert it.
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

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\Entity;

/**
 * Writes an audit-trail row a caller outside Core built itself: the file audit (downloads, bulk
 * downloads) and the entity-relation decision audit.
 *
 * The audit trail mapper answers it (its Core interface extends this one), so the row takes the same
 * expiry rule and the same insert path as before. A failed write is thrown.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
interface RetainedAuditRowInterface {

	/**
	 * Stamp the row's retention expiry from the object it describes, before it is inserted.
	 *
	 * @param AuditTrail        $auditTrail   The row to stamp.
	 * @param ObjectEntity|null $objectEntity The object the row describes, or null when it could not be found.
	 *
	 * @return AuditTrail The same row, stamped.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function applyRetentionExpiry(AuditTrail $auditTrail, ?ObjectEntity $objectEntity): AuditTrail;

	/**
	 * Insert the row through the mapper.
	 *
	 * @param AuditTrail $entity The audit-trail row.
	 *
	 * @return AuditTrail The stored row.
	 *
	 * @throws \OCP\DB\Exception When the trail cannot store it.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function insert(Entity $entity): Entity;
}//end interface
