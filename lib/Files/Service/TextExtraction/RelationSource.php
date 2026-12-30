<?php

/**
 * RelationSource
 *
 * Sets where an entity relation was found: the file or object its chunk belongs
 * to and the archive member the text came from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderFindInterface;
use Psr\Container\ContainerInterface;

/**
 * Resolves the source of a relation.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\TextExtraction
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class RelationSource {

	/**
	 * The longest archive member path a relation keeps (the `archive_member` column's length).
	 *
	 * @var integer
	 */
	private const MEMBER_LENGTH = 1024;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container The app container the object lookup resolves its mapper from.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Set where a relation's chunk came from: its file or object, and its archive member.
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param Chunk          $chunk    The chunk the relation was detected in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function mark(EntityRelation $relation, Chunk $chunk): void {
		$this->setSource(relation: $relation, chunk: $chunk);
		$relation->setArchiveMember(self::memberOf(chunk: $chunk));
	}//end mark()

	/**
	 * The archive member path a chunk belongs to, cut to the stored length; null outside an archive.
	 *
	 * Archive extraction writes each member's chunks under the archive file with
	 * `positionReference.member`, so detection over the archive runs member by
	 * member and each relation names the member its chunk came from.
	 *
	 * @param Chunk $chunk The chunk the entity was found in.
	 *
	 * @return string|null The member path, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	private static function memberOf(Chunk $chunk): ?string {
		$member = ($chunk->getPositionReference()['member'] ?? null);
		if (is_string($member) === false || $member === '') {
			return null;
		}

		return mb_substr($member, 0, self::MEMBER_LENGTH);
	}//end memberOf()

	/**
	 * Set the source references on a relation from the chunk's source type.
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param Chunk          $chunk    The chunk the entity was found in.
	 *
	 * @return void
	 */
	private function setSource(EntityRelation $relation, Chunk $chunk): void {
		if ($chunk->getSourceType() === 'file') {
			$relation->setFileId($chunk->getSourceId());
			return;
		}

		if ($chunk->getSourceType() === 'object') {
			$relation->setObjectId($chunk->getSourceId());

			// Populate disambiguating columns so DSAR /
			// retention-enforcement composition can resolve the
			// owning object deterministically across magic-tables.
			// The int `object_id` alone collides because magic-table
			// sequences are scoped per-table.
			$this->populateObjectContextOnRelation(
				relation: $relation,
				objectId: $chunk->getSourceId()
			);
		}
	}//end setSource()

	/**
	 * Populate the disambiguating object-context columns on a relation.
	 *
	 * Magic-table id sequences are scoped per-table, so the same
	 * `object_id` int can collide across tables. Storing the owning
	 * register slug + schema slug + object uuid makes downstream
	 * lookups (DSAR composition, retention enforcement) deterministic.
	 *
	 * Best-effort: on any failure (object not found, mapper throws,
	 * etc.) the legacy `object_id` is still set and the new columns
	 * stay null — preserves current behaviour.
	 *
	 * @param EntityRelation $relation Relation being persisted.
	 * @param int $objectId Magic-table object id.
	 *
	 * @return void
	 */
	private function populateObjectContextOnRelation(EntityRelation $relation, int $objectId): void {
		// Resolved lazily through the injected app container (the mapper's own
		// graph reaches back into this service's collaborators), never through
		// `\OC::$server`: outside a booted Nextcloud that autowires an unbounded
		// cycle and eats all memory (19 GB on 2026-09-08).
		if ($this->container === null) {
			return;
		}

		$object = $this->contextObject(objectId: $objectId);
		if ($object === null) {
			// Best-effort enrichment; leave the new columns null.
			return;
		}

		$relation->setRegisterId((string)$object->getRegister());
		$relation->setSchemaId((string)$object->getSchema());
		$relation->setObjectUuid((string)$object->getUuid());

	}//end populateObjectContextOnRelation()

	/**
	 * The object a relation was found in, read without RBAC or multitenancy; null when it cannot be read.
	 *
	 * @param int $objectId The object id.
	 *
	 * @return mixed The object, or null.
	 */
	private function contextObject(int $objectId): mixed {
		try {
			$objectMapper = $this->container->get(ObjectReaderFindInterface::class);
			return $objectMapper->find(
				$objectId,
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end contextObject()

}//end class
