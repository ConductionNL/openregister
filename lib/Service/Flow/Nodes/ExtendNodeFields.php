<?php

/**
 * The fields an extend-references step is configured to extend.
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
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IL10N;
use UnexpectedValueException;

/**
 * Reads the `properties` setting of an extend-references step (a list, or a comma-separated
 * string) into trimmed, distinct field paths, and refuses a step that names none.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
final class ExtendNodeFields
{

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translates the refusals.
	 */
	public function __construct(private readonly IL10N $l10n)
	{
	}//end __construct()

	/**
	 * The configured fields, from a list or a comma-separated text.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return array<int, string> The field paths.
	 *
	 * @throws UnexpectedValueException When no field, or a field that is not text, is named.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function required(array $config): array {
		$properties = $this->named(config: $config);
		$this->requireAny(properties: $properties);

		return $properties;
	}//end required()

	/**
	 * The field paths the configuration names, trimmed and without duplicates; none when it names none.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return array<int, string> The field paths.
	 *
	 * @throws UnexpectedValueException When a field that is not text is named.
	 */
	private function named(array $config): array {
		$properties = [];
		foreach ($this->raw(config: $config) as $property) {
			$property = $this->trimmed(property: $property);
			if ($property !== '') {
				$properties[] = $property;
			}
		}

		return array_values(array_unique($properties));
	}//end named()

	/**
	 * Refuse a configuration that names no field.
	 *
	 * @param array<int, string> $properties The field paths named.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When no field is named.
	 */
	private function requireAny(array $properties): void {
		if ($properties === []) {
			throw new UnexpectedValueException($this->l10n->t('An extend-references step needs the fields to extend.'));
		}
	}//end requireAny()

	/**
	 * The configured fields as given: a list, or a comma-separated text split into one.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return array The untrimmed fields.
	 *
	 * @throws UnexpectedValueException When the fields are neither a list nor a text.
	 */
	private function raw(array $config): array {
		$raw = ($config['properties'] ?? null);
		if (is_string($raw) === true) {
			$raw = explode(',', $raw);
		}

		if (is_array($raw) === false) {
			throw new UnexpectedValueException($this->l10n->t('An extend-references step needs the fields to extend.'));
		}

		return $raw;
	}//end raw()

	/**
	 * One configured field, trimmed.
	 *
	 * @param mixed $property The configured field.
	 *
	 * @return string The trimmed field path, '' for a blank one.
	 *
	 * @throws UnexpectedValueException When the field is not text.
	 */
	private function trimmed(mixed $property): string {
		if (is_string($property) === false) {
			throw new UnexpectedValueException($this->l10n->t('An extend-references step\'s fields must be text.'));
		}

		return trim($property);
	}//end trimmed()
}//end class
