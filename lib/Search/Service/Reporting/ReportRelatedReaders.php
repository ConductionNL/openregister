<?php

/**
 * OpenRegister ReportRelatedReaders
 *
 * The readers of sections that count through a related object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * The readers of sections that count through a related object.
 *
 * A section with a `currentValue` counts the rows that meet a related object's
 * current value; a section grouped by `<relation>.<field>` counts per related
 * value. Either reader may be absent, and its section is then refused.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportRelatedReaders {
	/**
	 * Constructor.
	 *
	 * @param ReportCurrentValueFilter|null $current Counts the rows that meet a related object's current value.
	 * @param ReportRelationGroups|null     $groups  Counts a section grouped by a relation path.
	 */
	public function __construct(
		private readonly ?ReportCurrentValueFilter $current = null,
		private readonly ?ReportRelationGroups $groups = null,
	) {
	}//end __construct()

	/**
	 * The current-value reader.
	 *
	 * @return ReportCurrentValueFilter
	 *
	 * @throws InvalidArgumentException When none is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function current(): ReportCurrentValueFilter {
		if ($this->current === null) {
			throw new InvalidArgumentException('`currentValue` is not available here');
		}

		return $this->current;
	}//end current()

	/**
	 * Whether a section's `groupBy` is a relation path of its source schema.
	 *
	 * False when no relation-path reader is wired, so a dotted field then stays with the aggregation runner.
	 *
	 * @param ReportSectionSource $source  Where the section counts.
	 * @param string              $groupBy The field the section groups by.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groupsRelation(ReportSectionSource $source, string $groupBy): bool {
		if ($this->groups === null) {
			return false;
		}

		return $this->groups->readsPath(source: $source, groupBy: $groupBy);
	}//end groupsRelation()

	/**
	 * The relation-path group reader.
	 *
	 * @return ReportRelationGroups
	 *
	 * @throws InvalidArgumentException When none is wired.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groups(): ReportRelationGroups {
		if ($this->groups === null) {
			throw new InvalidArgumentException('Grouping by a relation path is not available here');
		}

		return $this->groups;
	}//end groups()
}//end class
