<?php

/**
 * ManualEntityRows — the two row writers of a manual entity call, held together.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

/**
 * The relation-row writer and the audit-row writer a manual entity call uses.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ManualEntityRows {

	/**
	 * Constructor.
	 *
	 * @param ManualEntityRelationRows $relations Writes a relation row per new match position.
	 * @param ManualEntityAuditRows    $audit     Writes the audit-trail rows of a call.
	 */
	public function __construct(
		public readonly ManualEntityRelationRows $relations,
		public readonly ManualEntityAuditRows $audit,
	) {
	}//end __construct()

	/**
	 * The two writers over the mappers a manual entity call was given.
	 *
	 * @param ManualEntityCatalogue $catalogue The entity catalogue and relation mapper.
	 * @param ManualEntityRecording $recording The audit trail mapper.
	 * @param ManualEntityContext   $context   The capacity a new relation row is stamped with.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public static function of(ManualEntityCatalogue $catalogue, ManualEntityRecording $recording, ManualEntityContext $context): self {
		return new self(
			relations: new ManualEntityRelationRows(entityRelationMapper: $catalogue->entityRelationMapper, personCapacity: $context->personCapacity),
			audit: new ManualEntityAuditRows(auditTrailMapper: $recording->auditTrailMapper),
		);
	}//end of()
}//end class
