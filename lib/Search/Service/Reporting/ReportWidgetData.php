<?php

/**
 * OpenRegister ReportWidgetData
 *
 * Where a report widget's data comes from, by its data source mode.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;

/**
 * The data of one report widget for a server-side render: a named
 * aggregation, a GraphQL query, or audit-trail statistics.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportWidgetData {
	/**
	 * Constructor.
	 *
	 * @param AggregationRunnerInterface    $aggregationRunner Server-side aggregation runner.
	 * @param GraphQLService                $graphqlService    GraphQL executor.
	 * @param ReportStatisticsResolver|null $statistics        The `statistics`-mode data; without it those widgets stay empty.
	 */
	public function __construct(
		private readonly AggregationRunnerInterface $aggregationRunner,
		private readonly GraphQLService $graphqlService,
		private readonly ?ReportStatisticsResolver $statistics=null,
	) {
	}//end __construct()

	/**
	 * Fetch a data source's data by its mode.
	 *
	 * @param array<string, mixed> $dataSource The widget's data source.
	 * @param string               $mode       Its mode.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \Throwable When the aggregation or the query fails.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	public function fetch(array $dataSource, string $mode): ?array {
		if ($mode === 'aggregation') {
			return $this->runAggregation(dataSource: $dataSource);
		}

		if ($mode === 'graphql') {
			return $this->runGraphQL(dataSource: $dataSource);
		}

		if ($mode === 'statistics') {
			return $this->statistics?->resolve(dataSource: $dataSource);
		}

		return null;
	}//end fetch()

	/**
	 * Run a data source's named aggregation, or null when it names none.
	 *
	 * @param array<string, mixed> $dataSource The widget's data source.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	private function runAggregation(array $dataSource): ?array {
		$register = (string)($dataSource['register'] ?? '');
		$schema = (string)($dataSource['schema'] ?? '');
		$aggregation = (string)($dataSource['aggregation'] ?? '');
		if ($register === '' || $schema === '' || $aggregation === '') {
			return null;
		}

		// BypassRbac: report widgets render for viewers whose
		// authoritative reason is dashboard-read, not the
		// schema's `list` permission. The dashboard's own
		// RBAC gate already filtered the viewer at load time.
		return $this->aggregationRunner->run(
			ref: new NamedAggregationRef(register: $register, schema: $schema, name: $aggregation),
			options: new NamedAggregationOptions(bypassRbac: true)
		);
	}//end runAggregation()

	/**
	 * Run a data source's GraphQL query, or null when it has none.
	 *
	 * @param array<string, mixed> $dataSource The widget's data source.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	private function runGraphQL(array $dataSource): ?array {
		$query = (string)($dataSource['graphqlQuery'] ?? '');
		if ($query === '') {
			return null;
		}

		return $this->graphqlService->execute(query: $query);
	}//end runGraphQL()
}//end class
