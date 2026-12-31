<?php

/**
 * The rows a vocabulary gives a grouped report section.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\VocabularyLabelsInterface;

/**
 * Reads the values and labels of the vocabulary a grouped section names.
 *
 * A section's `vocabulary` is `true` for the vocabulary its `groupBy`
 * property is declared with, or the uri of a concept scheme. Every value the
 * vocabulary offers becomes a row, so a value no object carries still shows,
 * with 0.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportVocabularyRows {
	/**
	 * Constructor.
	 *
	 * @param VocabularyLabelsInterface $vocabularies Lists a vocabulary's values with their labels.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly VocabularyLabelsInterface $vocabularies,
	) {
	}//end __construct()

	/**
	 * A section's data with every vocabulary value as a labelled row, when the section names a vocabulary.
	 *
	 * @param ReportSectionSource  $source  The section's register and schema.
	 * @param array<string, mixed> $section The section definition.
	 * @param array<string, mixed> $data    The section's data as ReportSectionQuery gives it.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the section names a vocabulary that cannot be read.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function apply(ReportSectionSource $source, array $section, array $data): array {
		$labels = $this->labels(source: $source, section: $section);
		if ($labels === [] || is_array($data['groups'] ?? null) === false || isset($data['pivot']) === true) {
			return $data;
		}

		$data['groups'] = self::labelled(groups: $data['groups'], labels: $labels);
		return $data;
	}//end apply()

	/**
	 * Whether a section names a vocabulary: `true`, or a scheme uri that is not empty.
	 *
	 * @param array<string, mixed> $section The section definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function names(array $section): bool {
		$vocabulary = ($section['vocabulary'] ?? null);

		return $vocabulary === true || (is_string($vocabulary) === true && $vocabulary !== '');
	}//end names()

	/**
	 * The vocabulary's values and labels, in its own order; empty when the section names none.
	 *
	 * @param ReportSectionSource  $source  The section's register and schema.
	 * @param array<string, mixed> $section The section definition.
	 *
	 * @return array<string, string> Label by value.
	 *
	 * @throws InvalidArgumentException When the section names a vocabulary that cannot be read.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function labels(ReportSectionSource $source, array $section): array {
		if (self::names(section: $section) === false) {
			return [];
		}

		$vocabulary = $section['vocabulary'];

		$labels = $this->readLabels(source: $source, section: $section, vocabulary: $vocabulary);
		if ($labels === null) {
			$name = (string)($section['key'] ?? $section['title'] ?? '');
			throw new InvalidArgumentException(sprintf('Section "%s" names a vocabulary that cannot be read', $name));
		}

		return $labels;
	}//end labels()

	/**
	 * The groups with every vocabulary value present and each labelled.
	 *
	 * @param array<int, mixed>     $groups The runner's groups (`key`, `value`), listed rows already in.
	 * @param array<string, string> $labels Label by value, from labels().
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function labelled(array $groups, array $labels): array {
		$groups = (new ReportSectionRows())->withListedRows(groups: $groups, rows: array_map('strval', array_keys($labels)));
		return array_map(
			static fn (array $group): array => $group + ['label' => ($labels[(string)$group['key']] ?? (string)$group['key'])],
			$groups
		);
	}//end labelled()

	/**
	 * The labels of the vocabulary the section names: its `groupBy` property's own (true), or a scheme uri.
	 *
	 * @param ReportSectionSource  $source     The section's register and schema.
	 * @param array<string, mixed> $section    The section definition.
	 * @param string|true          $vocabulary The section's `vocabulary`.
	 *
	 * @return array<string, string>|null
	 */
	private function readLabels(ReportSectionSource $source, array $section, string|bool $vocabulary): ?array {
		if ($vocabulary === true) {
			return $this->vocabularies->labels(schemaRef: $source->schema, property: (string)($section['groupBy'] ?? ''), schemeUri: '');
		}

		return $this->vocabularies->labels(schemaRef: '', property: '', schemeUri: (string)$vocabulary);
	}//end readLabels()
}//end class
