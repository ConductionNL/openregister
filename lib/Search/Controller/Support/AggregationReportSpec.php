<?php

/**
 * What one ad-hoc report asks for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

/**
 * The group fields, metrics and `having` conditions of one `report` request,
 * read from the request once.
 *
 * Built by AggregationController for one request and never handed outside it.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */
final class AggregationReportSpec {
	/**
	 * Constructor.
	 *
	 * @param array<int, string>                                   $groupFields The group fields as the caller wrote them; at least one.
	 * @param array<int, array{metric: string, field: mixed}>|null $metrics     The parsed metrics list, or null for the single pair.
	 * @param array<int, array{metric: string, field: mixed}>      $entries     The metric entries the report runs.
	 * @param array<string, array<string, float>>                  $having      The parsed `having` conditions: column => operator => operand.
	 */
	public function __construct(
		public readonly array $groupFields,
		public readonly ?array $metrics,
		public readonly array $entries,
		public readonly array $having,
	) {
	}//end __construct()
}//end class
