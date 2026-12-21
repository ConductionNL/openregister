<?php

/**
 * NocoDbPages: reads the pages, records and link columns NocoDB answers with.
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

/**
 * The shape of NocoDB's answers: whether a page is the last, its records,
 * the ids they link to, and which columns of a table are stored links.
 *
 * Split off NocoDbConnection, which builds one in its constructor.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class NocoDbPages {

	/**
	 * NocoDB's link column types.
	 *
	 * @var array<int, string>
	 */
	private const LINKS = ['LinkToAnotherRecord', 'Links'];

	/**
	 * Whether a listed record has an id and a link field that names any link.
	 *
	 * @param array<string, mixed> $record The record as listed.
	 * @param string               $title  The link column's title.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function hasLinks(array $record, string $title): bool {
		return isset($record['Id']) === true && in_array(($record[$title] ?? null), [null, 0, []], true) === false;
	}//end hasLinks()

	/**
	 * Whether a page is the last: NocoDB says so, or it came back empty.
	 *
	 * @param array<string, mixed> $page The decoded page.
	 * @param array<int, mixed>    $list The page's records.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function isLastPage(array $page, array $list): bool {
		return ($page['pageInfo']['isLastPage'] ?? true) === true || $list === [];
	}//end isLastPage()

	/**
	 * The records of a list that are records (arrays).
	 *
	 * @param array<mixed> $list The listed entries.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function arrayRows(array $list): array {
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
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function pageList(array $page): array {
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
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function idsOf(array $list): array {
		$ids = [];
		foreach ($list as $target) {
			if (is_array($target) === true && isset($target['Id']) === true) {
				$ids[] = ['Id' => $target['Id']];
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * The stored link columns of a table, by column id.
	 *
	 * @param array<string, mixed> $meta The table's meta.
	 *
	 * @return array<string, string> Column id => title.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function linkColumns(array $meta): array {
		$links = [];
		foreach ((array) ($meta['columns'] ?? []) as $column) {
			if ($this->isStoredLink(column: $column) === true) {
				$links[(string) ($column['id'] ?? '')] = (string) ($column['title'] ?? '');
			}
		}

		unset($links['']);
		return $links;
	}//end linkColumns()

	/**
	 * Whether a column is a link the records store: a link type, not a system
	 * column and not the has-many side of a relation.
	 *
	 * @param mixed $column The column as listed.
	 *
	 * @return bool
	 */
	private function isStoredLink(mixed $column): bool {
		if (is_array($column) === false || in_array(($column['uidt'] ?? ''), self::LINKS, true) === false) {
			return false;
		}

		return in_array(($column['system'] ?? false), [true, 1, '1'], true) === false && ($column['colOptions']['type'] ?? '') !== 'hm';
	}//end isStoredLink()
}//end class
