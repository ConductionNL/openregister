<?php

/**
 * Lists the audit trail entries one report section shows, one row each.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectNamesByUuidInterface;
use Throwable;

/**
 * An `entries` section on the audit trail: every entry the walk hands over is
 * one row, newest first and then by id (the later id first), with the columns the section names.
 *
 * The walk is the caller's readable trail, so an entry about an object the user
 * may not read never reaches this class. The scoped list withholds the
 * address, session and request of an entry, so those columns are refused.
 *
 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
 */
final class ReportAuditTrailEntries {
	/**
	 * The columns an entry list may show.
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS = ['created', 'action', 'objectUuid', 'objectName', 'user', 'userName', 'changed'];

	/**
	 * Constructor.
	 *
	 * @param ObjectNamesByUuidInterface|null $names Names the listed objects in one read; without it `objectName` is empty.
	 *
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
	 */
	public function __construct(
		private readonly ?ObjectNamesByUuidInterface $names = null,
	) {
	}//end __construct()

	/**
	 * The columns a section asks for, refused before anything is read.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, string> The columns, in the section's order.
	 *
	 * @throws InvalidArgumentException When the section names no columns or one the trail does not carry.
	 *
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
	 */
	public function columns(array $section): array {
		$columns = ($section['columns'] ?? null);
		if (is_array($columns) === false || $columns === []) {
			throw new InvalidArgumentException(
				sprintf('An audit trail entry list MUST name its columns from: %s', implode(', ', self::COLUMNS))
			);
		}

		$columns = array_values(array_map(static fn (mixed $column): string => (string)$column, $columns));
		self::refuseUnknown(columns: $columns);

		return $columns;
	}//end columns()

	/**
	 * Refuse a column the readable trail does not carry.
	 *
	 * @param array<int, string> $columns The columns asked for.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a column is not one of COLUMNS.
	 */
	private static function refuseUnknown(array $columns): void {
		$unknown = array_diff($columns, self::COLUMNS);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('An audit trail entry list cannot show: %s (it can show %s)', implode(', ', $unknown), implode(', ', self::COLUMNS))
			);
		}
	}//end refuseUnknown()

	/**
	 * The entries as a table with named columns, the shape every report writer renders.
	 *
	 * @param array<int, string>              $columns The columns, from columns().
	 * @param iterable<array<string, mixed>> $entries The readable entries of the period.
	 *
	 * @return array{groups: array<int, mixed>, table: array{columns: array<int, string>, rows: array<int, array<int, string>>}}
	 *
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
	 */
	public function table(array $columns, iterable $entries): array {
		$listed = [];
		foreach ($entries as $entry) {
			$listed[] = $entry;
		}

		usort($listed, static fn (array $left, array $right): int => self::order(left: $left, right: $right));

		return ['groups' => [], 'table' => ['columns' => $columns, 'rows' => $this->rowsOf(columns: $columns, entries: $listed)]];
	}//end table()

	/**
	 * One row per entry, with the object's name filled in when the columns ask for it.
	 *
	 * @param array<int, string>               $columns The columns.
	 * @param array<int, array<string, mixed>> $entries The entries, in order.
	 *
	 * @return array<int, array<int, string>> The rows.
	 */
	private function rowsOf(array $columns, array $entries): array {
		$names = [];
		if (in_array(needle: 'objectName', haystack: $columns, strict: true) === true) {
			$names = $this->namesOf(entries: $entries);
		}

		$rows = [];
		foreach ($entries as $entry) {
			$entry['objectName'] = ($names[(string)($entry['objectUuid'] ?? '')] ?? '');
			$rows[] = array_map(static fn (string $column): string => self::cell(entry: $entry, column: $column), $columns);
		}

		return $rows;
	}//end rowsOf()

	/**
	 * Newest first, then the later id first, as the audit report has always ordered them.
	 *
	 * @param array<string, mixed> $left  One entry.
	 * @param array<string, mixed> $right The other.
	 *
	 * @return int The order.
	 */
	private static function order(array $left, array $right): int {
		return [self::moment(entry: $right), (int)($right['id'] ?? 0)] <=> [self::moment(entry: $left), (int)($left['id'] ?? 0)];
	}//end order()

	/**
	 * An entry's moment as a number, so two spellings of one time sort together.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return int Seconds since the epoch, 0 when there is none.
	 */
	private static function moment(array $entry): int {
		$time = strtotime((string)($entry['created'] ?? ''));
		if ($time === false) {
			return 0;
		}

		return $time;
	}//end moment()

	/**
	 * The names of the listed objects; a failed read names none.
	 *
	 * @param array<int, array<string, mixed>> $entries The entries.
	 *
	 * @return array<string, string> Name by uuid.
	 */
	private function namesOf(array $entries): array {
		$uuids = array_values(array_unique(array_filter(array_map(static fn (array $entry): string => (string)($entry['objectUuid'] ?? ''), $entries))));
		if ($this->names === null || $uuids === []) {
			return [];
		}

		try {
			return $this->names->namesByUuid(uuids: $uuids);
		} catch (Throwable) {
			return [];
		}
	}//end namesOf()

	/**
	 * One cell: the changed column names the changed fields, never their values.
	 *
	 * @param array<string, mixed> $entry  The entry, with its object's name.
	 * @param string               $column The column.
	 *
	 * @return string The cell.
	 */
	private static function cell(array $entry, string $column): string {
		$value = ($entry[$column] ?? null);
		if ($column === 'changed') {
			return implode(', ', array_filter(array_keys((array)$value), static fn (mixed $key): bool => is_string($key) === true));
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end cell()
}//end class
