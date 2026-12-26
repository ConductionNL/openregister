<?php

/**
 * OpenRegister GraphQL Property Auth Groups
 *
 * The groups a property's authorization block names, for the schema annotation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/graphql-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;

/**
 * Reads the groups named by the read and update rules of one property's authorization block.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
final class PropertyAuthGroups {
	/**
	 * The distinct groups named by the read and update rules of one property's
	 * authorization block, in rule order.
	 *
	 * @param array<string, mixed> $authConfig The authorization block.
	 *
	 * @return array<int, string> The groups.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function of(array $authConfig): array {
		$groups = [];
		foreach (['read', 'update'] as $action) {
			foreach (($authConfig[$action] ?? []) as $rule) {
				$group = $this->ruleGroup(rule: $rule);
				if ($group !== null) {
					$groups[] = $group;
				}
			}
		}

		return array_values(array_unique(array: $groups));
	}//end of()

	/**
	 * The group a single rule names: the rule itself when it is a string, its
	 * `group` key when it is a conditional rule, null otherwise.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return mixed The group, or null.
	 */
	private function ruleGroup(mixed $rule): mixed {
		if (is_string(value: $rule) === true) {
			return $rule;
		}

		if (is_array(value: $rule) === true && isset($rule['group']) === true) {
			return $rule['group'];
		}

		return null;
	}//end ruleGroup()
}//end class
