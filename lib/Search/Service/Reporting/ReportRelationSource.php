<?php

/**
 * OpenRegister ReportRelationSource
 *
 * The register and schema a report reads, with the relation paths among its fields.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * The register and schema a report reads, and the relation paths among the fields it reads.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportRelationSource {
	/**
	 * The paths by relation: `[relation => [path => related field]]`.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $paths = [];

	/**
	 * Constructor.
	 *
	 * @param Register $register The source register.
	 * @param Schema   $schema   The source schema.
	 */
	public function __construct(
		public readonly Register $register,
		public readonly Schema $schema,
	) {
	}//end __construct()

	/**
	 * A copy that reads these fields; plain fields are left out of its paths.
	 *
	 * @param list<string> $fields The fields as a section names them.
	 *
	 * @return self
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the field name.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function reading(array $fields): self {
		$copy = clone $this;
		$copy->paths = [];
		foreach ($fields as $field) {
			$path = ReportRelationPaths::split(field: $field);
			if ($path !== null) {
				$copy->paths[$path['relation']][$field] = $path['field'];
			}
		}

		return $copy;
	}//end reading()

	/**
	 * The paths by relation: `[relation => [path => related field]]`.
	 *
	 * @return array<string, array<string, string>>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function paths(): array {
		return $this->paths;
	}//end paths()
}//end class
