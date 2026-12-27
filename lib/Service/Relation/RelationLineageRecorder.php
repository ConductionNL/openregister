<?php

/**
 * Records where an object came from: a split out of another, or a child derived under a parent.
 *
 * Both are acts somebody performs, recorded once with their provenance. A child
 * takes its parent's values once, at creation, and the row says what it took.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Relation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCP\IUserSession;

/**
 * Writes split and derivation rows, and works out what a child inherits.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class RelationLineageRecorder implements ObjectRelationLineageInterface {
	/**
	 * Shapes the fields of the rows this class writes or reads.
	 *
	 * @var RelationRowFields
	 */
	private readonly RelationRowFields $fields;

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationMapperInterface $mapper The relation row mapper.
	 * @param IUserSession|null $userSession Who is writing the row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		private readonly ObjectRelationMapperInterface $mapper,
		private readonly ?IUserSession $userSession = null,
	) {
		$this->fields = new RelationRowFields();
	}//end __construct()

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
	#[\Override]
	public function recordSplit(
		ObjectEntity $source,
		ObjectEntity $created,
		?ProvenanceLink $link = null,
	): ObjectRelation {
		$link ??= new ProvenanceLink();
		return $this->mapper->createFromArray(
			$this->fields->splitLink(from: $created, to: $source)
			+ ['relationType' => $link->relationType, 'sourceEntry' => $link->entry, 'createdBy' => $this->actor()]
		);
	}//end recordSplit()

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
	#[\Override]
	public function inherit(ParentInheritance $inheritance): array {
		$parentData = $inheritance->parent->getObject();
		$childData = $inheritance->childData;
		$record = [];

		foreach ($inheritance->inherits as $role => $property) {
			// A value the child already carries is the child's own. Inheritance
			// fills a gap; it does not overrule what somebody typed.
			if ($this->fields->hasValue(data: $parentData, property: $property) === false
				|| $this->fields->hasValue(data: $childData, property: $property) === true
			) {
				continue;
			}

			$childData[$property] = $parentData[$property];
			$record[$role] = ['property' => $property, 'value' => $parentData[$property]];
		}

		return ['data' => $childData, 'inherited' => $record];
	}//end inherit()

	/**
	 * Record a child created under a parent, with what it inherited.
	 *
	 * A derivation and a split are the same act seen twice: a sub-case started
	 * from a timeline entry is both.
	 *
	 * @param Derivation $derivation The parent, the child, the link naming it and what the child inherited.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function recordDerived(Derivation $derivation): ObjectRelation {
		return $this->mapper->createFromArray(
			$this->fields->derivedLink(from: $derivation->child, to: $derivation->parent)
			+ [
				'relationType' => $derivation->link->relationType,
				'sourceEntry' => $derivation->link->entry,
				'inherited' => $this->fields->recordOf(inherited: $derivation->inherited),
			]
			+ ['createdBy' => $this->actor()]
		);
	}//end recordDerived()

	/**
	 * Who is writing the row, when anybody is.
	 *
	 * @return string|null The user id.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function actor(): ?string {
		return $this->userSession?->getUser()?->getUID();
	}//end actor()

}//end class
