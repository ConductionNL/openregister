<?php

/**
 * PdfReportHtml — the escaped HTML of one section of a PDF report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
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

namespace OCA\OpenRegister\Service\Export;

use DateTime;
use Closure;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Builds the heading, the summary block and the table of a PDF report section.
 *
 * The cell values come from a closure the exporter hands in, so this class
 * holds no export state and reads no mapper.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-export-in-csv-excel-pdf-and-ods-formats
 */
class PdfReportHtml {

	/**
	 * The properties a PDF report breaks the objects down by, in order of preference.
	 */
	private const BREAKDOWN_PROPERTIES = ['status', 'state', 'lifecycle', 'statusCode'];

	/**
	 * The longest cell value a PDF table shows, in characters.
	 */
	private const MAX_CELL_LENGTH = 200;

	/**
	 * The summary block of a PDF report: the applied filters, and the objects
	 * broken down by their status with counts and percentages.
	 *
	 * The breakdown uses the first breakdown property that is an exported
	 * column, so a property the caller may not read, or a masked one, is never
	 * summarised.
	 *
	 * @param ExportRequest         $request       What is exported.
	 * @param ExportTable           $table         The exported columns and objects.
	 * @param array<string, true>   $maskedColumns The explicit-reveal columns of the export.
	 *
	 * @return string The HTML fragment, empty when there is nothing to summarise.
	 */
	public function summary(ExportRequest $request, ExportTable $table, array $maskedColumns): string {
		$html = $this->filterLine(filters: $request->filters);

		$property = $this->breakdownProperty(headers: $table->headers, maskedColumns: $maskedColumns);
		if ($property === null || $table->objects === []) {
			return $html;
		}

		return $html.$this->breakdownTable(property: $property, objects: $table->objects);
	}//end summary()

	/**
	 * The escaped title and meta line (export time, object count) of a PDF section.
	 *
	 * @param ExportRequest $request The export; its register and schema title the section.
	 * @param int           $count   How many objects the section holds.
	 *
	 * @return string Escaped HTML for the heading and the meta line.
	 */
	public function sectionHead(ExportRequest $request, int $count): string {
		$timestamp = (new DateTime())->format('Y-m-d H:i:s');

		return '<h1>'.htmlspecialchars($this->sectionTitle(request: $request), ENT_QUOTES, 'UTF-8').'</h1>'
			.'<p class="meta">'
			.'Exported: '.htmlspecialchars($timestamp, ENT_QUOTES, 'UTF-8')
			.' &middot; Objects: '.$count
			.'</p>';
	}//end sectionHead()

	/**
	 * The escaped HTML table of a PDF section: one header cell per column, one row per object.
	 *
	 * @param ExportTable $table     The exported columns and objects.
	 * @param Closure     $rowValues Takes an ObjectEntity, returns its cell values (string|null each).
	 *
	 * @return string Escaped HTML for the table.
	 */
	public function table(ExportTable $table, Closure $rowValues): string {
		$html = '<table><thead><tr>';
		foreach ($table->headers as $header) {
			$html .= '<th>'.htmlspecialchars((string) $header, ENT_QUOTES, 'UTF-8').'</th>';
		}

		$html .= '</tr></thead><tbody>';
		foreach ($table->objects as $object) {
			$html .= $this->row(object: $object, rowValues: $rowValues);
		}

		return $html.'</tbody></table>';
	}//end table()

	/**
	 * The heading of a PDF section: the register and schema titles, or "Export".
	 *
	 * @param ExportRequest $request The export the section shows.
	 *
	 * @return string The unescaped title.
	 */
	public function sectionTitle(ExportRequest $request): string {
		$titleParts = [];
		if ($request->register !== null) {
			$titleParts[] = ($request->register->getTitle() ?? $request->register->getSlug() ?? 'Register');
		}

		if ($request->schema !== null) {
			$titleParts[] = ($request->schema->getTitle() ?? $request->schema->getSlug() ?? 'Schema');
		}

		$title = implode(' — ', $titleParts);
		if ($title === '') {
			return 'Export';
		}

		return $title;
	}//end sectionTitle()

