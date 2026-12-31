<?php

/**
 * MagicRequestMemo: what a MagicMapper remembers for the rest of one request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/magic-table-reads/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The request-scoped memos of a MagicMapper: which magic tables exist, the live table list, the
 * column-to-property map per schema and the row total the last UNION search counted.
 *
 * Moved out of MagicMapper as one object (phpmd TooManyFields). Every value here answers a
 * question that cannot change in the middle of a request, or is reset by the mapper when it can.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
final class MagicRequestMemo {

	/**
	 * Whether a magic table exists, by table name.
	 *
	 * Whether a magic table exists changes only when a register/schema pair is
	 * created or dropped, which cannot happen concurrently with the request that
	 * asks. Measured 2026-07-30: an object UPDATE issued 27
	 * `information_schema.tables` probes and a DELETE 27, against 9 for a
	 * create, all asking the same handful of questions repeatedly.
	 *
	 * @var array<string, boolean>
	 */
	public array $tableExists = [];

	/**
	 * How many tables of the statistics walk's list were last marked as existing
	 * in $tableExists (-1: none yet), so the list is copied once per change,
	 * not once per counted table.
	 *
	 * @var integer
	 */
	public int $listedTablesMarked = -1;

	/**
	 * Every live magic table, as the mapper's getLiveMagicTables() lists it; null until first listed.
	 *
	 * That listing reads EVERY magic table from `information_schema` and then
	 * fetches the full register and schema id lists to discard orphans: on one
	 * instance, 2,728 tables. Measured 2026-07-30: an object UPDATE asked 12
	 * times, about 60ms of the request, for an answer that cannot change mid-request.
	 *
	 * @var array<string, array{registerId: int, schemaId: int}>|null
	 */
	public ?array $liveMagicTables = null;

	/**
	 * PERF-12: the column-to-property map per schema id, used by row hydration.
	 *
	 * Without it the schema was re-resolved and the map rebuilt for every single
	 * row in fallback hydration.
	 *
	 * @var array<int, array<string, string>>
	 */
	public array $rowColumnToProperty = [];

	/**
	 * The row total the last single-statement UNION search counted alongside its page.
	 *
	 * Null when the last search ran in several batches, on another path, or
	 * returned no rows (an empty page cannot carry the total).
	 *
	 * @var integer|null
	 */
	public ?int $unionRowTotal = null;

	/**
	 * Forget which tables exist and the live table list, after a table was created or dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function forgetTables(): void {
		$this->tableExists        = [];
		$this->listedTablesMarked = -1;
		$this->liveMagicTables    = null;
	}//end forgetTables()
}//end class
