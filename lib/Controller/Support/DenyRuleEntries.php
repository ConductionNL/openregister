<?php

/**
 * OpenRegister deny rule entries
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Rbac\DenyResolverInterface;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;

/**
 * Flattens one authorization block's deny rules into the entries of the
 * permissions audit's deny preview: one entry per verb and principal, with
 * where the block lives, the principal, whether the rule is conditional, its
 * match clause and whether the verb is a declared (grantable) one.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class DenyRuleEntries {

	/**
	 * The keys an object entry may name its principal under, in precedence order.
	 *
	 * @var string[]
	 */
	private const PRINCIPAL_KEYS = ['principal', 'group', 'role', 'user'];

	/**
	 * Reads deny blocks with the deny grammar's one reader and the grantable set.
	 *
	 * @param DenyResolverInterface        $denyResolver The one reader of the deny grammar.
	 * @param PermissionCatalogueInterface $catalogue    The grantable set, for the declared/undeclared split.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		private readonly DenyResolverInterface $denyResolver,
		private readonly PermissionCatalogueInterface $catalogue,
	) {
	}//end __construct()

	/**
	 * Flatten one block's deny rules into report entries.
	 *
	 * @param array|null                             $authorization The block as written.
	 * @param array{level: string, subject: string} $origin        Where the block lives, and which register or schema it belongs to.
	 *
	 * @return array<int, array<string, mixed>> One entry per verb and principal.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function of(?array $authorization, array $origin): array {
		$entries = [];
		foreach ($this->actionRules(authorization: $authorization) as $action => $rules) {
			foreach ($rules as $rule) {
				$entries[] = $this->entry(rule: $rule, at: $origin + ['action' => $action]);
			}
		}

		return $entries;
	}//end of()

	/**
	 * The deny lists of one block, keyed by verb, skipping malformed entries.
	 *
	 * @param array|null $authorization The block as written.
	 *
	 * @return array<string, array<mixed>> Verb to its deny list.
	 */
	private function actionRules(?array $authorization): array {
		$valid = [];
		foreach ($this->denyResolver->denyBlock(authorization: $authorization) as $action => $rules) {
			if (is_string($action) === true && is_array($rules) === true) {
				$valid[$action] = $rules;
			}
		}

		return $valid;
	}//end actionRules()

	/**
	 * One report entry for one deny rule.
	 *
	 * @param mixed                                                 $rule The rule as written.
	 * @param array{level: string, subject: string, action: string} $at   Where the block lives, which register or schema it
	 *                                                                    belongs to, and the verb the rule removes.
	 *
	 * @return array<string, mixed> The entry: the place first, then what the rule says.
	 */
	private function entry(mixed $rule, array $at): array {
		return $at + [
			'principal' => $this->principalOf(rule: $rule),
			'conditional' => (is_array($rule) === true && isset($rule['match']) === true),
			'match' => $this->matchOf(rule: $rule),
			'declared' => $this->catalogue->isGrantable($at['action']),
		];
	}//end entry()

	/**
	 * The `match` clause of one deny entry, or null when it has none.
	 *
	 * Reported rather than summarised: "some rows" is a different promise from
	 * "every row", and the difference is invisible in a count.
	 *
	 * @param mixed $rule The entry as written.
	 *
	 * @return mixed The clause, or null.
	 */
	private function matchOf(mixed $rule): mixed {
		if (is_array($rule) === false) {
			return null;
		}

		return ($rule['match'] ?? null);
	}//end matchOf()

	/**
	 * The principal one deny entry names.
	 *
	 * @param mixed $rule The entry, a bare name or an object with a principal.
	 *
	 * @return string|null The principal, or null when the entry does not name one.
	 */
	private function principalOf(mixed $rule): ?string {
		if (is_string($rule) === true) {
			return $rule;
		}

		if (is_array($rule) === false) {
			return null;
		}

		return $this->namedPrincipal(rule: $rule);
	}//end principalOf()

	/**
	 * The first non-empty name an object entry gives, by key precedence.
	 *
	 * @param array<string, mixed> $rule The entry.
	 *
	 * @return string|null The principal, or null when it names none.
	 */
	private function namedPrincipal(array $rule): ?string {
		foreach (self::PRINCIPAL_KEYS as $key) {
			if ($this->isName(value: ($rule[$key] ?? null)) === true) {
				return $rule[$key];
			}
		}

		return null;
	}//end namedPrincipal()

	/**
	 * Whether a value is a usable principal name.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty string.
	 */
	private function isName(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isName()
}//end class
