<?php

/**
 * The configuration of a repeat step that runs in slices: its form fields and its checks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IL10N;
use UnexpectedValueException;

/**
 * Describes and checks `passesPerRun`, `maxSecondsPerRun`, `collect` and `replaySafe`.
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */
final class IterationSliceConfig {

	/**
	 * A value that is exactly one `{{ dotted.path }}` placeholder, the shape FlowValueTemplate keeps the type of.
	 *
	 * @var string
	 */
	public const WHOLE_PLACEHOLDER = '/^\{\{\s*([A-Za-z0-9_@.]+)\s*\}\}$/';

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations.
	 */
	public function __construct(private readonly IL10N $l10n) {
	}//end __construct()

	/**
	 * The form fields of running the step in slices.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function fields(): array {
		return [
			$this->field(key: 'passesPerRun', help: 'Pause the run after this many passes and go on in a new process, from the page it reached. '
				. 'Leave empty to run every pass at once.'),
			$this->field(key: 'maxSecondsPerRun', help: 'Pause the run once a slice has run this long. Defaults to 600 when passes per slice is set.'),
			$this->field(key: 'collect', help: 'On by default. Off returns the items that entered the step, so a long loop keeps nothing per pass; '
				. 'a step that runs in slices needs it off.'),
			$this->field(key: 'replaySafe', help: 'Turn on only when repeating a pass does no harm, for example when it only reads or upserts. '
				. 'Then a slice whose process died is run again from the last finished slice instead of failing the run.'),
		];
	}//end fields()

	/**
	 * Refuse a sliced step that collects, bounds that are not positive whole numbers, and a `collect` that is not a boolean.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the slicing is unusable.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function assert(array $config): void {
		$this->assertBooleans(config: $config);
		if (array_intersect_key($config, array_flip(IterationSlice::SLICE_KEYS)) === []) {
			return;
		}

		$this->assertPositive(config: $config);
		if (($config['collect'] ?? true) !== false) {
			throw new UnexpectedValueException(
				$this->l10n->t(
					'A repeat step that runs in slices needs "collect": false: its passes run in different processes, '
						. 'so it cannot gather their items.'
				)
			);
		}
	}//end assert()

	/**
	 * Whether a sliced step may run a slice again after its process died: it declares `replaySafe: true`.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return bool True when it may.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-1
	 */
	public static function replaySafe(array $config): bool {
		return ($config['replaySafe'] ?? false) === true
			&& array_intersect_key($config, array_flip(IterationSlice::SLICE_KEYS)) !== [];
	}//end replaySafe()

	/**
	 * `collect` and `replaySafe`, where set, are true or false.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When one is not.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-1
	 */
	private function assertBooleans(array $config): void {
		foreach (['collect', 'replaySafe'] as $key) {
			$this->assertBoolean(config: $config, key: $key);
		}
	}//end assertBooleans()

	/**
	 * A boolean field, where set, is true or false.
	 *
	 * @param array  $config The step configuration.
	 * @param string $key    `collect` or `replaySafe`.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it is not.
	 */
	private function assertBoolean(array $config, string $key): void {
		if (array_key_exists($key, $config) === true && is_bool($config[$key]) === false) {
			throw new UnexpectedValueException($this->l10n->t('The "%s" field must be true or false.', [$key]));
		}
	}//end assertBoolean()

	/**
	 * `passesPerRun` and `maxSecondsPerRun`, where set, are positive whole numbers, or one whole
	 * `{{ path }}` placeholder that the step resolves on the item entering it.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When one is neither.
	 *
	 * @spec openspec/changes/flow-slice-size-from-input/specs/flow-iteration/spec.md
	 */
	private function assertPositive(array $config): void {
		foreach (['passesPerRun', 'maxSecondsPerRun'] as $key) {
			if (array_key_exists($key, $config) === true && self::isSize(value: $config[$key]) === false) {
				throw new UnexpectedValueException($this->l10n->t('The "%s" field must be a positive whole number.', [$key]));
			}
		}
	}//end assertPositive()

	/**
	 * Whether a value is a positive whole number or one whole placeholder.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return bool True when it is.
	 */
	private static function isSize(mixed $value): bool {
		if (is_string($value) === true) {
			return preg_match(self::WHOLE_PLACEHOLDER, $value) === 1;
		}

		return is_int($value) === true && $value > 0;
	}//end isSize()

	/**
	 * One form field.
	 *
	 * @param string $key  The config key.
	 * @param string $help The help text.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function field(string $key, string $help): array {
		$labels = [
			'passesPerRun' => ['Passes per slice', 'number'],
			'maxSecondsPerRun' => ['Seconds per slice', 'number'],
			'collect' => ['Collect what every pass produced', 'boolean'],
			'replaySafe' => ['Safe to repeat a slice', 'boolean'],
		];

		return ['key' => $key, 'label' => $this->l10n->t($labels[$key][0]), 'type' => $labels[$key][1], 'help' => $this->l10n->t($help)];
	}//end field()
}//end class
