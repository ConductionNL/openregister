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
 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
 */
final class HandoffAggregateChecks {

	private const CODE = 'handoff-bad-aggregate';

	/**
	 * The errors of the entry's `aggregate` block; none when it has no block.
	 *
	 * @param HandoffAnnotationEntry $entry The entry.
	 *
	 * @return array<int, array{code: string, message: string}> The aggregate errors.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoffAggregate::fromEntry is a pure parser of the block.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function errors(HandoffAnnotationEntry $entry): array {
		$block = $entry->field(key: 'aggregate');
		if ($block === null) {
			return [];
		}

		$aggregate = null;
		if (is_array($block) === true) {
			$aggregate = HandoffAggregate::fromEntry(entry: ['aggregate' => $block]);
		}

		if ($aggregate === null) {
			$message = '`aggregate` must be an object with a non-empty `groupBy` list, an optional `select` map and an optional `statusField`.';
			return [$entry->fault(code: self::CODE, message: $message)];
		}

		$named = array_merge($aggregate->groupBy, array_map(callback: 'strval', array: array_keys($aggregate->select)));
		if ($aggregate->statusField !== null) {
			$named[] = $aggregate->statusField;
		}

		$errors = [];
		foreach (array_unique($named) as $property) {
			if (array_key_exists($property, $entry->properties) === false) {
				$message  = sprintf('`aggregate` names `%s`, which the source schema does not define.', $property);
				$errors[] = $entry->fault(code: self::CODE, message: $message);
			}
		}

		return $errors;
	}//end errors()
}//end class
