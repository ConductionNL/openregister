<?php

/**
 * Records links somebody adds by hand or writes in prose, and removes relation rows.
 *
 * The prose half is a SEAM, not a feature: the timeline change resolves a pattern
 * out of text and calls recordProseReference() / withdrawProseReferences() to
 * write and withdraw the row. Both sides writing rows would double every mention.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCP\IUserSession;

/**
 * Writes external-link and prose-mention rows, and removes rows.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class RelationLinkRecorder implements ObjectRelationLinksInterface, ObjectRelationProseInterface {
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
	 * Add an address outside the product as a relation on an object.
	 *
	 * A URL pasted into a description is invisible to the reverse view, the
	 * graph and the export. As a row with a title and a type it is in all
	 * three, and it costs no new concept: a relation target that happens not
	 * to be an object.
	 *
	 * @param RelationEndpoint $source The object the link hangs off, in its register and schema.
	 * @param ExternalLink $link The address, what to call it, and its type or label.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @throws InvalidArgumentException When the address is not one.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function addExternalLink(RelationEndpoint $source, ExternalLink $link): ObjectRelation {
		return $this->mapper->createFromArray(
			['sourceUuid' => $source->uuid, 'sourceRegister' => $source->register, 'sourceSchema' => $source->schema]
			+ $this->fields->externalTarget(url: $link->url, title: $link->title)
			+ $this->externalDetail(link: $link)
		);
	}//end addExternalLink()

	/**
	 * The kind, origin, type, label and author of a manually added external link.
	 *
	 * @param ExternalLink $link The link, with its relation type and label.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function externalDetail(ExternalLink $link): array {
		return [
			'kind' => ObjectRelation::KIND_EXTERNAL,
			'origin' => ObjectRelation::ORIGIN_MANUAL,
			'relationType' => $link->relationType,
			'label' => $link->label,
			'createdBy' => $this->actor(),
		];
	}//end externalDetail()

	/**
	 * Record a reference somebody wrote in prose, on both sides.
	 *
	 * The seam with the timeline change: it resolves the pattern out of the
	 * text and renders the link, and calls this to write the row. One row per
	 * direction, both carrying the same anchor, so withdrawing the text
	 * withdraws both and leaves neither half of a link behind.
	 *
	 * Idempotent per anchor and target: saving the same note twice does not
	 * write the mention twice.
	 *
	 * @param ProseMention $mention The object the text belongs to and the one it names, each in its
	 *                              register and schema; the anchor that identifies the text so it can
	 *                              be withdrawn; and the vocabulary key, when there is one.
	 *
	 * @return array<int, ObjectRelation> The rows written, one per direction.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function recordProseReference(ProseMention $mention): array {
		if ($this->isNewProseReference(mention: $mention) === false) {
			return [];
		}

		// The second row is the far side. A mention is a link somebody reading
		// the OTHER object should see, which is the whole reason the corpus
		// counts it as a relation rather than as formatting.
		return [
			$this->proseRow(mention: $mention),
			$this->proseRow(mention: $mention->reversed()),
		];
	}//end recordProseReference()

	/**
	 * Whether a mention links two different objects and is not already recorded under its anchor.
	 *
	 * @param ProseMention $mention The object whose text carries the mention, the object it mentions and the anchor.
	 *
	 * @return bool True when the mention should be written.
	 */
	private function isNewProseReference(ProseMention $mention): bool {
		$sourceUuid = $mention->source->uuid;
		$targetUuid = $mention->target->uuid;
		if ($sourceUuid === '' || $targetUuid === '' || $sourceUuid === $targetUuid) {
			return false;
		}

		return $this->isRecorded(mention: $mention) === false;
	}//end isNewProseReference()

	/**
	 * Whether a mention of the target is already recorded under the anchor.
	 *
	 * @param ProseMention $mention The object whose text carries the mention, the object it mentions and the anchor.
	 *
	 * @return bool True when it is.
	 */
	private function isRecorded(ProseMention $mention): bool {
		foreach ($this->mapper->findByAnchor(sourceUuid: $mention->source->uuid, anchor: $mention->anchor) as $existing) {
			if ($existing->getTargetUuid() === $mention->target->uuid) {
				return true;
			}
		}

		return false;
	}//end isRecorded()

	/**
	 * Write one side of a prose reference.
	 *
	 * @param ProseMention $mention The mention, seen from the row's source.
	 *
	 * @return ObjectRelation The row.
	 */
	private function proseRow(ProseMention $mention): ObjectRelation {
		return $this->mapper->createFromArray(
			[
				'sourceUuid' => $mention->source->uuid,
				'sourceRegister' => $mention->source->register,
				'sourceSchema' => $mention->source->schema,
				'targetUuid' => $mention->target->uuid,
				'targetRegister' => $mention->target->register,
				'targetSchema' => $mention->target->schema,
				'kind' => ObjectRelation::KIND_OBJECT,
				'origin' => ObjectRelation::ORIGIN_PROSE,
			] + ['relationType' => $mention->relationType, 'anchor' => $mention->anchor, 'createdBy' => $this->actor()]
		);
	}//end proseRow()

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
		$removed = 0;
		foreach ($this->mapper->findByAnchor(sourceUuid: $sourceUuid, anchor: $anchor) as $row) {
			$target = (string)$row->getTargetUuid();
			if ($target !== '') {
				$removed += $this->mapper->deleteByAnchor(sourceUuid: $target, anchor: $anchor);
			}
		}

		return ($removed + $this->mapper->deleteByAnchor(sourceUuid: $sourceUuid, anchor: $anchor));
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
		try {
			$row = $this->mapper->findByUuid(uuid: $uuid);
		} catch (\Exception $e) {
			return false;
		}

		$this->mapper->delete($row);

		return true;
	}//end remove()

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
