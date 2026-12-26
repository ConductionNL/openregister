<?php

/**
 * The optional services a report template's render uses beside its sections:
 * the audience check and the export package renderer.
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
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Bundles the template render's optional services.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */
final class ReportTemplateServices {
	/**
	 * Constructor.
	 *
	 * @param ReportTemplateAudience|null    $audience Decides who may render a template that names an audience; without it such a template is refused.
	 * @param ReportExportPackageRender|null $package    Renders the template as its export package; without it `package-json` is refused.
	 * @param ReportVocabularyRows|null      $vocabulary Lists every value of a grouped section's vocabulary, labelled; else `vocabulary` is not read.
	 * @param ReportMultiValueGroups|null    $multiValue Says when a grouped section counts an object under several values; without it no note is added.
	 */
	public function __construct(
		public readonly ?ReportTemplateAudience $audience = null,
		public readonly ?ReportExportPackageRender $package = null,
		public readonly ?ReportVocabularyRows $vocabulary = null,
		public readonly ?ReportMultiValueGroups $multiValue = null,
	) {
	}//end __construct()
}//end class
