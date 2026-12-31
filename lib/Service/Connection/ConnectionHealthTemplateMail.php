<?php

/**
 * OpenRegister ConnectionHealthTemplateMail
 *
 * What the connection report's mail says, read from the engine's json render of
 * the `connection-health-report` template.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/connection-health-report-engine-template/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

use DateTimeImmutable;
use InvalidArgumentException;
use OCP\IL10N;

/**
 * Turns the json render of the connection health template into the mail's
 * attention count, subject and lines.
 *
 * The attention count is the number of rows in the four attention sections:
 * connections that need attention, synchronizations with a failed run,
 * synchronizations that stopped running and runs still running after 6 hours.
 * A row list that hit its limit ends in a one-cell note row; that row is stated
 * in the mail but not counted.
 *
 * @spec openspec/changes/connection-health-report-engine-template/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
class ConnectionHealthTemplateMail {

	/**
	 * The attention sections of the template, by key.
	 *
	 * @var array<int, string>
	 */
	public const ATTENTION_SECTIONS = ['attention-connections', 'attention-failed', 'attention-stopped', 'attention-stuck'];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translates the mail's fixed text.
	 *
	 * @spec openspec/changes/connection-health-report-engine-template/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The mail of one render.
	 *
	 * @param string            $json The engine's json render of the template.
	 * @param DateTimeImmutable $now  The run's moment, for the subject's date.
	 *
	 * @return array{attention: int, subject: string, lines: array<int, string>} The mail.
	 *
	 * @throws InvalidArgumentException When the render is not a json report document.
	 *
	 * @spec openspec/changes/connection-health-report-engine-template/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function mail(string $json, DateTimeImmutable $now): array {
		$sections = self::sectionsOf(json: $json);
		$attention = self::attention(sections: $sections);
		$count = count($attention['lines']);

		return [
			'attention' => $count,
			'subject'   => $this->subject(attention: $count, now: $now),
			'lines'     => array_merge(
				$this->attentionLines(lines: $attention['lines']),
				$this->sourceLines(sections: $sections),
				$this->connectionLines(section: ($sections['connections'] ?? []), notes: $attention['notes'])
			),
		];
	}//end mail()

	/**
	 * The attention part: its heading, then its lines or that nothing needs attention.
	 *
	 * @param array<int, string> $lines One line per attention row.
	 *
	 * @return array<int, string> The part.
	 */
	private function attentionLines(array $lines): array {
		if ($lines === []) {
			return [$this->l10n->t('Needs attention'), $this->l10n->t('Nothing needs attention.')];
		}

		return array_merge([$this->l10n->t('Needs attention')], $lines);
	}//end attentionLines()

	/**
	 * The rows of the attention sections as mail lines, and the limit notes they end in.
	 *
	 * @param array<string, array<string, mixed>> $sections The render's sections by key.
	 *
	 * @return array{lines: array<int, string>, notes: array<int, string>} One line per attention row, and the notes.
	 */
	private static function attention(array $sections): array {
		$lines = [];
		$notes = [];
		foreach (self::ATTENTION_SECTIONS as $key) {
			$section = ($sections[$key] ?? []);
			foreach (self::items(section: $section) as $item) {
				if ($item['note'] === true) {
					$notes[] = $item['text'];
					continue;
				}

				$lines[] = sprintf('%s: %s', (string)($section['title'] ?? $key), $item['text']);
			}
		}

		return ['lines' => $lines, 'notes' => $notes];
	}//end attention()

	/**
	 * The subject: the date and how many need attention, or all clear.
	 *
	 * @param int               $attention The attention count.
	 * @param DateTimeImmutable $now       The run's moment.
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
	 * The runs per synchronization, with its succeeded and failed counts from their own sections.
	 *
	 * @param array<string, array<string, mixed>> $sections The render's sections by key.
	 *
	 * @return array<int, string> The lines.
	 */
	private function sourceLines(array $sections): array {
		$counts = [
			'succeeded' => self::groupValues(section: ($sections['runs-succeeded'] ?? [])),
			'failed'    => self::groupValues(section: ($sections['attention-failed'] ?? [])),
		];
		$rows = (array)($sections['runs-per-source']['table']['rows'] ?? []);
		$lines = [$this->l10n->t('Runs per source system')];
		if ($rows === []) {
			$lines[] = $this->l10n->t('No scheduled pulls ran in this period.');
		}

		foreach ($rows as $row) {
			$lines[] = $this->sourceLine(row: array_values((array)$row), counts: $counts);
		}

		return $lines;
	}//end sourceLines()

	/**
	 * One synchronization's runs line: its row of `runs-per-source`, with its succeeded and failed counts.
	 *
	 * @param array<int, mixed>                                            $row    The row: key, runs, found, created, updated, invalid.
	 * @param array{succeeded: array<string, int>, failed: array<string, int>} $counts The succeeded and failed counts by key.
	 *
	 * @return string The line.
	 */
	private function sourceLine(array $row, array $counts): string {
		$key = (string)($row[0] ?? '');
		return $this->l10n->t(
			'%1$s: %2$d runs, %3$d succeeded, %4$d failed, %5$d found, %6$d created, %7$d updated, %8$d invalid.',
			[
				$key, (int)($row[1] ?? 0), ($counts['succeeded'][$key] ?? 0), ($counts['failed'][$key] ?? 0),
				(int)($row[2] ?? 0), (int)($row[3] ?? 0), (int)($row[4] ?? 0), (int)($row[5] ?? 0),
			]
		);
	}//end sourceLine()

	/**
	 * Every connection with its status, then the notes of row lists that hit their limit.
	 *
	 * @param array<string, mixed> $section The `connections` section.
	 * @param array<int, string>   $notes   The limit notes of the attention sections.
	 *
	 * @return array<int, string> The lines.
	 */
	private function connectionLines(array $section, array $notes): array {
		$lines = [$this->l10n->t('All connections')];
		foreach (self::items(section: $section) as $item) {
			if ($item['note'] === true) {
				$notes[] = $item['text'];
				continue;
			}

			$lines[] = $item['text'];
		}

		return array_merge($lines, $notes);
	}//end connectionLines()

	/**
	 * The items of a section as text: a row list's rows, or a grouped section's group keys.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array{text: string, note: bool}> The items.
	 */
	private static function items(array $section): array {
		if (($section['type'] ?? '') !== 'rows') {
			return self::groupItems(section: $section);
		}

		$columns = array_values((array)($section['table']['columns'] ?? []));
		$items = [];
		foreach ((array)($section['table']['rows'] ?? []) as $row) {
			$items[] = self::rowItem(columns: $columns, row: array_values((array)$row));
		}

		return $items;
	}//end items()

	/**
	 * A grouped section's group keys as items.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, array{text: string, note: bool}> The items.
	 */
	private static function groupItems(array $section): array {
		$items = [];
		foreach ((array)($section['groups'] ?? []) as $group) {
			$items[] = ['text' => (string)($group['key'] ?? ''), 'note' => false];
		}

		return $items;
	}//end groupItems()

	/**
	 * One row of a row list as an item; a one-cell row under several columns is the limit note.
	 *
	 * @param array<int, mixed> $columns The column titles.
	 * @param array<int, mixed> $row     The cells.
	 *
	 * @return array{text: string, note: bool} The item.
	 */
	private static function rowItem(array $columns, array $row): array {
		if (count($row) === 1 && count($columns) > 1) {
			return ['text' => (string)$row[0], 'note' => true];
		}

		return ['text' => self::rowText(columns: $columns, row: $row), 'note' => false];
	}//end rowItem()

	/**
	 * One row as `app: name (status)` when it has those columns, else its non-empty cells.
	 *
	 * @param array<int, mixed> $columns The column titles.
	 * @param array<int, mixed> $row     The cells.
	 *
	 * @return string The text.
	 */
	private static function rowText(array $columns, array $row): string {
		$cells = [];
		foreach ($columns as $index => $column) {
			$cells[(string)$column] = self::cell(value: ($row[$index] ?? ''));
		}

		if (isset($cells['app'], $cells['name'], $cells['status']) === true) {
			$rest = array_filter(
				array_diff_key($cells, ['app' => true, 'name' => true, 'status' => true]),
				static fn (string $value): bool => $value !== ''
			);
			return trim(sprintf('%s: %s (%s) %s', $cells['app'], $cells['name'], $cells['status'], implode(' ', $rest)));
		}

		return implode(' ', array_filter($cells, static fn (string $value): bool => $value !== ''));
	}//end rowText()

	/**
	 * A cell as text; a list or map is written as json.
	 *
	 * @param mixed $value The cell.
	 *
	 * @return string The text.
	 */
	private static function cell(mixed $value): string {
		if (is_array($value) === true) {
			return (string)json_encode($value, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		}

		if ($value === null) {
			return '';
		}

		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		return trim((string)$value);
	}//end cell()

	/**
	 * A grouped section's value per group key.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, int> The values.
	 */
	private static function groupValues(array $section): array {
		$values = [];
		foreach ((array)($section['groups'] ?? []) as $group) {
			$values[(string)($group['key'] ?? '')] = (int)($group['value'] ?? 0);
		}

		return $values;
	}//end groupValues()

	/**
	 * The render's sections by key.
	 *
	 * @param string $json The render.
	 *
	 * @return array<string, array<string, mixed>> The sections.
	 *
	 * @throws InvalidArgumentException When it is not a json report document.
	 */
	private static function sectionsOf(string $json): array {
		$document = json_decode($json, true);
		if (is_array($document) === false || is_array($document['sections'] ?? null) === false) {
			throw new InvalidArgumentException('The connection health render is not a json report document.');
		}

		$sections = [];
		foreach ($document['sections'] as $section) {
			if (is_array($section) === true) {
				$sections[(string)($section['key'] ?? '')] = $section;
			}
		}

		return $sections;
	}//end sectionsOf()
}//end class
