<?php

/**
 * MatrixGroupValues
 *
 * The department values a caller holds through their Nextcloud groups: every
 * group when the source says `groups: true`, and the part after a declared
 * `groupPrefix`.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Group-derived values of a department matrix caller.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MatrixGroupValues {

	/**
	 * The caller's own values, from a group-prefix user source.
	 *
	 * `groups: true` adds every group id the caller holds, unprefixed, so
	 * `$self` on a group-id field means "a group I am in". Both may be
	 * declared; the union is used.
	 *
	 * @param array<string, mixed>|null $source The declared user source.
	 * @param string[] $userGroups The caller's Nextcloud groups.
	 *
	 * @return string[] The caller's own values, prefix stripped.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function of(?array $source, array $userGroups): array {
		$values = [];
		if (($source['groups'] ?? false) === true) {
			$values = array_map('strval', $userGroups);
		}

		$prefix = trim((string)($source['groupPrefix'] ?? ''));
		if ($prefix === '') {
			return array_values(array_unique($values));
		}

		$values = array_merge($values, $this->valuesAfterPrefix(userGroups: $userGroups, prefix: $prefix));

		return array_values(array_unique($values));
	}//end of()

	/**
	 * What follows the prefix in each of the caller's groups that carries it.
	 *
	 * @param array<int, mixed> $userGroups The caller's groups.
	 * @param string            $prefix     The non-empty prefix.
	 *
	 * @return array<int, string> The values, in group order.
	 */
	private function valuesAfterPrefix(array $userGroups, string $prefix): array {
		$values = [];
		foreach ($userGroups as $group) {
			$group = (string)$group;
			if (str_starts_with($group, $prefix) === true) {
				$value = substr($group, strlen($prefix));
				if ($value !== '') {
					$values[] = $value;
				}
			}
		}

		return $values;
	}//end valuesAfterPrefix()
}//end class
