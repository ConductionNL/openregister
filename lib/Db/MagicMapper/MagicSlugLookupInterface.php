<?php

/**
 * MagicSlugLookupInterface: Looks slugs up in one table, picks the slug for a move and writes the slug column.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * Looks slugs up in one table, picks the slug for a move and writes the slug column.
 *
 * One role of MagicSlugStoreInterface: a caller that needs only this role types against it.
 */
interface MagicSlugLookupInterface {
	/**
	 * The live objects whose slug starts with a prefix, as slug => uuid pairs.
	 *
	 * For the seed import to find an object stored under a suffixed slug (`<slug>-<14 digits>`);
	 * the caller keeps the rows that really are a suffixed variant. No RBAC or multitenancy
	 * filter, as for every slug uniqueness query.
	 *
	 * @param RegisterSchema $table  The register and schema whose table to use.
	 * @param string         $prefix The slug prefix, taken literally.
	 * @param int            $limit  Most rows to return.
	 *
	 * @return list<array{slug: string, uuid: string}> The matches.
	 */
	public function findSlugsByPrefix(RegisterSchema $table, string $prefix, int $limit=50): array;

	/**
	 * The slug an object keeps when a move or migration takes it to another register or schema (#4037).
	 *
	 * Resolved lazily, as on restore: the slug handler needs this mapper.
	 *
	 * @param ObjectEntity   $entity The object being moved (still carrying its uuid).
	 * @param RegisterSchema $table  The target register and schema.
	 *
	 * @return string|null The slug to store at the target.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-object-slugs-must-be-unique-within-a-register-and-schema-and-a-colliding-slug-must-not-be-written
	 */
	public function slugForMove(ObjectEntity $entity, RegisterSchema $table): ?string;

	/**
	 * Return the uuids of live objects that hold a slug in one register+schema table.
	 *
	 * No RBAC or multitenancy filter: uniqueness is a property of the data, so a
	 * caller who cannot see the holder must still not take its slug. Soft-deleted
	 * rows hold no slug, as on the read path.
	 *
	 * @param RegisterSchema $table       The register and schema whose table to use.
	 * @param string         $slug        The slug to look for.
	 * @param string|null $excludeUuid The object being saved, which never collides with itself.
	 *
	 * @return list<string> The holders' uuids (at most one: enough to know the slug is taken).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-object-slugs-must-be-unique-within-a-register-and-schema-and-a-colliding-slug-must-not-be-written
	 */
	public function findSlugHolders(RegisterSchema $table, string $slug, ?string $excludeUuid=null): array;

	/**
	 * Load the slug state a bulk save or a backfill decides against, in two queries.
	 *
	 * `holders` maps each requested slug to the live uuids holding it; `stored`
	 * maps each requested uuid to the slug its live row holds now (null when the
	 * row has none, absent when the row does not exist yet). The IN lists are
	 * split into chunks of 1,000 values. No access filter, as findSlugHolders().
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 * @param list<string>   $slugs Candidate slugs.
	 * @param list<string>   $uuids Uuids of the rows being decided.
	 *
	 * @return array{holders: array<string, list<string>>, stored: array<string, string|null>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	public function findSlugState(RegisterSchema $table, array $slugs, array $uuids): array;

	/**
	 * Write one object's slug column directly, for the slug backfill.
	 *
	 * No version bump, audit-trail entry or object event: the slug is derived
	 * metadata, the same as openregister:backfill-system-owner (design D11).
	 *
	 * Only when the row still has no slug (null or empty), so a save that set
	 * the slug while the backfill was planning is not undone.
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 * @param string         $uuid  The object.
	 * @param string         $slug  The new slug.
	 *
	 * @return int Rows updated: 0 when the row changed in the meantime.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function updateSlugColumn(RegisterSchema $table, string $uuid, string $slug): int;
}//end interface
