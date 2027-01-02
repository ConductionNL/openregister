<?php

/**
 * TransparencyReportTarget — the register and schema a Woo report reads.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * The register and schema a Woo report is drawn up over.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyReportTarget {
	/**
	 * Constructor.
	 *
	 * @param string $registerRef The register's slug or id.
	 * @param string $schemaRef   The schema's slug or id; empty when the register has one schema.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function __construct(
		public readonly string $registerRef,
		public readonly string $schemaRef='',
	) {
	}//end __construct()
}//end class
