<?php

/**
 * Writes the connection health report's subject, mail lines and CSV.
 *
 * The mail says what needs attention, what each source system's scheduled
 * pulls did and every connection by app; the CSV carries the same rows with
 * every text cell formula-safe.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

use DateTimeImmutable;
use OCP\IL10N;

/**
 * The subject, lines and CSV of a connection health report.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
class ConnectionHealthReportWriter {

	/**
	 * The CSV columns.
	 *
	 * @var array<int, string>
	 */
	private const CSV_COLUMNS = [
		'section',
		'app',
		'source',
		'name',
		'status',
		'runs',
		'succeeded',
		'failed',
		'found',
		'created',
		'updated',
		'invalid',
		'last',
		'message',
	];

	/**
	 * The source row fields a "runs per source system" line names, in sentence order.
	 *
	 * @var array<int, string>
	 */
	private const SOURCE_LINE_FIELDS = ['source', 'name', 'runs', 'succeeded', 'failed', 'found', 'created', 'updated', 'invalid', 'last'];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The fixed sentences.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The report of the three parts: its subject, mail lines and CSV.
	 *
	 * @param ConnectionHealthParts $parts The attention, source and connection rows, and the cap notes.
	 * @param DateTimeImmutable     $now   The report time.
	 *
	 * @return ConnectionHealthReport The report.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function report(ConnectionHealthParts $parts, DateTimeImmutable $now): ConnectionHealthReport {
		return new ConnectionHealthReport(
			attention: count($parts->attention),
			subject: $this->subject(attention: count($parts->attention), now: $now),
			lines: $this->lines(parts: $parts),
			csv: $this->csv(parts: $parts),
			rowCount: $parts->rowCount()
		);
	}//end report()

	/**
	 * The mail subject.
	 *
	 * @param int               $attention How many rows need attention.
	 * @param DateTimeImmutable $now       The report time.
	 *
	 * @return string The subject.
	 */
	private function subject(int $attention, DateTimeImmutable $now): string {
		$date = $now->format('Y-m-d');
		if ($attention === 0) {
			return $this->l10n->t('Connection report %s: all clear', [$date]);
		}

		return $this->l10n->t('Connection report %1$s: %2$d need attention', [$date, $attention]);
	}//end subject()

	/**
	 * The mail body lines: what needs attention, runs per source system, all connections.
	 *
	 * @param ConnectionHealthParts $parts The attention, source and connection rows, and the cap notes.
	 *
	 * @return array<int, string> The lines.
	 */
	private function lines(ConnectionHealthParts $parts): array {
		$lines = array_merge(
			$this->attentionLines(attention: $parts->attention),
			$this->sourceLines(sources: $parts->sources),
			[$this->l10n->t('All connections')]
		);
		foreach ($parts->all as $row) {
			$lines[] = sprintf('%s: %s (%s)', $row['app'], $row['name'], $row['status']);
		}

		return array_merge($lines, $parts->notes);
	}//end lines()

	/**
	 * The "needs attention" heading and one line per attention row.
	 *
	 * @param array<int, array<string, string>> $attention The attention rows.
	 *
	 * @return array<int, string> The lines.
	 */
	private function attentionLines(array $attention): array {
		$lines = [$this->l10n->t('Needs attention')];
		if ($attention === []) {
			$lines[] = $this->l10n->t('Nothing needs attention.');
		}

		foreach ($attention as $row) {
			$lines[] = trim(
				sprintf('%s: %s. %s %s %s', $this->label(app: $row['app'], name: $row['name']), $row['status'], $row['message'], $row['since'], $row['link'])
			);
		}

		return $lines;
	}//end attentionLines()

	/**
	 * The "runs per source system" heading and one line per synchronization.
	 *
	 * @param array<string, array<string, mixed>> $sources The per-synchronization rows.
	 *
	 * @return array<int, string> The lines.
	 */
	private function sourceLines(array $sources): array {
		$lines = [$this->l10n->t('Runs per source system')];
		if ($sources === []) {
			$lines[] = $this->l10n->t('No scheduled pulls ran in this period.');
		}

		foreach ($sources as $row) {
			$lines[] = $this->sourceLine(row: $row);
		}

		return $lines;
	}//end sourceLines()

	/**
	 * One "runs per source system" line.
	 *
	 * @param array<string, mixed> $row The per-synchronization row.
	 *
	 * @return string The line.
	 */
	private function sourceLine(array $row): string {
		return $this->l10n->t(
			'%1$s / %2$s: %3$d runs, %4$d succeeded, %5$d failed, %6$d found, %7$d created, %8$d updated, %9$d invalid, '
			. 'last finished %10$s.',
			array_map(static fn (string $field): mixed => $row[$field], self::SOURCE_LINE_FIELDS)
		);
	}//end sourceLine()

	/**
	 * The CSV attachment: a byte order mark, a header and the rows of the three parts.
	 *
	 * @param ConnectionHealthParts $parts The attention, source and connection rows.
	 *
	 * @return string The CSV.
	 */
	private function csv(ConnectionHealthParts $parts): string {
		$rows = array_merge([self::CSV_COLUMNS], array_map(fn (array $row): array => $this->attentionCsvRow(row: $row), $parts->attention));
		foreach ($parts->sources as $row) {
			$rows[] = $this->csvRow(cells: array_merge($row, ['section' => 'runs']));
		}

		foreach ($parts->all as $row) {
			$rows[] = $this->csvRow(cells: array_merge($row, ['section' => 'connections']));
		}

		return $this->encodeCsv(rows: $rows);
	}//end csv()

	/**
	 * The CSV row of one attention row.
	 *
	 * @param array<string, string> $row The attention row.
	 *
	 * @return array<int, string> The CSV row.
	 */
	private function attentionCsvRow(array $row): array {
		return $this->csvRow(
			cells: [
				'section' => 'attention',
				'app' => $row['app'],
				'name' => $row['name'],
				'status' => $row['status'],
				'last' => $row['since'],
				'message' => $row['message'],
			]
		);
	}//end attentionCsvRow()

	/**
	 * Encode rows as CSV text behind a UTF-8 byte order mark, so spreadsheets read the accents.
	 *
	 * @param array<int, array<int, string>> $rows The header and data rows.
	 *
	 * @return string The CSV.
	 */
	private function encodeCsv(array $rows): string {
		$handle = fopen('php://temp', 'r+');
		foreach ($rows as $row) {
			fputcsv($handle, $row, ',', '"', '');
		}

		rewind($handle);
		$csv = (string)stream_get_contents($handle);
		fclose($handle);

		return "\xEF\xBB\xBF" . $csv;
	}//end encodeCsv()

	/**
	 * One CSV row in column order, every text cell formula-safe.
	 *
	 * @param array<string, mixed> $cells The cells by column.
	 *
	 * @return array<int, string> The row.
	 */
	private function csvRow(array $cells): array {
		$row = [];
		foreach (self::CSV_COLUMNS as $column) {
			$row[] = $this->formulaSafe(value: (string)($cells[$column] ?? ''));
		}

		return $row;
	}//end csvRow()

	/**
	 * Prefix a cell a spreadsheet would read as a formula.
	 *
	 * @param string $value The cell.
	 *
	 * @return string The safe cell.
	 */
	private function formulaSafe(string $value): string {
		if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) === true) {
			return "'" . $value;
		}

		return $value;
	}//end formulaSafe()

	/**
	 * `app / name`, or the name alone when there is no app or source.
	 *
	 * @param string $app  The app or source system.
	 * @param string $name The connection or synchronization.
	 *
	 * @return string The label.
	 */
	private function label(string $app, string $name): string {
		if ($app === '') {
			return $name;
		}

		return $app . ' / ' . $name;
	}//end label()
}//end class
