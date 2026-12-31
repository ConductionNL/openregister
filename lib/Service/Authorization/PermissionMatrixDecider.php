<?php

/**
 * PermissionMatrixDecider: decides one verb for one subject in the permission matrix.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

/**
 * Whether a subject holds a verb, and the rule that says so.
 *
 * An administrator holds every verb; no deciding block is the open default; in a
 * deciding block a deny on the verb for one of the subject's principals wins over
 * a grant (staged while deny enforcement is off), else the grant, else none.
 * Moved unchanged out of PermissionMatrixExporter, which streams and seals the rows.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionMatrixDecider {

	public const RULE_ADMINISTRATOR = 'administrator';

	public const RULE_DEFAULT = 'default';

	public const RULE_SCHEMA = 'schema-rule';

	public const RULE_REGISTER = 'register-default';

	public const RULE_ROLE = 'role';

	public const RULE_DENY = 'deny';

	public const RULE_DENY_STAGED = 'deny-staged';

	public const RULE_NONE = 'none';

	/**
	 * Whether the subject holds the verb, and the rule that says so.
	 *
	 * @param array|null                                                         $rules The deciding block's grants and denies,
	 * {82}and `enforcing` (a deny bites now), or null.
	 * @param array{administrator: bool, principals: array<int, string>, verb: string} $ask   The subject's standing, principal names and the verb.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function decide(?array $rules, array $ask): array {
		if ($ask['administrator'] === true) {
			return $this->decision(granted: true, rule: self::RULE_ADMINISTRATOR);
		}

		if ($rules === null) {
			return $this->decision(granted: true, rule: self::RULE_DEFAULT);
		}

		return $this->ruleDecision(rules: $rules, ask: $ask);
	}//end decide()

	/**
	 * The decision a deciding block writes: a deny on the verb wins over a grant
	 * (staged while deny enforcement is off), else the grant, else none.
	 *
	 * @param array                                         $rules The deciding block's grants and denies, and `enforcing`: whether a deny bites now.
	 * @param array{principals: array<int, string>, verb: string} $ask   The subject's principal names and the verb.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 */
	private function ruleDecision(array $rules, array $ask): array {
		$grant = $this->firstFor(rules: $rules['grants'], ask: $ask);
		$deny = $this->firstFor(rules: $rules['denied'], ask: $ask);

		if ($deny === null) {
			return $this->grantDecision(grant: $grant);
		}

		if (($rules['enforcing'] ?? false) === true) {
			return $this->sourced(decision: $this->decision(granted: false, rule: self::RULE_DENY), from: $deny);
		}

		return $this->sourced(decision: $this->decision(granted: ($grant !== null), rule: self::RULE_DENY_STAGED), from: $deny);
	}//end ruleDecision()

	/**
	 * The decision when no deny applies: the grant and the rule it came through, or none.
	 *
	 * @param array<string, mixed>|null $grant The first grant on the verb for the subject, or null.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 */
	private function grantDecision(?array $grant): array {
		if ($grant === null) {
			return $this->decision(granted: false, rule: self::RULE_NONE);
		}

		return $this->sourced(decision: $this->decision(granted: true, rule: $this->grantRule(grant: $grant)), from: $grant);
	}//end grantDecision()

	/**
	 * The label of the rule a grant came through.
	 *
	 * @param array<string, mixed> $grant The grant.
	 *
	 * @return string A role, the schema's own rule, or the register's block standing in for the schema's.
	 */
	private function grantRule(array $grant): string {
		if (($grant['role'] ?? null) !== null) {
			return self::RULE_ROLE;
		}

		if ($grant['level'] === 'schema') {
			return self::RULE_SCHEMA;
		}

		return self::RULE_REGISTER;
	}//end grantRule()

	/**
	 * The first rule on the asked verb that names one of the subject's principals.
	 *
	 * @param array<int, array<string, mixed>>                     $rules The rules.
	 * @param array{principals: array<int, string>, verb: string} $ask   The subject's principal names and the verb.
	 *
	 * @return array<string, mixed>|null The rule, or null.
	 */
	private function firstFor(array $rules, array $ask): ?array {
		foreach ($rules as $rule) {
			if (($rule['action'] ?? null) === $ask['verb'] && in_array($rule['principal'] ?? null, $ask['principals'], true) === true) {
				return $rule;
			}
		}

		return null;
	}//end firstFor()

	/**
	 * A decision no rule wrote: the verdict and its label, with an empty level and role.
	 *
	 * @param bool   $granted Whether the verb is held.
	 * @param string $rule    The rule label.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 */
	private function decision(bool $granted, string $rule): array {
		return [
			'granted' => $granted,
			'rule' => $rule,
			'level' => '',
			'role' => '',
			'conditional' => false,
		];
	}//end decision()

	/**
	 * A decision with the level, role and condition of the rule behind it.
	 *
	 * @param array{granted: bool, rule: string, level: string, role: string, conditional: bool} $decision The verdict and its label.
	 * @param array<string, mixed>                                                              $from     The rule as resolved.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 */
	private function sourced(array $decision, array $from): array {
		$decision['level']       = (string)($from['level'] ?? '');
		$decision['role']        = (string)($from['role'] ?? '');
		$decision['conditional'] = (($from['conditional'] ?? false) === true);

		return $decision;
	}//end sourced()
}//end class
