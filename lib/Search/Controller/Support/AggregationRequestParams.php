<?php

/**
 * AggregationRequestParams — the metrics, groupBy and period params of the aggregation endpoints.
 *
 * Parses `metrics` (JSON list or comma list), `groupBy` (with its `limit`) and the
 * `from`/`to` period params of the compare endpoint from the request, exactly as the
 * aggregation controller has always read them.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCP\IRequest;

/**
 * The request params the aggregation endpoints share.
 */
final class AggregationRequestParams {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Parse the optional `metrics` multi-metric list request param
	 * (REQ-AGG-102) into the shape {@see AggregationQuery::create()}'s
	 * `metrics` argument expects.
	 *
	 * Wire shape: `metrics[0][metric]=count&metrics[1][metric]=sum&
	 * metrics[1][field]=price` (PHP parses this into a nested array via
	 * `IRequest::getParam()`, same convention as the existing `filter[...]`
	 * param). Returns null when the param is absent/empty so callers can
	 * distinguish "no metrics list — use the legacy single metric/field
	 * pair" from "an explicit (possibly one-element) list".
	 *
	 * @return array<int, array{metric: string, field: ?string}>|null
	 */
	public function parseMetricsParam(): ?array {
		$raw = $this->request->getParam('metrics');
		if (is_array($raw) === false || count($raw) === 0) {
			return $this->parseMetricCommaList();
		}

		$metrics = array_map(
			fn (array $entry): array => $this->metricEntry(entry: $entry),
			array_values(array_filter($raw, 'is_array'))
		);
		if (count($metrics) === 0) {
			return null;
		}

		return $metrics;
	}//end parseMetricsParam()

	/**
	 * The short multi-metric spelling `metric=count,sum,avg&field=amount`:
	 * every listed metric but count takes the one `field` param. A single
	 * metric (no comma) returns null and stays the legacy single pair, so
	 * existing callers see the same query; a malformed entry is left to
	 * {@see AggregationQuery::create()} to refuse with a 400.
	 *
	 * @return array<int, array{metric: string, field: mixed}>|null The list, or null for one metric.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	private function parseMetricCommaList(): ?array {
		$names = $this->commaMetricNames();
		if ($names === null) {
			return null;
		}

		$field = $this->request->getParam('field');

		return array_map(fn (string $name): array => $this->commaEntry(name: $name, field: $field), $names);
	}//end parseMetricCommaList()

	/**
	 * One entry of the short multi-metric spelling: count takes no field, every other metric the shared one.
	 *
	 * @param string $name  The metric name.
	 * @param mixed  $field The shared `field` param.
	 *
	 * @return array{metric: string, field: mixed}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 */
	private function commaEntry(string $name, mixed $field): array {
		if ($name === AggregationQuery::METRIC_COUNT) {
			$field = null;
		}

		return $this->metricEntry(entry: ['metric' => $name, 'field' => $field]);
	}//end commaEntry()

