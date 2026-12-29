<?php

/**
 * MagicMetadataColumns: the fixed columns of every magic table.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The metadata columns every magic table carries.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicMetadataColumns {
	/**
	 * Column definitions of the metadata columns, keyed by column name, beside this class.
	 *
	 * Notes on single columns:
	 * - `_uuid` is 40 long: ArchiMate identifiers are max 39 chars (id-{uuid-36}).
	 * - `_summary` changed from varchar(500) to text to support longer summaries.
	 * - `_last_user_activity`: when a person last wrote the row; `_updated` moves on
	 *   every write. Retrofitted onto existing tables by addMissingColumns(), like `_frozen`.
	 * - `_files` and the columns after it are JSON columns for complex data.
	 * - `_quality`: platform-owned quality assessment. Lives here rather than in the
	 *   object body so a schema does not have to declare `qualityScore` as an ordinary
	 *   property just to be scored, which put a number field the platform overwrites
	 *   on every form the schema drives.
	 * - `_not_supplied`: the `@notSupplied` record of a body: which properties were left
	 *   out on purpose, and why. A body key, not a property, so without its own column
	 *   a read dropped it (see MagicNotSuppliedColumn).
	 * - `_archived`: the archive marker. A column rather than a key inside `_retention`
	 *   because the default list query has to exclude archived rows in SQL, and a JSON
	 *   member cannot carry the `IS NULL` the exclusion is built on. No migration
	 *   accompanies it: syncTableForRegisterSchema() retrofits a missing metadata column
	 *   onto every existing magic table through addMissingColumns(), which is how
	 *   `_retention` and `_tmlo` arrived.
	 * - `_frozen`: the freeze marker. Separate from `_archived` because the two states
	 *   differ in exactly the way that matters to a query: a frozen object stays in the
	 *   working list, an archived one leaves it. Collapsing them would force every
	 *   caller to pick a wrong half.
	 * - `_status`: the explicit lifecycle status (decision 180): `draft`, `active`, or
	 *   NULL for every object written before it existed, whose status is deduced from
	 *   its dates as before. A column, not a JSON member, because the list query hides
	 *   other people's drafts in SQL. Added to existing tables by addMissingColumns(),
	 *   like `_frozen`.
	 */
	private const FILE = __DIR__ . '/magic-metadata-columns.json';

	/**
	 * The definitions, read once per process.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $all = null;

	/**
	 * Column definitions of the metadata columns, keyed by column name.
	 *
	 * @return array<string, array<string, mixed>> Column name => definition.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public static function all(): array {
		if (self::$all === null) {
			self::$all = json_decode((string) file_get_contents(self::FILE), true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$all;
	}//end all()
}//end class
