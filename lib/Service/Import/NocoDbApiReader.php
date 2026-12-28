<?php

/**
 * NocoDbApiReader: reads one NocoDB base over its REST API for one export call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use OCP\Http\Client\IClientService;

/**
 * Reads the base a NocoDbSession names (title, tables with columns and views,
 * every record, link fields as linked ids) in the shape of a NocoDB base export.
 * It lives for one export call only, so the session and its token are never kept.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class NocoDbApiReader {

	/**
	 * Rows per page of the records and links endpoints.
	 *
	 * @var int
	 */
	private const PAGE = 1000;

	/**
	 * NocoDB's link column types.
	 *
	 * @var array<int, string>
	 */
	private const LINKS = ['LinkToAnotherRecord', 'Links'];

	/**
	 * The session's GETs on the NocoDB API.
	 *
	 * @var NocoDbApiClient
	 */
	private readonly NocoDbApiClient $api;

	/**
	 * Constructor.
	 *
	 * @param IClientService $clients Nextcloud's HTTP client (it refuses local addresses unless the instance allows them).
	 * @param NocoDbSession  $session The checked address, base id and token.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function __construct(
		IClientService $clients,
		private readonly NocoDbSession $session,
	) {
		$this->api = new NocoDbApiClient(clients: $clients, session: $session);
	}//end __construct()

	/**
	 * Read the base: title, tables with columns and views, and every record.
	 *
	 *
	 * @return array<string, mixed> The base in the export's shape.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function base(): array {
		$baseId = $this->session->baseId;
		$base   = $this->get(path: '/api/v2/meta/bases/'.$baseId);
		$listed = $this->get(path: '/api/v2/meta/bases/'.$baseId.'/tables');
		$tables = $this->tables(entries: (array) ($listed['list'] ?? []));
		if ($tables === []) {
			throw new InvalidArgumentException('The NocoDB base "'.$baseId.'" holds no tables.');
		}

		return ['title' => (string) ($base['title'] ?? $baseId), 'tables' => $tables];
	}//end base()

	/**
	 * Read every listed table that carries an id, within the row limit.
	 *
	 * @param array<int, mixed> $entries The tables as the base lists them.
	 *
	 * @return array<int, array<string, mixed>> The tables in the export's shape.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function tables(array $entries): array {
		$tables = [];
		$rows   = 0;
		foreach ($entries as $entry) {
			$table = $this->table(entry: $entry, budget: (NocoDbConnection::MAX_ROWS - $rows));
			if ($table === null) {
				continue;
			}

			$rows    += count($table['records']);
			$tables[] = $table;
		}

		return $tables;
	}//end tables()

	/**
	 * Read one table: its meta, its records and their links.
	 *
	 * @param mixed         $entry   The table as the base lists it.
	 * @param int           $budget  How many rows may still be read.
	 *
	 * @return array<string, mixed>|null The table in the export's shape, or null when it carries no id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function table(mixed $entry, int $budget): ?array {
		$tableId = (string) ($entry['id'] ?? '');
		if ($tableId === '') {
			return null;
		}

		$meta    = $this->get(path: '/api/v2/meta/tables/'.rawurlencode($tableId));
		$records = $this->records(tableId: $tableId, budget: $budget);
		return [
			'id'      => $tableId,
			'title'   => (string) ($meta['title'] ?? $entry['title'] ?? $tableId),
			'columns' => (array) ($meta['columns'] ?? []),
			'views'   => (array) ($meta['views'] ?? []),
			'records' => $this->withLinks(links: self::linkPaths(tableId: $tableId, meta: $meta), records: $records),
		];
	}//end table()

	/**
	 * Every record of one table as listed (link fields still hold a count).
	 *
	 * @param string        $tableId The table id.
	 * @param int           $budget  How many rows may still be read.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 *
	 * @throws InvalidArgumentException When the table holds more rows than the budget.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function records(string $tableId, int $budget): array {
		$records = [];
		$offset  = 0;
		do {
			$page    = $this->get(path: '/api/v2/tables/'.rawurlencode($tableId).'/records'.self::pageQuery(offset: $offset));
			$list    = (array) ($page['list'] ?? []);
			$records = [...$records, ...self::arrayRows(list: $list)];
			if (count($records) > $budget) {
				throw self::tooManyRows(baseId: $this->session->baseId);
			}

			$offset += count($list);
		} while (self::isLastPage(page: $page, list: $list) === false);

		return $records;
	}//end records()

	/**
	 * The query of one page of a NocoDB list, from an offset.
	 *
	 * @param int $offset How many entries earlier pages held.
	 *
	 * @return string The query string, with its leading `?`.
	 */
	private static function pageQuery(int $offset): string {
		return '?limit='.self::PAGE.'&offset='.$offset;
	}//end pageQuery()

	/**
	 * The refusal of a base that holds more rows than one import reads.
	 *
	 * @param string $baseId The base id, for the message.
	 *
	 * @return InvalidArgumentException The refusal to throw.
	 */
	private static function tooManyRows(string $baseId): InvalidArgumentException {
		return new InvalidArgumentException(
			'The NocoDB base "'.$baseId.'" holds more than '.NocoDbConnection::MAX_ROWS.' rows; import it from its export instead.'
		);
	}//end tooManyRows()

	/**
	 * The records of one table with each link field as the list of linked ids.
	 *
	 * @param array<string, string>            $links   Link column records path (up to the record id) => the column's title.
	 * @param array<int, array<string, mixed>> $records The records as listed.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function withLinks(array $links, array $records): array {
		foreach ($links as $path => $title) {
			foreach ($records as $index => $record) {
				$records[$index][$title] = [];
				if (self::hasLinks(record: $record, title: $title) === true) {
					$records[$index][$title] = $this->linked(recordLinks: $path.rawurlencode((string) $record['Id']));
				}
			}
		}

		return $records;
	}//end withLinks()

	/**
	 * The ids one record links to through one link column.
	 *
	 * @param string $recordLinks The link column's records path for this record.
	 *
	 * @return array<int, array{Id: mixed}> The linked records by id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function linked(string $recordLinks): array {
		$linked = [];
		$offset = 0;
		do {
			$page   = $this->get(path: $recordLinks.self::pageQuery(offset: $offset));
			$list   = self::pageList(page: $page);
			$linked = [...$linked, ...self::idsOf(list: $list)];

			$offset += count($list);
		} while (self::isLastPage(page: $page, list: $list) === false);

		return $linked;
	}//end linked()

	/**
	 * Whether a listed record has an id and a link field that names any link.
	 *
	 * @param array<string, mixed> $record The record as listed.
	 * @param string               $title  The link column's title.
	 *
	 * @return bool
	 */
	private static function hasLinks(array $record, string $title): bool {
		return isset($record['Id']) === true && in_array(($record[$title] ?? null), [null, 0, []], true) === false;
	}//end hasLinks()

	/**
	 * Whether a page is the last: NocoDB says so, or it came back empty.
	 *
	 * @param array<string, mixed> $page The decoded page.
	 * @param array<int, mixed>    $list The page's records.
	 *
	 * @return bool
	 */
	private static function isLastPage(array $page, array $list): bool {
		return ($page['pageInfo']['isLastPage'] ?? true) === true || $list === [];
	}//end isLastPage()

	/**
	 * The records of a list that are records (arrays).
	 *
	 * @param array<mixed> $list The listed entries.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function arrayRows(array $list): array {
		$rows = [];
		foreach ($list as $record) {
			if (is_array($record) === true) {
				$rows[] = $record;
			}
		}

		return $rows;
	}//end arrayRows()

	/**
	 * A page's records as a list; a single record answered on its own is wrapped.
	 *
	 * @param array<string, mixed> $page The decoded page.
	 *
	 * @return array<int, mixed>
	 */
	private static function pageList(array $page): array {
		$list = (array) ($page['list'] ?? []);
		if (array_is_list($list) === false) {
			return [$list];
		}

		return $list;
	}//end pageList()

	/**
	 * The ids of the records in a list that carry one.
	 *
	 * @param array<int, mixed> $list The records.
	 *
	 * @return array<int, array{Id: mixed}>
	 */
	private static function idsOf(array $list): array {
		$ids = [];
		foreach ($list as $target) {
			if (is_array($target) === true && isset($target['Id']) === true) {
				$ids[] = ['Id' => $target['Id']];
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * The records path of every stored link column of a table, up to the record id.
	 *
	 * @param string               $tableId The table id.
	 * @param array<string, mixed> $meta    The table's meta.
	 *
	 * @return array<string, string> Records path => the column's title.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private static function linkPaths(string $tableId, array $meta): array {
		$links = [];
		foreach ((array) ($meta['columns'] ?? []) as $column) {
			$columnId = (string) ($column['id'] ?? '');
			if ($columnId !== '' && self::isStoredLink(column: $column) === true) {
				$links['/api/v2/tables/'.rawurlencode($tableId).'/links/'.rawurlencode($columnId).'/records/'] = (string) ($column['title'] ?? '');
			}
		}

		return $links;
	}//end linkPaths()

	/**
	 * Whether a column is a link the records store: a link type, not a system
	 * column and not the has-many side of a relation.
	 *
	 * @param mixed $column The column as listed.
	 *
	 * @return bool
	 */
	private static function isStoredLink(mixed $column): bool {
		if (is_array($column) === false || in_array(($column['uidt'] ?? ''), self::LINKS, true) === false) {
			return false;
		}

		return in_array(($column['system'] ?? false), [true, 1, '1'], true) === false && ($column['colOptions']['type'] ?? '') !== 'hm';
	}//end isStoredLink()

	/**
	 * One GET on the NocoDB API, decoded.
	 *
	 * @param string $path The path with query.
	 *
	 * @return array<string, mixed> The decoded answer.
	 *
	 * @throws InvalidArgumentException When NocoDB cannot be reached, refuses or answers something else than JSON.
	 */
	private function get(string $path): array {
		return $this->api->get(path: $path);
	}//end get()
}//end class
