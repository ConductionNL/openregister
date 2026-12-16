<?php

/**
 * The relation rows on an object, as the object relations API reads and writes them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Relation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;

/**
 * Record the lineage of an object: inheritance from a parent, derivation and split.
 */
interface ObjectRelationLineageInterface {

	/**
	 * What a child takes from its parent at creation, under one relation type.
	 *
	 * Taken ONCE, here, and recorded. Live inheritance of a classification
	 * would mean that changing the parent silently reclassifies every child,
	 * which is an access change nobody authorised; the child takes the values
	 * as they stand, the row says it did, and a later change to the parent is
	 * a decision somebody makes again.
	 *
	 * Only properties the parent actually carries are inherited, and the record
	 * holds only what was really taken. A role mapped onto a property the
	 * parent does not have inherits nothing rather than inheriting null, so
	 * "the child carries the parent's confidentiality" and "the child has no
	 * confidentiality" never look the same afterwards.
	 *
	 * @param ParentInheritance $inheritance The parent, the child's data so far and the roles inherited.
	 *
	 * @return array{data: array<string, mixed>, inherited: array<string, mixed>}
	 *         The child's data with the inherited values applied, and the record.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function inherit(ParentInheritance $inheritance): array;

	/**
	 * Record a child created under a parent, with what it inherited.
	 *
	 * @param Derivation $derivation The parent, the child, the link naming it and what the child inherited.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function recordDerived(Derivation $derivation): ObjectRelation;

	/**
	 * Record that one object was created out of another.
	 *
	 * The entry is the whole point. Zammad splits a ticket and keeps no
	 * provenance column, and the lane said so; copying the act without copying
	 * the omission costs one row and answers "why does this zaak exist" for
	 * the rest of its life. One melding that turns out to be two zaken is
	 * routine, and the second zaak with no trail back is a record nobody can
	 * account for.
	 *
	 * @param ObjectEntity $source The object the new one came out of.
	 * @param ObjectEntity $created The new object.
	 * @param ProvenanceLink|null $link The entry of the source it came out of and the vocabulary key naming the link.
	 *
	 * @return ObjectRelation The provenance row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function recordSplit(
		ObjectEntity $source,
		ObjectEntity $created,
		?ProvenanceLink $link = null,
	): ObjectRelation;
}//end interface