	/**
	 * The "Filters:" line of a PDF report: its scalar, non-underscore filters, or nothing.
	 *
	 * @param array<array-key, mixed> $filters The export's filters.
	 *
	 * @return string
	 */
	private function filterLine(array $filters): string {
		$lines = [];
		foreach ($filters as $key => $value) {
			if (is_scalar($value) === true && str_starts_with((string) $key, '_') === false) {
				$lines[] = $key.' = '.(string) $value;
			}
		}

		if ($lines === []) {
			return '';
		}

		return '<p class="meta">Filters: '.htmlspecialchars(implode('; ', $lines), ENT_QUOTES, 'UTF-8').'</p>';
	}//end filterLine()

	/**
	 * The breakdown table of a PDF report: per value of `$property`, its count and share,
	 * most frequent first, and a total row.
	 *
	 * @param string         $property The property the objects are broken down by.
	 * @param ObjectEntity[] $objects  The exported objects, at least one.
	 *
	 * @return string
	 */
	private function breakdownTable(string $property, array $objects): string {
		$counts = $this->breakdownCounts(property: $property, objects: $objects);
		$total  = count($objects);
		$html   = '<table class="summary"><thead><tr><th>'.htmlspecialchars($property, ENT_QUOTES, 'UTF-8')
			.'</th><th>Count</th><th>%</th></tr></thead><tbody>';
		foreach ($counts as $label => $count) {
			$html .= '<tr><td>'.htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8').'</td><td>'.$count.'</td><td>'
				.number_format((($count * 100) / $total), 1, '.', '').'%</td></tr>';
		}

		return $html.'<tr><td>Total</td><td>'.$total.'</td><td>100.0%</td></tr></tbody></table>';
	}//end breakdownTable()

	/**
	 * How many objects carry each value of a property, most frequent first; blank and non-scalar values count as `(none)`.
	 *
	 * @param string              $property The property.
	 * @param array<ObjectEntity> $objects  The objects.
	 *
	 * @return array<string, int> The count per label.
	 */
	private function breakdownCounts(string $property, array $objects): array {
		$counts = [];
		foreach ($objects as $object) {
			$value = ($object->getObject()[$property] ?? null);
			$label = '(none)';
			if (is_scalar($value) === true && (string) $value !== '') {
				$label = (string) $value;
			}

			$counts[$label] = (($counts[$label] ?? 0) + 1);
		}

		arsort($counts);

		return $counts;
	}//end breakdownCounts()

	/**
	 * The property a PDF report breaks the objects down by: the first breakdown
	 * property that is an exported, unmasked column.
	 *
	 * @param array<int|string, int|string> $headers       The exported columns.
	 * @param array<string, true>           $maskedColumns The explicit-reveal columns.
	 *
	 * @return string|null The property, or null when none is exported.
	 */
	private function breakdownProperty(array $headers, array $maskedColumns): ?string {
		foreach (self::BREAKDOWN_PROPERTIES as $property) {
			if (in_array($property, $headers, true) === true && isset($maskedColumns[$property]) === false) {
				return $property;
			}
		}

		return null;
	}//end breakdownProperty()

	/**
	 * One escaped table row of a PDF section, its cell values truncated.
	 *
	 * @param ObjectEntity $object    The object the row shows.
	 * @param Closure      $rowValues Takes the object, returns its cell values.
	 *
	 * @return string Escaped HTML for the row.
	 */
	private function row(ObjectEntity $object, Closure $rowValues): string {
		$html = '<tr>';
		foreach ($rowValues($object) as $value) {
			$html .= '<td>'.htmlspecialchars($this->truncate(value: $value), ENT_QUOTES, 'UTF-8').'</td>';
		}

		return $html.'</tr>';
	}//end row()

	/**
	 * Truncate a cell value so a single long value cannot blow out the table layout or the render time.
	 *
	 * @param string|null $value The raw cell value.
	 *
	 * @return string The value, cut to 200 characters with an ellipsis if longer.
	 */
	private function truncate(?string $value): string {
		if ($value === null) {
			return '';
		}

		if (mb_strlen($value) > self::MAX_CELL_LENGTH) {
			return mb_substr($value, 0, self::MAX_CELL_LENGTH).'…';
		}

		return $value;
	}//end truncate()
}//end class
