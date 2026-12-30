<?php

/**
 * The hardening route's answer, from the stored hardening-report template.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Loads the `hardening-report` template object and answers the route from it.
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
 */
class HardeningTemplateReport {

	/**
	 * The slug of the seeded template the route reads.
	 */
	public const TEMPLATE_SLUG = 'hardening-report';

	/**
	 * The register and schema the report templates are installed in (ImportReportTemplatesRegister).
	 */
	public const TEMPLATES_SLUG = 'report-templates';

	/**
	 * Bundle the template finder and the answer builder.
	 *
	 * @param MagicObjectFinderInterface $objects Finds the template object by its slug.
	 * @param HardeningReportAnswer      $answer  Builds the route's answer from the template.
	 * @param RegisterSchemaCatalogInterface $catalog Resolves the report-templates register and schema.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
	 */
	public function __construct(
		private readonly MagicObjectFinderInterface $objects,
		private readonly HardeningReportAnswer $answer,
		private readonly RegisterSchemaCatalogInterface $catalog,
	) {
	}//end __construct()

	/**
	 * The route's answer: `{generated, meetsAllFloors, failing, controls, observed}`.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws DoesNotExistException When the hardening-report template is not installed.
	 * @throws MultipleObjectsReturnedException When the report-templates schema holds the slug twice.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
	 */
	public function report(): array {
		// Only the report-templates register and schema: an object elsewhere with
		// the same slug is not the template.
		$template = $this->objects->find(
			self::TEMPLATE_SLUG,
			register: $this->catalog->registers()->find(id: self::TEMPLATES_SLUG, _rbac: false, _multitenancy: false),
			schema: $this->catalog->schemas()->find(id: self::TEMPLATES_SLUG, _rbac: false, _multitenancy: false),
		)->getObject();

		return $this->answer->answer(template: $template);
	}//end report()
}//end class
