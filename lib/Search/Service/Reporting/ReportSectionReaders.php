<?php

/**
 * The optional readers a report section may count through: a related object, or the whole instance.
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
 * Bundles the readers ReportSectionQuery uses beyond the section's own register and schema;
 * a reader left out refuses the sections that need it.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSectionReaders {
	/**
	 * Constructor.
	 *
	 * @param ReportRelatedReaders|null  $related  Counts through a related object (`currentValue`, a relation path).
	 * @param ReportInstanceObjects|null $instance Counts a `scope: instance` section across every register and schema.
	 */
	public function __construct(
		public readonly ?ReportRelatedReaders $related = null,
		public readonly ?ReportInstanceObjects $instance = null,
	) {
	}//end __construct()

	/**
	 * The related-object readers; none wired refuses each section that needs one.
	 *
	 * @return ReportRelatedReaders
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function related(): ReportRelatedReaders {
		return ($this->related ?? new ReportRelatedReaders());
	}//end related()
}//end class