	/**
	 * The metric names of `metric=count,sum,avg`, or null unless at least two are listed.
	 *
	 * @return array<int, string>|null The names, or null for one metric.
	 */
	private function commaMetricNames(): ?array {
		$raw = $this->request->getParam('metric');
		if (is_string($raw) === false || str_contains($raw, ',') === false) {
			return null;
		}

		$names = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $name): bool => $name !== ''));
		if (count($names) < 2) {
			return null;
		}

		return $names;
	}//end commaMetricNames()

	/**
	 * One `metrics[...]` entry as the query expects it; a blank field means none.
	 *
	 * @param array<string, mixed> $entry The raw entry.
	 *
	 * @return array{metric: string, field: mixed}
	 */
	private function metricEntry(array $entry): array {
		$entryField = ($entry['field'] ?? null);
		if ($entryField === '') {
			$entryField = null;
		}

		return [
			'metric' => (string)($entry['metric'] ?? ''),
			'field' => $entryField,
		];
	}//end metricEntry()

	/**
	 * The groupBy spec of a grouped request.
	 *
	 * A single field keeps the pre-existing `{field: ...}` shape
	 * (byte-identical response for existing single-field callers);
	 * more than one field switches to the multi-field `{fields: [...]}`
	 * cross-tab shape (REQ-AGG-101). `sort` (asc|desc) and a positive
	 * `limit` are carried when sent.
	 *
	 * @param array<int, string> $groupFields The non-empty group fields.
	 *
	 * @return array<string, mixed> The groupBy spec.
	 */
	public function groupSpec(array $groupFields): array {
		$groupSpec = ['field' => $groupFields[0]];
		if (count($groupFields) > 1) {
			$groupSpec = ['fields' => $groupFields];
		}

		$sort = $this->request->getParam('sort');
		if (in_array($sort, ['asc', 'desc'], true) === true) {
			$groupSpec['sort'] = $sort;
		}

		$limit = $this->groupLimit();
		if ($limit !== null) {
			$groupSpec['limit'] = $limit;
		}

		return $groupSpec;
	}//end groupSpec()

	/**
	 * The positive `limit` of a grouped request, or null when it is absent or not positive.
	 *
	 * @return int|null
	 */
	private function groupLimit(): ?int {
		$limit = $this->request->getParam('limit');
		if ($limit === null || (string)$limit === '' || (int)$limit <= 0) {
			return null;
		}

		return (int)$limit;
	}//end groupLimit()

	/**
	 * Parse the `groupBy` request param into an ordered list of field
	 * names (REQ-AGG-101).
	 *
	 * Accepts three wire shapes so existing single-field callers are
	 * unaffected:
	 *  - a single field name: `groupBy=status` → `['status']`;
	 *  - a comma-separated list: `groupBy=status,type` → `['status', 'type']`;
	 *  - a repeated-param array (PHP's `groupBy[]=status&groupBy[]=type`
	 *    parsing): `['status', 'type']` passed straight through.
	 * Blank entries are dropped; the result may be empty (caller 400s).
	 *
	 * @return array<int, string> Ordered, non-empty field names.
	 */
	public function parseGroupByParam(): array {
		$fields = [];
		foreach ($this->groupByCandidates() as $candidate) {
			if (is_string($candidate) === false) {
				continue;
			}

			$trimmed = trim($candidate);
			if ($trimmed === '') {
				continue;
			}

			$fields[] = $trimmed;
		}

		return $fields;
	}//end parseGroupByParam()

	/**
	 * The raw `groupBy` entries: the repeated-param array as given, else the comma-separated parts.
	 *
	 * @return array<int|string, mixed>
	 */
	private function groupByCandidates(): array {
		$raw = $this->request->getParam('groupBy', '');

		if (is_array($raw) === true) {
			return $raw;
		}

		return explode(',', (string)$raw);
	}//end groupByCandidates()

	/**
	 * One period's bounds from `<name>_from`/`<name>_to` or `<name>[from]`/`<name>[to]`.
	 *
	 * @param string $name `period1` or `period2`.
	 *
	 * @return array{from: string, to: string}|null Null when a bound is missing.
	 */
	public function periodParam(string $name): ?array {
		$bounds = [];
		foreach (['from', 'to'] as $bound) {
			$value = $this->periodBound(name: $name, bound: $bound);
			if ($value === null) {
				return null;
			}

			$bounds[$bound] = $value;
		}

		return $bounds;
	}//end periodParam()

	/**
	 * What a period comparison asks for: the trimmed `register` and `schema` and both periods.
	 *
	 * @return array{register: string, schema: string, periods: array<string, array{from: string, to: string}>}|null
	 *         `periods` holds `period1` and `period2`; null when the register, the schema or a bound of either period is missing.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public function comparison(): ?array {
		$register = trim((string)$this->request->getParam('register', ''));
		$schema   = trim((string)$this->request->getParam('schema', ''));
		$periods  = [
			'period1' => $this->periodParam(name: 'period1'),
			'period2' => $this->periodParam(name: 'period2'),
		];
		if (in_array('', [$register, $schema], true) === true || in_array(null, $periods, true) === true) {
			return null;
		}

		return ['register' => $register, 'schema' => $schema, 'periods' => $periods];
	}//end comparison()

	/**
	 * One bound of a period, `<name>[<bound>]` before `<name>_<bound>`, trimmed; null when missing.
	 *
	 * @param string $name  `period1` or `period2`.
	 * @param string $bound `from` or `to`.
	 *
	 * @return string|null
	 */
	private function periodBound(string $name, string $bound): ?string {
		$nested = $this->request->getParam($name);
		$value  = null;
		if (is_array($nested) === true) {
			$value = ($nested[$bound] ?? null);
		}

		$value ??= $this->request->getParam($name . '_' . $bound);
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end periodBound()

	/**
	 * The primary metric and field: the first metrics entry when a list was
	 * sent, else the `metric` (default count) and `field` params, an empty
	 * field meaning none.
	 *
	 * @param array<int, array{metric: string, field: ?string}>|null $metrics The parsed metrics list.
	 *
	 * @return array{metric: string, field: mixed} The primary pair.
	 */
	public function primaryMetric(?array $metrics): array {
		if ($metrics !== null) {
			return ['metric' => $metrics[0]['metric'], 'field' => $metrics[0]['field']];
		}

		$field = $this->request->getParam('field');
		if ($field === '') {
			$field = null;
		}

		return ['metric' => (string)$this->request->getParam('metric', 'count'), 'field' => $field];
	}//end primaryMetric()

	/**
	 * The report's metric entries: the parsed list, else the one
	 * `metric`/`field` pair (count taking no field).
	 *
	 * @param array<int, array{metric: string, field: mixed}>|null $metrics The parsed list, or null.
	 *
	 * @return array<int, array{metric: string, field: mixed}>
	 */
	public function reportEntries(?array $metrics): array {
		if ($metrics !== null) {
			return $metrics;
		}

		$primary = $this->primaryMetric(metrics: null);
		if ($primary['metric'] === AggregationQuery::METRIC_COUNT) {
			$primary['field'] = null;
		}

		return [$primary];
	}//end reportEntries()

	/**
	 * The field the report's metrics run over, null when only count runs.
	 *
	 * @param array<int, array{metric: string, field: mixed}> $entries The metric entries.
	 *
	 * @return string|null
	 */
	public function reportField(array $entries): ?string {
		foreach ($entries as $entry) {
			if (is_string($entry['field']) === true && $entry['field'] !== '') {
				return $entry['field'];
			}
		}

		return null;
	}//end reportField()
}//end class
