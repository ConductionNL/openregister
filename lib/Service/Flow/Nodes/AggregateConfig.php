<?php

/**
 * The configuration check of the aggregate node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IL10N;
use UnexpectedValueException;

/**
 * Refuses a group list or a reducer the aggregate node cannot compute.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */
final class AggregateConfig {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for the refusals.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The configuration with `groupBy` and `reducers` as structures, decoding JSON text the editor saved.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return array The configuration.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	public static function decoded(array $config): array {
		foreach (['groupBy', 'reducers'] as $key) {
			if (is_string($config[$key] ?? null) === true) {
				$config = self::decodedKey(config: $config, key: $key);
			}
		}

		return $config;
	}//end decoded()

	/**
	 * Decode one textarea value: an empty one is dropped, valid JSON becomes its array, anything else stays.
	 *
	 * @param array<string, mixed> $config The step configuration, with a string at `$key`.
	 * @param string               $key    The configuration key to decode.
	 *
	 * @return array<string, mixed> The configuration with that key decoded.
	 */
	private static function decodedKey(array $config, string $key): array {
		if (trim($config[$key]) === '') {
			unset($config[$key]);
			return $config;
		}

		$decoded = json_decode($config[$key], true);
		if (is_array($decoded) === true) {
			$config[$key] = $decoded;
		}

		return $config;
	}//end decodedKey()

	/**
	 * Refuse a group list or a reducer map the step cannot compute.
	 *
	 * @param mixed $groupBy  The configured group fields.
	 * @param mixed $reducers The configured reducers.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When either is malformed.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
	 */
	public function validate(mixed $groupBy, mixed $reducers): void {
		$this->validateGroupBy(groupBy: $groupBy);

		if (is_array($reducers) === false || $reducers === [] || array_is_list($reducers) === true) {
			throw new UnexpectedValueException(
				$this->l10n->t('An aggregate step needs "reducers": an object of output field => {"op": ..., "path": ...}.')
			);
		}

		foreach ($reducers as $name => $reducer) {
			$this->validateReducer(name: (string)$name, reducer: $reducer);
		}
	}//end validate()

	/**
	 * Refuse a group list that is not a list of non-empty paths.
	 *
	 * @param mixed $groupBy The configured group fields.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it is malformed.
	 */
	private function validateGroupBy(mixed $groupBy): void {
		if (is_array($groupBy) === false || array_is_list($groupBy) === false) {
			throw new UnexpectedValueException($this->l10n->t('"groupBy" is a list of field paths.'));
		}

		if (count(array_filter($groupBy, static fn (mixed $path): bool => is_string($path) === false || trim($path) === '')) > 0) {
			throw new UnexpectedValueException($this->l10n->t('"groupBy" holds only non-empty field paths.'));
		}
	}//end validateGroupBy()

	/**
	 * Refuse one reducer that is not an object with a known op and the fields that op needs.
	 *
	 * @param string $name    The output field.
	 * @param mixed  $reducer The reducer.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the reducer is malformed.
	 */
	private function validateReducer(string $name, mixed $reducer): void {
		$op = self::opOf(reducer: $reducer);
		if (in_array($op, AggregateReducers::OPS, true) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('Reducer "%1$s" needs an "op": one of %2$s.', [$name, implode(', ', AggregateReducers::OPS)])
			);
		}

		$this->validateRequiredKeys(name: $name, reducer: (array)$reducer);
		$this->validateGapDays(name: $name, reducer: (array)$reducer);
	}//end validateReducer()

	/**
	 * The op a reducer declares, or '' when it is not an object or declares none.
	 *
	 * @param mixed $reducer The reducer definition.
	 *
	 * @return string The op.
	 */
	private static function opOf(mixed $reducer): string {
		if (is_array($reducer) === false) {
			return '';
		}

		return (string)($reducer['op'] ?? '');
	}//end opOf()

	/**
	 * Reject a reducer that lacks a field its op needs: a path, or a date field for ranges.
	 *
	 * @param string               $name    The reducer's name, for the message.
	 * @param array<string, mixed> $reducer The reducer definition, with a known op.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a needed field is missing or empty.
	 */
	private function validateRequiredKeys(string $name, array $reducer): void {
		$op    = (string)$reducer['op'];
		$needs = match ($op) {
			'count', 'collect' => [],
			'ranges' => ['dateField'],
			default => ['path'],
		};
		foreach ($needs as $key) {
			if (is_string($reducer[$key] ?? null) === false || trim($reducer[$key]) === '') {
				throw new UnexpectedValueException($this->l10n->t('Reducer "%1$s" (%2$s) needs "%3$s".', [$name, $op, $key]));
			}
		}
	}//end validateRequiredKeys()

	/**
	 * Reject a ranges reducer whose gap is not a whole number of days, 0 or more.
	 *
	 * @param string               $name    The reducer's name, for the message.
	 * @param array<string, mixed> $reducer The reducer definition, with a known op.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the gap is not a whole number of days.
	 */
	private function validateGapDays(string $name, array $reducer): void {
		$gapDays = ($reducer['gapDays'] ?? 0);
		if ($reducer['op'] === 'ranges' && (is_int($gapDays) === false || $gapDays < 0)) {
			throw new UnexpectedValueException($this->l10n->t('Reducer "%s": "gapDays" is a whole number of days, 0 or more.', [$name]));
		}
	}//end validateGapDays()
}//end class
