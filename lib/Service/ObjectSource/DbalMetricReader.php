<?php

/**
 * DbalMetricReader — computes one aggregation metric live in the external
 * database a dbal-source schema projects.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

/**
 * The aggregation path of {@see DbalObjectSourceProvider::aggregateMetric()}.
 *
 * Resolves the source and its columns, refuses an unsupported metric or a
 * value field that is not a column before connecting, opens the connection,
 * builds the aggregator's query on the guarded FROM expression and runs it
 * through the row reader, so a failure maps to the same 502/503 as a read.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
class DbalMetricReader {

	/**
	 * Constructor.
	 *
	 * @param DbalSourceResolver   $resolver   Resolves the backing source and its columns.
	 * @param DbalSourceConnector  $connector  Opens the source connection.
	 * @param DbalSelectStatements $selects    Builds the guarded FROM expression.
	 * @param DbalRowReader        $reader     Runs a read and maps its failures.
	 * @param DbalAggregator       $aggregator Builds and runs the aggregation query.
	 */
	public function __construct(
		private readonly DbalSourceResolver $resolver,
		private readonly DbalSourceConnector $connector,
		private readonly DbalSelectStatements $selects,
		private readonly DbalRowReader $reader,
		private readonly DbalAggregator $aggregator,
	) {
	}//end __construct()

	/**
	 * Compute one metric, or null to let the caller fall back.
	 *
	 * @param DbalObjectRef     $ref     The register, schema and dbal-source configuration.
	 * @param DbalMetricRequest $request The metric, field, filter and result shape.
	 *
	 * @return array{value: int|float|null}|array{groups: array<int, array{key: mixed, value: int|float|null}>}|null
	 *
	 * @throws DbalObjectSourceException On an unreachable DB (503) or query error (502).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function read(DbalObjectRef $ref, DbalMetricRequest $request): ?array {
		$context = $this->aggregationContext(ref: $ref, request: $request);
		if ($context === null) {
			return null;
		}

		$aggregation = new DbalAggregation(metric: $request->metric, field: $request->field, filter: $request->filter, columns: $context[1]);
		// The value field is checked before connecting, so a misconfigured field
		// answers null without touching the external database.
		if ($aggregation->lacksValueField() === true) {
			return null;
		}

		$connection = $this->connector->connectUnlessDriverMissing(source: $context[0]);
		if ($connection === null) {
			return null;
		}

		$target = new DbalTarget(connection: $connection, ref: $ref, columns: $context[1]);
		$from   = new DbalFromClause(
			connection: $connection,
			table: $this->selects->fromExpression(connection: $connection, config: $ref->config)
		);
		$query  = $this->aggregator->query(from: $from, aggregation: $aggregation);

		return $this->reader->readThrough(target: $target, read: fn (): ?array => $this->aggregator->run(query: $query, shape: $request->shape));
	}//end read()

	/**
	 * The source and columns an aggregation reads, or null for an unsupported metric or an unresolvable source.
	 *
	 * @param DbalObjectRef     $ref     The register, schema and dbal-source configuration.
	 * @param DbalMetricRequest $request The metric, field, filter and result shape.
	 *
	 * @return array{0: \OCA\OpenRegister\Kernel\Contracts\SourceInterface, 1: array<int, string>}|null [source, columns] or null.
	 */
	private function aggregationContext(DbalObjectRef $ref, DbalMetricRequest $request): ?array {
		if (in_array($request->metric, ['count', 'sum', 'avg', 'min', 'max'], true) === false) {
			return null;
		}

		return $this->resolver->resolveContext(config: $ref->config, schema: $ref->schema);
	}//end aggregationContext()
}//end class
