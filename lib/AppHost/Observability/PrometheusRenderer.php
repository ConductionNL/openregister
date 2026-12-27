<?php

/**
 * OpenRegister AppHost — Prometheus Renderer
 *
 * Renders MetricSample value objects to Prometheus text exposition format
 * 0.0.4 (HELP/TYPE lines, `{app}_` prefix sanitised to [a-z0-9_], label
 * value escaping). The exposition format is engine-owned so adopting apps
 * cannot drift it (fixes shillinq's JSON metrics on adoption).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Observability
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

namespace OCA\OpenRegister\AppHost\Observability;

/**
 * Renders metric samples to Prometheus text exposition format 0.0.4.
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
 */
class PrometheusRenderer {
	/**
	 * The Content-Type for Prometheus text exposition 0.0.4.
	 */
	public const CONTENT_TYPE = 'text/plain; version=0.0.4; charset=utf-8';

	/**
	 * Render a list of metric families for a given app prefix.
	 *
	 * @param string $appId Calling app id (used for the metric prefix).
	 * @param MetricSample[] $samples Metric families.
	 *
	 * @return string Prometheus text exposition.
	 *
	 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.1
	 */
	public function render(string $appId, array $samples): string {
		$prefix = $this->sanitizePrefix(appId: $appId);
		$lines  = [];

		foreach ($samples as $sample) {
			$metricName = $prefix . '_' . $this->sanitizeMetricName(name: $sample->name);
			$lines      = array_merge($lines, $this->familyLines(metricName: $metricName, sample: $sample));
		}

		return implode("\n", $lines) . "\n";
	}//end render()

	/**
	 * The exposition lines of one metric family: HELP, TYPE, one line per point, then a blank line.
	 *
	 * @param string       $metricName The prefixed, sanitised metric name.
	 * @param MetricSample $sample     The family.
	 *
	 * @return string[]
	 */
	private function familyLines(string $metricName, MetricSample $sample): array {
		$metricType = self::metricTypeOf(sample: $sample);

		$lines   = [];
		$lines[] = '# HELP ' . $metricName . ' ' . $this->escapeHelp(text: $sample->help);
		$lines[] = '# TYPE ' . $metricName . ' ' . $metricType;

		foreach ($sample->samples as $point) {
			$lines[] = $this->pointLine(metricName: $metricName, metricType: $metricType, point: $point);
		}

		$lines[] = '';
		return $lines;
	}//end familyLines()

	/**
	 * The exposition type of a sample: counter and histogram as declared, anything else a gauge.
	 *
	 * @param MetricSample $sample The sample family.
	 *
	 * @return string
	 */
	private static function metricTypeOf(MetricSample $sample): string {
		if (in_array($sample->type, ['counter', 'histogram'], true) === true) {
			return $sample->type;
		}

		return 'gauge';
	}//end metricTypeOf()

	/**
	 * One sample line: name, suffix, labels and value.
	 *
	 * @param string               $metricName The family name.
	 * @param string               $metricType The exposition type.
	 * @param array<string, mixed> $point      The sample point, with labels and value.
	 *
	 * @return string
	 */
	private function pointLine(string $metricName, string $metricType, array $point): string {
		$suffix = $this->pointSuffix(metricType: $metricType, point: $point);
		return $metricName . $suffix . $this->renderLabels(labels: $point['labels']) . ' ' . $this->renderValue(value: $point['value']);
	}//end pointLine()

	/**
	 * The series suffix of one point of a family.
	 *
	 * A histogram family is three series: `_bucket` (one point per `le`
	 * boundary), `_sum` and `_count`. A histogram point names its series in
	 * an optional `suffix` key; any other value, and any suffix on a gauge or
	 * counter point, is ignored, so a point can never rename its family.
	 *
	 * @param string              $metricType The rendered TYPE of the family.
	 * @param array<string,mixed> $point      One point.
	 *
	 * @return string The suffix, or an empty string.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function pointSuffix(string $metricType, array $point): string {
		$suffix = $point['suffix'] ?? '';
		if ($metricType !== 'histogram' || in_array($suffix, ['_bucket', '_sum', '_count'], true) === false) {
			return '';
		}

		return $suffix;
	}//end pointSuffix()

	/**
	 * Sanitise the app id into a Prometheus-safe metric prefix `[a-z0-9_]`.
	 *
	 * @param string $appId Calling app id.
	 *
	 * @return string
	 */
	private function sanitizePrefix(string $appId): string {
		$prefix = strtolower($appId);
		$prefix = preg_replace('/[^a-z0-9_]/', '_', $prefix);
		$prefix = trim((string)$prefix, '_');
		if ($prefix === '' || preg_match('/^[a-z_]/', $prefix) !== 1) {
			$prefix = 'app_' . $prefix;
		}

		return $prefix;
	}//end sanitizePrefix()

	/**
	 * Sanitise a metric name body to `[a-zA-Z0-9_]`.
	 *
	 * @param string $name Metric name.
	 *
	 * @return string
	 */
	private function sanitizeMetricName(string $name): string {
		return (string)preg_replace('/[^a-zA-Z0-9_]/', '_', $name);
	}//end sanitizeMetricName()

	/**
	 * Render a label set into `{k="v",...}` (or empty string).
	 *
	 * @param array<string, string> $labels Label map.
	 *
	 * @return string
	 */
	private function renderLabels(array $labels): string {
		if ($labels === []) {
			return '';
		}

		$parts = [];
		foreach ($labels as $key => $value) {
			$safeKey = (string)preg_replace('/[^a-zA-Z0-9_]/', '_', (string)$key);
			if (preg_match('/^[a-zA-Z_]/', $safeKey) !== 1) {
				$safeKey = '_' . $safeKey;
			}

			$parts[] = $safeKey . '="' . $this->escapeLabelValue(value: (string)$value) . '"';
		}

		return '{' . implode(',', $parts) . '}';
	}//end renderLabels()

	/**
	 * Escape a label value per the exposition format (backslash, quote, newline).
	 *
	 * @param string $value Raw value.
	 *
	 * @return string
	 */
	private function escapeLabelValue(string $value): string {
		return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value);
	}//end escapeLabelValue()

	/**
	 * Escape HELP text (backslash + newline).
	 *
	 * @param string $text Help text.
	 *
	 * @return string
	 */
	private function escapeHelp(string $text): string {
		return str_replace(['\\', "\n"], ['\\\\', '\\n'], $text);
	}//end escapeHelp()

	/**
	 * Render a numeric value (ints stay integral, floats keep precision).
	 *
	 * @param float|int $value Value.
	 *
	 * @return string
	 */
	private function renderValue(float|int $value): string {
		if (is_int($value) === true || (float)(int)$value === (float)$value) {
			return (string)(int)$value;
		}

		return (string)$value;
	}//end renderValue()
}//end class
