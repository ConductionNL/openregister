<?php

/**
 * OpenRegister Handoff Aggregate Checks
 *
 * Schema-save rules for the `aggregate` block of a handoff entry: `groupBy` is a
 * non-empty list of source properties, `select` a map over source properties and
 * `statusField` a source property.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * Checks an entry's `aggregate` block at schema save.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffAggregateChecks {

	private const CODE = 'handoff-bad-aggregate';

	private const MALFORMED = '`aggregate` must be an object with a non-empty `groupBy` list, '
		.'an optional `select` map and an optional `statusField`.';

	/**
	 * The errors of the entry's `aggregate` block; none when it has no block.
	 *
	 * @param HandoffAnnotationEntry $entry The entry.
	 *
	 * @return array<int, array{code: string, message: string}> The aggregate errors.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoffAggregate::fromEntry is a pure parser of the block.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function errors(HandoffAnnotationEntry $entry): array {
		$block = $entry->field(key: 'aggregate');
		if ($block === null) {
			return [];
		}

		$aggregate = HandoffAggregate::fromEntry(entry: ['aggregate' => $block]);
		if ($aggregate === null) {
			return [$entry->fault(code: self::CODE, message: self::MALFORMED)];
		}

		return $this->unknownPropertyErrors(entry: $entry, names: $this->named(aggregate: $aggregate));
	}//end errors()

	/**
	 * Every source property the block names.
	 *
	 * @param HandoffAggregate $aggregate The parsed block.
	 *
	 * @return list<string> The names, each once.
	 */
	private function named(HandoffAggregate $aggregate): array {
		$named = array_merge($aggregate->groupBy, array_map(callback: 'strval', array: array_keys($aggregate->select)));
		if ($aggregate->statusField !== null) {
			$named[] = $aggregate->statusField;
		}

		return array_values(array_unique($named));
	}//end named()

	/**
	 * One error per named property the source schema lacks.
	 *
	 * @param HandoffAnnotationEntry $entry The entry, with the source properties.
	 * @param list<string>           $names The named properties.
	 *
	 * @return array<int, array{code: string, message: string}> The errors.
	 */
	private function unknownPropertyErrors(HandoffAnnotationEntry $entry, array $names): array {
		$errors = [];
		foreach ($names as $property) {
			if (array_key_exists($property, $entry->properties) === false) {
				$message  = sprintf('`aggregate` names `%s`, which the source schema does not define.', $property);
				$errors[] = $entry->fault(code: self::CODE, message: $message);
			}
		}

		return $errors;
	}//end unknownPropertyErrors()
}//end class
