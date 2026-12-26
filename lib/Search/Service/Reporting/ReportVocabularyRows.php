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
use OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilderInterface;
use OCA\OpenRegister\Service\Vocabulary\DeclarationLookup;
use OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolverInterface;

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
	 * @param VocabularyDeclarationResolverInterface $declarations Resolves the coded declaration of a property or a scheme.
	 * @param CodedOptionsBuilderInterface           $options      Lists a declaration's values with their labels.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly VocabularyDeclarationResolverInterface $declarations,
		private readonly CodedOptionsBuilderInterface $options,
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
		$lookup = self::lookup(source: $source, section: $section);
		if ($lookup === null) {
			return [];
		}

		$declaration = $this->declarations->resolveDeclaration(lookup: $lookup);
		if ($declaration === null) {
			$name = (string)($section['key'] ?? $section['title'] ?? '');
			throw new InvalidArgumentException(sprintf('Section "%s" names a vocabulary that cannot be read', $name));
		}

		$labels = [];
		foreach ($this->options->options(declaration: $declaration) as $option) {
			$value          = (string)($option['value'] ?? '');
			$labels[$value] = (string)($option['label'] ?? $value);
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
	 * Which declaration the section's `vocabulary` names, or null for none.
	 *
	 * @param ReportSectionSource  $source  The section's register and schema.
	 * @param array<string, mixed> $section The section definition.
	 *
	 * @return DeclarationLookup|null
	 */
	private static function lookup(ReportSectionSource $source, array $section): ?DeclarationLookup {
		$vocabulary = ($section['vocabulary'] ?? null);
		if (is_string($vocabulary) === true && $vocabulary !== '') {
			return new DeclarationLookup(schemaRef: '', property: '', schemeUri: $vocabulary);
		}

		if ($vocabulary === true) {
			return new DeclarationLookup(schemaRef: $source->schema, property: (string)($section['groupBy'] ?? ''), schemeUri: '');
		}

		return null;
	}//end lookup()
}//end class
