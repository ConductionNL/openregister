<?php

/**
 * Writes and reads the relation rows a schema property cannot hold.
 *
 * Four acts land here, and each one is an act somebody performs rather than a
 * side effect of a save. That is deliberate: a split is a decision, and an
 * inheritance that happened invisibly during an ordinary write is exactly the
 * kind of access change nobody remembers authorising.
 *
 *  - splitting a record out of one entry of another, keeping the provenance
 *  - deriving a child under a parent, taking the parent's access triad once
 *  - adding an address outside the product as a relation in its own right
 *  - recording, and later withdrawing, a reference somebody wrote in prose
 *
 * The prose half is a SEAM, not a feature: the timeline change owns resolving
 * a pattern out of text and rendering it as a link, and calls
 * {@see self::recordProseReference()} / {@see self::withdrawProseReferences()}
 * to write and withdraw the row.
 *
 * The work itself lives in three collaborators, one per act family: the
 * reader ({@see RelationRowReader}), the lineage recorder
 * ({@see RelationLineageRecorder}) and the link recorder
 * ({@see RelationLinkRecorder}). This class is the one service the container
 * binds for {@see ObjectRelationServiceInterface}. Both sides writing rows would double every
 * mention.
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

/**
 * Records and reads typed relation rows between objects and beyond them.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class ObjectRelationService implements ObjectRelationServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param RelationRowReader $reader Reads rows and declarations with their labels resolved.
	 * @param RelationLineageRecorder $lineage Records splits and derivations.
	 * @param RelationLinkRecorder $links Records external links and prose mentions, and removes rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		private readonly RelationRowReader $reader,
		private readonly RelationLineageRecorder $lineage,
		private readonly RelationLinkRecorder $links,
	) {
	}//end __construct()

	/**
	 * Record that one object was created out of another.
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
	public function recordSplit(ObjectEntity $source, ObjectEntity $created, ?ProvenanceLink $link = null): ObjectRelation {
		return $this->lineage->recordSplit(source: $source, created: $created, link: $link);
	}//end recordSplit()

	/**
	 * What a child takes from its parent at creation, under one relation type.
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
		return $this->lineage->inherit(inheritance: $inheritance);
	}//end inherit()

	/**
	 * Record a child created under a parent, with what it inherited.
	 *
	 * @param Derivation $derivation The parent, the child, the link naming it and what the child inherited.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function recordDerived(Derivation $derivation): ObjectRelation {
		return $this->lineage->recordDerived(derivation: $derivation);
	}//end recordDerived()

	/**
	 * Add an address outside the product as a relation on an object.
	 *
	 * @param RelationEndpoint $source The object the link hangs off, in its register and schema.
	 * @param ExternalLink $link The address, what to call it, and its type or label.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function addExternalLink(RelationEndpoint $source, ExternalLink $link): ObjectRelation {
		return $this->links->addExternalLink(source: $source, link: $link);
	}//end addExternalLink()

	/**
	 * Record a reference somebody wrote in prose, on both sides.
	 *
	 * @param ProseMention $mention The object the text belongs to, the one it names, the anchor and the vocabulary key.
	 *
	 * @return array<int, ObjectRelation> The rows written, one per direction.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function recordProseReference(ProseMention $mention): array {
		return $this->links->recordProseReference(mention: $mention);
	}//end recordProseReference()

	/**
	 * Withdraw every row one piece of text wrote, on both sides.
	 *
	 * @param string $sourceUuid The object the text belongs to.
	 * @param string $anchor The anchor.
	 *
	 * @return int The number of rows withdrawn.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function withdrawProseReferences(string $sourceUuid, string $anchor): int {
		return $this->links->withdrawProseReferences(sourceUuid: $sourceUuid, anchor: $anchor);
	}//end withdrawProseReferences()

	/**
	 * Remove one relation row by its uuid.
	 *
	 * @param string $uuid The row's uuid.
	 *
	 * @return boolean True when a row was removed.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function remove(string $uuid): bool {
		return $this->links->remove(uuid: $uuid);
	}//end remove()

	/**
	 * The relation declaration one property of one schema carries.
	 *
	 * @param int|null $schemaId The schema holding the property.
	 * @param string $property The property name.
	 * @param string $language The BCP-47 tag.
	 *
	 * @return array<string, mixed>|null The descriptor.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function declarationFor(?int $schemaId, string $property, string $language = 'nl'): ?array {
		return $this->reader->declarationFor(schemaId: $schemaId, property: $property, language: $language);
	}//end declarationFor()

	/**
	 * Every stored relation row touching an object, with its labels resolved.
	 *
	 * @param string $objectUuid The object.
	 * @param string $language The BCP-47 tag to resolve labels in.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function relationsFor(string $objectUuid, string $language = 'nl'): array {
		return $this->reader->relationsFor(objectUuid: $objectUuid, language: $language);
	}//end relationsFor()

	/**
	 * One stored row as a client reads it.
	 *
	 * @param ObjectRelation $row The stored row.
	 * @param string $direction One of RelationTypeResolver::DIRECTION_*.
	 * @param string $language The BCP-47 tag.
	 *
	 * @return array<string, mixed> The rendered row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function render(ObjectRelation $row, string $direction, string $language = 'nl'): array {
		return $this->reader->render(row: $row, direction: $direction, language: $language);
	}//end render()

}//end class
