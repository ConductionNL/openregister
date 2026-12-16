<?php

/**
 * ChangeWriterInterface: Builds and records the audit entry for a change to an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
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

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Builds and records the audit entry for a change to an object.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface ChangeWriterInterface
{

	/**
	 * Creates an audit trail for object changes
	 *
	 * @param ObjectEntity|null $old The old state of the object
	 * @param ObjectEntity|null $new The new state of the object
	 * @param string|null $action The action to record. NULL (the default) infers it from which
	 *                            entities are present: no `new` is a delete, no `old` is a create,
	 *                            otherwise an update. A NAMED action is used verbatim — the
	 *                            inference used to overwrite an explicit 'update' because it was
	 *                            indistinguishable from the old default (#2217).
	 * @param array|null $cascadeContext Optional referential-integrity cascade context. When
	 *                                   non-null, the context is folded into the `changed`
	 *                                   column of the initial INSERT (previously this required
	 *                                   a second UPDATE per row, which also invalidated the
	 *                                   hash-chain seal computed at insert time).
	 *
	 * @return AuditTrail The created audit trail
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)          Uuid::v4 is standard Symfony UID pattern
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Audit trail creation requires handling many optional fields
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 */
	public function createAuditTrail(
		?ObjectEntity $old = null, ?ObjectEntity $new = null, ?string $action = null, ?array $cascadeContext = null
	): AuditTrail;

	/**
	 * Record one change to an object: the typed form of {@see createAuditTrail()}.
	 *
	 * It also carries the change's named markers (a revert names the point it
	 * restored), which the positional form has no room for.
	 *
	 * @param AuditedChange $change The old and new state, the action, the cascade context and the markers.
	 *
	 * @return AuditTrail The created (or merged) audit trail
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public function recordChange(AuditedChange $change): AuditTrail;

	/**
	 * Build (but do not persist) an audit trail entity for object changes.
	 *
	 * Contains the complete row-building logic shared by {@see createAuditTrail()}
	 * (single insert) and {@see insertAuditTrails()} (batched multi-row insert),
	 * so both paths produce identical audit rows.
	 *
	 * @param AuditedChange $change The old and new state of the object; the action to record (NULL
	 *                              infers it from which entities are present: no `new` is a delete,
	 *                              no `old` is a create, otherwise an update; a NAMED action is used
	 *                              verbatim, #2217); and the optional referential-integrity cascade
	 *                              context folded into the `changed` column (keys: triggerObject,
	 *                              triggerSchema, action_type, property).
	 *
	 * @return AuditTrail The populated (unpersisted) audit trail entity
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function buildEntry(AuditedChange $change): AuditTrail;

}//end interface
