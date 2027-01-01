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

use Closure;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;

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
	 * @param ReportResultStore|null         $results    Keeps a run's figures when the template has a `result` block; without it the block is ignored.
	 */
	public function __construct(
		public readonly ?ReportTemplateAudience $audience = null,
		public readonly ?ReportExportPackageRender $package = null,
		public readonly ?ReportResultStore $results = null,
	) {
	}//end __construct()

	/**
	 * Refuse a template whose audience the signed-in user is outside of; one that names an audience is refused when nobody can decide.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the user may not render the template.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertAudience(array $template): void {
		// The same absent values ReportTemplateAudience::allows() treats as no audience; a false, 0 or "0" is malformed and refused.
		if (in_array(needle: ($template['audience'] ?? null), haystack: [null, [], ''], strict: true) === true) {
			return;
		}

		if ($this->audience === null) {
			throw new NotAuthorizedException(message: 'You may not render this report template.');
		}

		$this->audience->assertAllowed(template: $template);
	}//end assertAudience()

	/**
	 * The export package render for a package format: `(template, period) => {mime, filename, bytes}`.
	 *
	 * @param string $format `package-json` or `package-xml`.
	 *
	 * @return Closure The renderer's `render` or `renderXml`, called with `template` and `period`.
	 *
	 * @throws InvalidArgumentException When no package renderer is wired.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-render-its-export-package-as-xml
	 */
	public function packageRender(string $format): Closure {
		if ($this->package === null) {
			throw new InvalidArgumentException('An export package is not available here');
		}

		if ($format === ReportExportPackageRender::FORMAT_XML) {
			return $this->package->renderXml(...);
		}

		return $this->package->render(...);
	}//end packageRender()

	/**
	 * Refuse a template whose `result` block is malformed, before anything is read.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the `result` block names no schema.
	 *
	 * @spec openspec/changes/report-result-object/specs/rapportage-bi-export/spec.md
	 */
	public function checkResult(array $template): void {
		$this->results?->target(template: $template);
	}//end checkResult()

	/**
	 * Keep a run's figures as an object when the template has a `result` block.
	 *
	 * @param array<string, mixed>                     $run      The run's template, period and format.
	 * @param array<int, array<string, mixed>>         $resolved The resolved sections.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/report-result-object/specs/rapportage-bi-export/spec.md
	 */
	public function storeResult(array $run, array $resolved): void {
		$this->results?->store(run: $run, resolved: $resolved);
	}//end storeResult()
}//end class
