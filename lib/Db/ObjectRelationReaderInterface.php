<?php

/**
 * ObjectRelationReaderInterface: read stored relation rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

/**
 * Read stored relation rows: by source, by target, by text anchor, by uuid, and
 * every row touching a set of objects.
 *
 * A role of ObjectRelationMapperInterface, which extends it; the registrar binds
 * it to ObjectRelationMapper.
 */
interface ObjectRelationReaderInterface {

	/**
	 * The rows one text anchor wrote.
	 *
	 * @param string $sourceUuid The object the text belongs to.
	 * @param string $anchor The anchor.
	 *
	 * @return ObjectRelation[] The rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function findByAnchor(string $sourceUuid, string $anchor): array;

	/**
	 * The rows an object is the source of.
	 *
	 * @param string $sourceUuid The object's uuid.
	 * @param string|null $kind Optional `object` / `external` filter.
	 *
	 * @return ObjectRelation[] The rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function findBySource(string $sourceUuid, ?string $kind = null): array;

	/**
	 * The rows an object is the target of.
	 *
	 * @param string $targetUuid The object's uuid.
	 *
	 * @return ObjectRelation[] The rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function findByTarget(string $targetUuid): array;

	/**
	 * One row by its uuid.
	 *
	 * @param string $uuid The row's uuid.
	 *
	 * @return ObjectRelation The row.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no row has that uuid.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException When more than one does.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function findByUuid(string $uuid): ObjectRelation;

	/**
	 * Every row touching any of a set of objects, in either direction.
	 *
	 * One query per graph level rather than one per node: a level of forty
	 * nodes is one round trip, which is the difference between a graph read
	 * that returns and one that does not.
	 *
	 * @param array<int, string> $uuids The objects at this level.
	 *
	 * @return ObjectRelation[] The rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function findTouching(array $uuids): array;
}//end interface
