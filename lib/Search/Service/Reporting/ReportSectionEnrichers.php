<?php

/**
 * The optional services that add to a grouped section's data after it is
 * counted: the vocabulary rows and the multi-value note.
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

/**
 * Bundles the section enrichers, each optional.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSectionEnrichers {
	/**
	 * Constructor.
	 *
	 * @param ReportVocabularyRows|null   $vocabulary Lists every value of a grouped section's vocabulary, labelled; without it `vocabulary` is not read.
	 * @param ReportMultiValueGroups|null $multiValue Says when a grouped section counts an object under several values; without it no note is added.
	 */
	public function __construct(
		public readonly ?ReportVocabularyRows $vocabulary = null,
		public readonly ?ReportMultiValueGroups $multiValue = null,
	) {
	}//end __construct()
}//end class
