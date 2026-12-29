<?php

/**
 * HTML report writer.
 *
 * Produces a self-contained HTML document showing each widget as a
 * styled card. Operators can browser-print to PDF directly. Phase 2b
 * reads this same output in `PdfReportWriter`, which writes it as an ODT
 * for the office server to convert to PDF.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTime;

/**
 * Render a resolved dashboard as a single HTML document.
 */
class HtmlReportWriter {
	/**
	 * The report page, filled with sprintf: title, stylesheet, description, generation time, widget cards.
	 */
	private const PAGE = <<<'HTML'
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<title>%1$s</title>
<style>%2$s</style>
</head>
<body>
<header class="report-header">
<h1>%1$s</h1>
<p class="report-description">%3$s</p>
<p class="report-meta">Generated: %4$s</p>
</header>
<main class="report-grid">
%5$s
</main>
</body>
</html>
HTML;

	/**
	 * One widget card, filled with sprintf: type, title, subtitle block, body.
	 */
	private const WIDGET = <<<'HTML'
<section class="widget widget-%1$s">
<header class="widget-header">
<h2>%2$s</h2>
%3$s
</header>
<div class="widget-body">%4$s</div>
</section>
HTML;

	/**
	 * The report's inline stylesheet — print-friendly + WCAG-AA contrast.
	 *
	 * @var string
	 */
	private const STYLESHEET = <<<CSS
* { box-sizing: border-box; }
body {
    font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    margin: 24px;
    color: #1f1f1f;
    background: #fff;
}
.report-header h1 { margin: 0 0 8px; font-size: 24px; }
.report-description { color: #555; margin: 0 0 4px; }
.report-meta { color: #888; font-size: 12px; margin: 0 0 24px; }
.report-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 16px;
}
.widget {
    background: #fff;
    border: 1px solid #d0d0d0;
    border-radius: 8px;
    padding: 16px;
    page-break-inside: avoid;
}
.widget-header h2 {
    margin: 0 0 4px;
    font-size: 13px;
    color: #555;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.widget-subtitle { margin: 0 0 12px; font-size: 12px; color: #888; }
.widget-headline { font-size: 32px; font-weight: 700; line-height: 1; }
.widget-error { color: #b30000; font-size: 13px; }
.widget-empty { color: #888; font-size: 13px; }
.widget-table { width: 100%; border-collapse: collapse; }
.widget-table th, .widget-table td { padding: 6px 8px; border-bottom: 1px solid #eee; text-align: left; }
.widget-table th { color: #555; font-size: 12px; }
.widget-table td.num, .widget-table th.num { text-align: right; font-variant-numeric: tabular-nums; }
.widget-stats { display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; margin: 0; }
.widget-stats dt { color: #555; font-size: 12px; text-transform: capitalize; }
.widget-stats dd { margin: 0; font-weight: 600; font-family: monospace; text-align: right; }
@media print {
    body { margin: 12px; }
    .widget { break-inside: avoid; }
}
CSS;

	/**
	 * Render the HTML.
	 *
	 * @param array<string, mixed> $dashboard Dashboard payload.
	 * @param array<int, array{widget: array, data: array|null}> $resolvedWidgets Widget+data tuples.
	 *
	 * @return string Rendered HTML bytes.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-3
	 */
	public function write(array $dashboard, array $resolvedWidgets): string {
		$title = $this->escape(value: (string)($dashboard['titel'] ?? 'Dashboard'));
		$description = $this->escape(value: (string)($dashboard['beschrijving'] ?? ''));
		$generated = (new DateTime())->format(DateTime::ATOM);

		$widgetsHtml = $this->renderWidgets(resolvedWidgets: $resolvedWidgets);

		return sprintf(self::PAGE, $title, $this->css(), $description, $generated, $widgetsHtml);
	}//end write()

	/**
	 * Render every widget card, in order.
	 *
	 * @param array<int, array{widget: array, data: array|null}> $resolvedWidgets Widget+data tuples.
	 *
	 * @return string The cards' HTML, concatenated.
	 */
	private function renderWidgets(array $resolvedWidgets): string {
		$widgetsHtml = '';
		foreach ($resolvedWidgets as $entry) {
			$widgetsHtml .= $this->renderWidget(widget: $entry['widget'], data: $entry['data']);
		}

		return $widgetsHtml;
	}//end renderWidgets()

	/**
	 * Render a single widget card.
	 *
	 * @param array<string, mixed> $widget Widget descriptor.
	 * @param array<string, mixed>|null $data Resolved widget data.
	 *
	 * @return string
	 */
	private function renderWidget(array $widget, ?array $data): string {
		$title = $this->escape(value: (string)($widget['title'] ?? ''));
		$subtitle = $this->escape(value: (string)($widget['subtitle'] ?? ''));
		$type = (string)($widget['type'] ?? 'kpi');

		$subtitleBlock = '';
		if ($subtitle !== '') {
			$subtitleBlock = "<p class=\"widget-subtitle\">{$subtitle}</p>";
		}

		return sprintf(self::WIDGET, $this->escape(value: $type), $title, $subtitleBlock, $this->renderBodyOrError(widget: $widget, data: $data));
	}//end renderWidget()

	/**
	 * The widget body, or the notice that its data source did not resolve.
	 *
	 * @param array<string, mixed>      $widget Widget descriptor.
	 * @param array<string, mixed>|null $data   Resolved widget data.
	 *
	 * @return string HTML.
	 */
	private function renderBodyOrError(array $widget, ?array $data): string {
		if ($data === null) {
			return '<p class="widget-error">No data available — the data source did not resolve.</p>';
		}

		return $this->renderBody(widget: $widget, data: $data);
	}//end renderBodyOrError()

	/**
	 * Render the widget body based on type + data shape.
	 *
	 * @param array<string, mixed> $widget Widget descriptor.
	 * @param array<string, mixed> $data Resolved data.
	 *
	 * @return string HTML.
	 */
	private function renderBody(array $widget, array $data): string {
		$valueField = (string)($widget['options']['valueField'] ?? 'value');

		// A table with named columns (the Woo annual report).
		if (is_array(($data['table']['columns'] ?? null)) === true) {
			return $this->renderColumnTable(table: $data['table']);
		}

		// Group-based widgets.
		$groups = ($data['groups'] ?? null);
		if (is_array($groups) === true && $groups !== []) {
			return $this->renderGroupTable(groups: $groups, valueField: $valueField) . $this->renderForecastNote(data: $data);
		}

		// Scalar value — render headline.
		$headline = $this->extractHeadline(data: $data, valueField: $valueField);
		if ((string)($widget['type'] ?? 'kpi') === 'stats') {
			return $this->renderStatsBlock(data: $data);
		}

		return '<div class="widget-headline">' . $this->escape(value: $headline) . '</div>';
	}//end renderBody()

	/**
	 * Render an HTML table of group key/value rows.
	 *
	 * @param array<int, array<string, mixed>> $groups Rows.
	 * @param string $valueField Which value field to read.
	 *
	 * @return string
	 */
	private function renderGroupTable(array $groups, string $valueField): string {
		$rows = '';
		foreach ($groups as $group) {
			$value = $group[$valueField] ?? $group['value'] ?? $group['count'] ?? '';
			$rows .= $this->groupCells(group: $group) . '<td class="num">' . $this->escape(value: (string)$value) . '</td></tr>';
		}

		return <<<HTML
<table class="widget-table">
<thead><tr><th>Key</th><th class="num">Value</th></tr></thead>
<tbody>{$rows}</tbody>
</table>
HTML;

	}//end renderGroupTable()

	/**
	 * A group row's opening and its key cell: a roll-up row indented by its level, its total in bold.
	 *
	 * @param array<string, mixed> $group One group row.
	 *
	 * @return string The `<tr>` and the first `<td>`.
	 *
	 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
	 */
	private function groupCells(array $group): string {
		$level = ($group['level'] ?? null);
		if (is_int($level) === false) {
			return '<tr><td>' . $this->escape(value: (new ReportGroupLabel())->of(group: $group)) . '</td>';
		}

		$label = $this->escape(value: (string)($group['label'] ?? $group['key'] ?? ''));
		if ($level === 0) {
			return '<tr class="total"><td><strong>' . $label . '</strong></td>';
		}

		return '<tr><td style="padding-left: ' . number_format(num: (float)(($level - 1) * 3) / 2.0, decimals: 1) . 'em">' . $label . '</td>';
	}//end groupCells()

	/**
	 * The note a series section's forecast carries, when it could not project.
	 *
	 * @param array<string, mixed> $data Resolved data.
	 *
	 * @return string HTML, empty without a note.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function renderForecastNote(array $data): string {
		$note = (string)($data['forecast']['note'] ?? '');
		if ($note === '') {
			return '';
		}

		return '<p class="widget-note">' . $this->escape(value: $note) . '</p>';
	}//end renderForecastNote()

	/**
	 * A table with named columns: `{columns: [...], rows: [[...], ...]}`.
	 *
	 * @param array<string, mixed> $table The table.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	private function renderColumnTable(array $table): string {
		$head = '';
		foreach ($table['columns'] as $column) {
			$head .= '<th>'.$this->escape(value: (string)$column).'</th>';
		}

		$rows = '';
		foreach (($table['rows'] ?? []) as $row) {
			$rows .= '<tr>'.$this->renderCells(row: (array)$row).'</tr>';
		}

		if ($rows === '') {
			return '<p class="widget-empty">No rows</p>';
		}

		return '<table class="widget-table"><thead><tr>'.$head.'</tr></thead><tbody>'.$rows.'</tbody></table>';
	}//end renderColumnTable()

	/**
	 * The cells of one column-table row; a number is right-aligned.
	 *
	 * @param array<int, mixed> $row The row's values.
	 *
	 * @return string The `<td>` cells.
	 */
	private function renderCells(array $row): string {
		$cells = '';
		foreach ($row as $cell) {
			$class = '';
			if (is_int($cell) === true || is_float($cell) === true) {
				$class = ' class="num"';
			}

			$cells .= '<td'.$class.'>'.$this->escape(value: (string)($cell ?? '')).'</td>';
		}

		return $cells;
	}//end renderCells()

	/**
	 * Render a stats block — definition list of metric/value rows.
	 *
	 * @param array<string, mixed> $data Resolved data.
	 *
	 * @return string
	 */
	private function renderStatsBlock(array $data): string {
		$rows = '';
		foreach (['name', 'metric', 'value', 'count', 'sum', 'avg', 'min', 'max', 'count_distinct'] as $key) {
			if (array_key_exists($key, $data) === true && $data[$key] !== null) {
				$rows .= '<dt>' . $this->escape(value: $key) . '</dt><dd>' . $this->escape(value: (string)$data[$key]) . '</dd>';
			}
		}

		if ($rows === '') {
			return '<p class="widget-empty">No metric values</p>';
		}

		return '<dl class="widget-stats">' . $rows . '</dl>';
	}//end renderStatsBlock()

	/**
	 * Pull the headline value out of an aggregation result.
	 *
	 * @param array<string, mixed> $data Resolved data.
	 * @param string $valueField Preferred field.
	 *
	 * @return string Stringified headline.
	 */
	private function extractHeadline(array $data, string $valueField): string {
		foreach ([$valueField, 'value', 'count', 'sum', 'avg', 'min', 'max'] as $key) {
			if (array_key_exists($key, $data) === true && $data[$key] !== null) {
				return (string)$data[$key];
			}
		}

		return '—';
	}//end extractHeadline()

	/**
	 * Inline stylesheet — print-friendly + WCAG-AA contrast.
	 *
	 * @return string CSS source.
	 */
	private function css(): string {
		return self::STYLESHEET;
	}//end css()

	/**
	 * HTML-escape helper.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string Escaped.
	 */
	private function escape(string $value): string {
		return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}//end escape()
}//end class
