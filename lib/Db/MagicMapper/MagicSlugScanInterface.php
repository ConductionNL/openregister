<?php

/**
 * MagicSlugScanInterface: Scans the slugs of a register and schema: duplicates, all slugs and backfill pages.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Scans the slugs of a register and schema: duplicates, all slugs and backfill pages.
 *
 * One role of MagicSlugStoreInterface: a caller that needs only this role types against it.
 */
interface MagicSlugScanInterface {
	/**
	 * List every slug held by more than one live object in a register+schema table.
	 *
	 * Slugs are compared case-folded; the report is keyed by the lower-cased slug.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<string, list<string>> Slug => holder uuids, oldest first.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function findDuplicateSlugs(Register $register, Schema $schema): array;

	/**
	 * Every slug held by a live object in a register+schema table, with its holders.
	 *
	 * Only `_uuid` and `_slug` are read, so this stays cheap on large tables.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<string, list<string>> Slug => holder uuids.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function findAllSlugs(Register $register, Schema $schema): array;

	/**
	 * Page over the live rows of a register+schema table for the slug backfill.
	 *
	 * Keyset-paginated on `_id` (stable while the run writes). Returns the uuid,
	 * the stored slug, `_created` for the oldest-first ordering the caller applies,
	 * and the business data the slug is built from.
	 *
	 * A row that cannot be converted into an object is left out of `rows` and
	 * logged with its uuid, but still counts in `fetched` and moves `lastId`: the
	 * caller pages on what the database returned, so one unreadable row neither
	 * ends the scan early nor is read again.
	 *
	 * @param Register $register   The register.
	 * @param Schema   $schema     The schema.
	 * @param int      $afterId    Last `_id` of the previous page (0 for the first).
	 * @param int      $pageSize   Rows per page.
	 *
	 * @return array{
	 *     rows: list<array{id: int, uuid: string, slug: string|null, created: string|null, object: array}>,
	 *     fetched: int,
	 *     lastId: int
	 * } The convertible rows, how many rows the query returned, and the `_id` of the last one (`$afterId` when none).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function findSlugBackfillPage(Register $register, Schema $schema, int $afterId, int $pageSize): array;
}//end interface
