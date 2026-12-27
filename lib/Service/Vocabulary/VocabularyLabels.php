<?php

/**
 * VocabularyLabels: the values and labels of a coded property's vocabulary.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vocabulary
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

namespace OCA\OpenRegister\Service\Vocabulary;

use OCA\OpenRegister\Kernel\Contracts\Core\VocabularyLabelsInterface;

/**
 * Reads a vocabulary's values and labels from the declaration and option list the object editor uses.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class VocabularyLabels implements VocabularyLabelsInterface {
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
	 * Label by stored value, or null when no vocabulary can be read.
	 *
	 * @param string $schemaRef The schema of a coded property, or '' when a scheme uri is given.
	 * @param string $property  The coded property, or '' when a scheme uri is given.
	 * @param string $schemeUri The uri of a concept scheme, or '' for the property's own vocabulary.
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	#[\Override]
	public function labels(string $schemaRef, string $property, string $schemeUri): ?array {
		$declaration = $this->declarations->resolveDeclaration(
			lookup: new DeclarationLookup(schemaRef: $schemaRef, property: $property, schemeUri: $schemeUri)
		);
		if ($declaration === null) {
			return null;
		}

		$labels = [];
		foreach ($this->options->options(declaration: $declaration) as $option) {
			$value          = (string)($option['value'] ?? '');
			$labels[$value] = (string)($option['label'] ?? $value);
		}

		return $labels;
	}//end labels()
}//end class
