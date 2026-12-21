<?php

/**
 * OpenRegister permissions deny preview
 *
 * The deny rules of the registers and schemas a preview covers, flattened into
 * one report entry per verb and principal, as `denyPreview` answers them.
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
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * What deny enforcement would refuse, read from the rules as written.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class PermissionsDenyPreview {
	/**
	 * The keys an object deny entry may name its principal under, by precedence.
	 *
	 * @var array<int, string>
	 */
	private const PRINCIPAL_KEYS = ['principal', 'group', 'role', 'user'];

	/**
	 * Constructor.
	 *
	 * @param PermissionsAuditRules $rules The catalogue, deny resolver and report scope.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PermissionsAuditRules $rules,
	) {
	}//end __construct()

	/**
	 * The deny rules of the registers, then of the schemas, a preview covers.
	 *
	 * @param string|null $register Optional register filter (id|uuid|slug).
	 * @param string|null $schema   Optional schema filter (id|uuid|slug).
	 *
	 * @return array<int, array<string, mixed>> The report entries.
	 */
	public function rules(?string $register, ?string $schema): array {
		$registers = $this->rules->scope->registers(filter: $register);
		return array_merge(
			$this->rulesOf(entities: $registers, level: 'register'),
			$this->rulesOf(
				entities: $this->schemas(register: $register, schema: $schema, registers: $registers),
				level: 'schema'
			)
		);
	}//end rules()

	/**
	 * The schemas a report covers, a schema slug looked up inside the one register the register filter narrowed to.
	 *
	 * @param string|null $register  The register filter.
	 * @param string|null $schema    The schema filter.
	 * @param array       $registers What the register filter resolved to.
	 *
	 * @return array The schemas the report covers.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function schemas(?string $register, ?string $schema, array $registers): array {
		return $this->rules->scope->schemas(filter: $schema, within: $this->narrowedTo(filter: $register, registers: $registers));
	}//end schemas()

	/**
	 * The one register a register filter narrowed the report to, or null.
	 *
	 * @param string|null $filter    The register filter.
	 * @param array       $registers What the filter resolved to.
	 *
	 * @return Register|null The register a schema slug is looked up inside, or null without a filter.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function narrowedTo(?string $filter, array $registers): ?Register {
		if ($filter === null || $filter === '' || count($registers) !== 1) {
			return null;
		}

		$only = reset($registers);
		if (($only instanceof Register) === false) {
			return null;
		}

		return $only;
	}//end narrowedTo()

	/**
	 * Flatten the deny rules of registers or schemas into report entries.
	 *
	 * @param array<int, Register|Schema> $entities The registers or schemas.
	 * @param string                                             $level    Where their blocks live.
	 *
	 * @return array<int, array<string, mixed>> One entry per verb and principal, in entity order.
	 */
	private function rulesOf(array $entities, string $level): array {
		$rules = [];
		foreach ($entities as $entity) {
			$rules = array_merge(
				$rules,
				$this->rulesIn(
					authorization: $entity->getAuthorization(),
					origin: ['level' => $level, 'subject' => (string)($entity->getSlug() ?? $entity->getTitle() ?? '')]
				)
			);
		}

		return $rules;
	}//end rulesOf()

	/**
	 * Flatten one block's deny rules into report entries.
	 *
	 * @param array|null                             $authorization The block as written.
	 * @param array{level: string, subject: string} $origin        Where the block lives, and which register or schema it belongs to.
	 *
	 * @return array<int, array<string, mixed>> One entry per verb and principal.
	 */
	private function rulesIn(?array $authorization, array $origin): array {
		$entries = [];
		foreach ($this->actionRules(authorization: $authorization) as $action => $rules) {
			foreach ($rules as $rule) {
				$entries[] = $this->entry(rule: $rule, at: $origin + ['action' => $action]);
			}
		}

		return $entries;
	}//end rulesIn()

	/**
	 * The deny lists of one block, keyed by verb, skipping malformed entries.
	 *
	 * @param array|null $authorization The block as written.
	 *
	 * @return array<string, array<mixed>> Verb to its deny list.
	 */
	private function actionRules(?array $authorization): array {
		$valid = [];
		foreach ($this->rules->denyResolver->denyBlock(authorization: $authorization) as $action => $rules) {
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
			'declared' => $this->rules->catalogue->isGrantable($at['action']),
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
