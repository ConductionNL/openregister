<?php

/**
 * ReportWidgetSources — where a report widget's data comes from.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;

/**
 * The three readers a dashboard widget's data source resolves through: a named aggregation, a GraphQL query, and the
 * server-side statistics read (absent where no statistics resolver is wired).
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportWidgetSources {
	/**
	 * Constructor.
	 *
	 * @param AggregationRunnerInterface    $aggregationRunner Server-side aggregation runner.
	 * @param GraphQLService                $graphqlService    GraphQL executor.
	 * @param ReportStatisticsResolver|null $statistics        Server-side reads of `statistics` widgets (#1372).
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(
		public readonly AggregationRunnerInterface $aggregationRunner,
		public readonly GraphQLService $graphqlService,
		public readonly ?ReportStatisticsResolver $statistics = null,
	) {
	}//end __construct()
}//end class
