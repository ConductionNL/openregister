<?php

/**
 * The user-task step's performers, read from the item it runs for.
 *
 * A step may name its performer through a field of the item instead of a
 * fixed id: `"assignee": "{{ employee.0.managerUserId }}"` gives the task to
 * the manager of the case's employee, whoever that is for this run. The
 * placeholders are resolved once, when the step is entered, so the task, the
 * resume slot (whose assignee the resume check compares) and the suspension
 * all read the same performer.
 *
 * A placeholder that resolves to nothing leaves that performer source empty;
 * the other sources (candidate groups, a routing fallback) still apply.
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
 * @spec openspec/specs/flow-user-task-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalReference;

/**
 * Resolves item placeholders in a user-task step's performer fields.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::render() is the
 * shared placeholder walk every node uses.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md
 */
final class UserTaskItemPerformers {

	/**
	 * The configuration keys that name a performer.
	 *
	 * @var array<int, string>
	 */
	public const KEYS = ['assignee', 'candidates', 'routingFallback', 'candidateUsers', 'candidateGroups', 'candidateRole'];

	/**
	 * The step configuration with its performer placeholders resolved against the first item.
	 *
	 * Only the performer keys are touched, and only when they carry a
	 * placeholder; a configuration without one is returned as it is.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param array<int, mixed>    $items  The step's input items; the first is the representative.
	 *
	 * @return array<string, mixed> The configuration with resolved performers.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md
	 */
	public static function resolve(array $config, array $items): array {
		$json = self::representativeJson(items: $items);
		$templatedAssignee = self::isTemplated(config: $config, key: 'assignee');
		foreach (self::KEYS as $key) {
			if (self::isTemplated(config: $config, key: $key) === false) {
				continue;
			}

			$config[$key] = self::withoutBlanks(value: FlowValueTemplate::render(value: $config[$key], json: $json));
		}

		if ($templatedAssignee === true) {
			$config = self::fallbackForAnEmptyAssignee(config: $config);
		}

		return $config;
	}//end resolve()

	/**
	 * Whether a performer key is set and carries a placeholder.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param string               $key    The performer key.
	 *
	 * @return bool True when the key is present and templated.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md
	 */
	private static function isTemplated(array $config, string $key): bool {
		return array_key_exists($key, $config) === true && self::hasPlaceholder(value: $config[$key]) === true;
	}//end isTemplated()

	/**
	 * The routing fallback as the assignee, when the item's field named nobody and nothing else does.
	 *
	 * An assignee read from the item (`{{ assignee }}`) is empty on an item
	 * that has none. Left empty, the task is unassigned, and an unassigned
	 * step is open to anyone. The fallback the author declared is who they
	 * meant in that case, so it becomes the assignee. With a candidate pool
	 * configured the pool decides, as before.
	 *
	 * @param array<string, mixed> $config The configuration with resolved performers.
	 *
	 * @return array<string, mixed> The configuration, its assignee filled from the fallback where it applies.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-an-assignee-read-from-the-item-falls-back-to-the-declared-fallback
	 */
	private static function fallbackForAnEmptyAssignee(array $config): array {
		if (self::namesNobody(value: ($config['assignee'] ?? null)) === false
			|| self::namesNobody(value: ($config['routingFallback'] ?? null)) === true
		) {
			return $config;
		}

		foreach (['candidates', 'candidateUsers', 'candidateGroups', 'candidateRole'] as $pool) {
			if (self::namesNobody(value: ($config[$pool] ?? null)) === false) {
				return $config;
			}
		}

		$config['assignee'] = $config['routingFallback'];

		return $config;
	}//end fallbackForAnEmptyAssignee()

	/**
	 * Whether a performer value names nobody.
	 *
	 * @param mixed $value A string, a list or a `{type, id}` map.
	 *
	 * @return bool
	 */
	private static function namesNobody(mixed $value): bool {
		return PrincipalReference::listFrom(value: $value) === [];
	}//end namesNobody()

	/**
	 * Whether a configured value carries a `{{ … }}` placeholder anywhere.
	 *
	 * @param mixed $value A string, a list or a `{type, id}` map.
	 *
	 * @return bool
	 */
	private static function hasPlaceholder(mixed $value): bool {
		if (is_string($value) === true) {
			return str_contains($value, '{{');
		}

		if (is_array($value) === false) {
			return false;
		}

		foreach ($value as $part) {
			if (self::hasPlaceholder(value: $part) === true) {
				return true;
			}
		}

		return false;
	}//end hasPlaceholder()

	/**
	 * A resolved value with the entries that came out empty left out of a list.
	 *
	 * A list of candidates where one field was empty keeps the others; a list
	 * entry that is empty would otherwise read as a performer nobody is.
	 *
	 * @param mixed $value The resolved value.
	 *
	 * @return mixed
	 */
	private static function withoutBlanks(mixed $value): mixed {
		// A placeholder that is the whole value keeps the resolved type, so a
		// field the item lacks comes back null; the performer keys hold text.
		if ($value === null) {
			return '';
		}

		if (is_array($value) === false || array_is_list($value) === false) {
			return $value;
		}

		return array_values(
			array_filter(
				$value,
				static fn (mixed $entry): bool => self::isPresent(entry: $entry)
			)
		);
	}//end withoutBlanks()

	/**
	 * Whether a list entry holds something: not null, not an empty string, not an empty list.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return bool True when it is kept.
	 */
	private static function isPresent(mixed $entry): bool {
		return $entry !== null && $entry !== '' && $entry !== [];
	}//end isPresent()

	/**
	 * The first item's record.
	 *
	 * @param array<int, mixed> $items The items.
	 *
	 * @return array<string, mixed>
	 */
	private static function representativeJson(array $items): array {
		foreach ($items as $item) {
			if (is_array($item) === true) {
				return (array)($item[FlowItems::JSON] ?? []);
			}
		}

		return [];
	}//end representativeJson()
}//end class
