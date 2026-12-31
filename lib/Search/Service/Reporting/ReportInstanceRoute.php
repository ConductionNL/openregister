<?php

/**
 * Which runner an instance-wide report section goes to.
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

/**
 * Routes a section: an instance-wide one to the instance runner, any other to none.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportInstanceRoute {
	/**
	 * The instance runner for an instance-wide section, null for any other section.
	 *
	 * @param ReportInstanceObjects|null $instance The wired instance runner, if any.
	 * @param ReportSectionSource        $source   Where the section counts.
	 *
	 * @return ReportInstanceObjects|null The runner, or null when the section names its register and schema.
	 *
	 * @throws InvalidArgumentException When the section is instance-wide and no runner is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function runner(?ReportInstanceObjects $instance, ReportSectionSource $source): ?ReportInstanceObjects {
		if ($source->instance === false) {
			return null;
		}

		if ($instance === null) {
			throw new InvalidArgumentException('A report section with `scope: instance` is not available here');
		}

		return $instance;
	}//end runner()
}//end class
