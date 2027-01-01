<?php

/**
 * OpenRegister BaseImportPlanner
 *
 * Reads a whole base export and plans its import: the proposed register,
 * schemas and relations, the row count of each table and the order the
 * tables are loaded in (REQ-IPC-006).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;

/**
 * The plan a person confirms before anything is written.
 *
 * Tables are ordered so a table comes after the tables it links to, which is
 * the order its rows can be written in with their links already resolvable.
 * Links that form a cycle (two tables pointing at each other, or a table at
 * itself) cannot be ordered that way; those tables keep their export order
 * and are named in `deferredLinks`, because their links are resolved only
 * once every table is written.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
class BaseImportPlanner {

	/**
	 * Constructor.
	 *
	 * @param BaseSetReader      $reader   Reads an export of a known product format.
	 * @param BaseSchemaProposer $proposer Turns the set into a register proposal.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function __construct(
		private readonly BaseSetReader $reader,
		private readonly BaseSchemaProposer $proposer,
	) {
	}//end __construct()

	/**
	 * Read an export into a base set.
	 *
	 * @param string $format   The product format.
	 * @param string $filePath Path to the export on disk.
	 *
	 * @return BaseSet The base.
	 *
	 * @throws InvalidArgumentException When the format or the file cannot be read.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function read(string $format, string $filePath): BaseSet {
		return $this->reader->read(format: $format, filePath: $filePath);
	}//end read()

	/**
	 * The proposer the plan uses.
	 *
	 * @return BaseSchemaProposer
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function proposer(): BaseSchemaProposer {
		return $this->proposer;
	}//end proposer()

	/**
	 * The formats a base can be uploaded in.
	 *
	 * @return array<int, string> The formats.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function formats(): array {
		return $this->reader->formats();
	}//end formats()

	/**
	 * Read an export and plan its import. Writes nothing.
	 *
	 * @param string $format   The product format.
	 * @param string $filePath The uploaded export.
	 *
	 * @return array{format: string, proposal: array<string, mixed>, tables: array<string, int>, views: array<string, array<int, string>>,
	 *                       attachments: array<string, array{count: int, bytes: int}>, order: array<int, string>, deferredLinks: array<int, string>}
	 *         The plan.
	 *
	 * @throws InvalidArgumentException When the format is unknown or the file is not an export of it.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function plan(string $format, string $filePath): array {
		$read    = $this->reader->read(format: $format, filePath: $filePath);
		$history = BaseHistoryTables::detect(set: $read);
		$set     = BaseHistoryTables::without(set: $read, history: $history);
		$order   = $this->loadOrder(set: $set);

		return array_merge(
			['format' => strtolower(trim($format)), 'proposal' => $this->proposer->propose(set: $set)],
			self::perTable(set: $set),
			[
				'order' => $order['order'],
				'deferredLinks' => $order['deferred'],
				'history' => BaseHistoryTables::summary(set: $read, history: $history),
			]
		);
	}//end plan()

	/**
	 * Per table of the base: its row count, its views and its declared attachments.
	 *
	 * @param BaseSet $set The base.
	 *
	 * @return array{tables: array<string, int>, views: array<string, array>, attachments: array<string, array>}
	 */
	private static function perTable(BaseSet $set): array {
		return [
			'tables' => array_map(static fn (BaseTable $table): int => count($table->rows), $set->tables),
			'views' => array_map(static fn (BaseTable $table): array => $table->views, $set->tables),
			'attachments' => array_map(static fn (BaseTable $table): array => BaseAttachments::declaredIn(table: $table), $set->tables),
		];
	}//end perTable()

	/**
	 * The tables in an order where each comes after the tables it links to.
	 *
	 * @param BaseSet $set The base.
	 *
	 * @return array{order: array<int, string>, deferred: array<int, string>} The order, and the tables whose links form a cycle.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function loadOrder(BaseSet $set): array {
		$pending = $this->dependencies(set: $set);
		$order   = [];
		$ready   = self::readyTables(pending: $pending, order: $order);
		while ($ready !== []) {
			foreach ($ready as $table) {
				$order[] = (string) $table;
				unset($pending[$table]);
			}

			$ready = self::readyTables(pending: $pending, order: $order);
		}

		$deferred = array_map('strval', array_keys($pending));

		return ['order' => [...$order, ...$deferred], 'deferred' => $deferred];
	}//end loadOrder()

	/**
	 * The pending tables whose every dependency is already in the order.
	 *
	 * @param array<string, array<int, string>> $pending Table to the tables it still needs first.
	 * @param array<int, string>                $order   The tables placed so far.
	 *
	 * @return array<int, string|int> The tables that can be placed next, in export order.
	 */
	private static function readyTables(array $pending, array $order): array {
		return array_keys(array_filter($pending, static fn (array $needs): bool => array_diff($needs, $order) === []));
	}//end readyTables()

	/**
	 * Per table, the other tables of the set it links to.
	 *
	 * A link to the table itself, or to a table outside the set, is no
	 * dependency here: the first is a cycle of one, resolved after the write;
	 * the second becomes a per-row outcome of the proposal.
	 *
	 * @param BaseSet $set The base.
	 *
	 * @return array<string, array<int, string>> Table to the tables it needs first, in export order.
	 */
	private function dependencies(BaseSet $set): array {
		$needs = [];
		foreach ($set->tables as $name => $table) {
			$needs[$name] = $this->linkedTables(set: $set, table: $table);
		}

		return $needs;
	}//end dependencies()

	/**
	 * The other tables of the base that one table links to, each once.
	 *
	 * @param BaseSet   $set   The base.
	 * @param BaseTable $table The table.
	 *
	 * @return array<int, string> The names of the linked tables.
	 */
	private function linkedTables(BaseSet $set, BaseTable $table): array {
		$targets = [];
		foreach ($table->columns as $column) {
			$target = (string)$column->linkTable;
			if ($column->isLink() === true && $target !== $table->name && $set->table(name: $target) !== null) {
				$targets[] = $target;
			}
		}

		return array_values(array_unique($targets));
	}//end linkedTables()
}//end class
