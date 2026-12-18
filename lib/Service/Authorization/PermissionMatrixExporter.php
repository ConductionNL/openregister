<?php

/**
 * OpenRegister PermissionMatrixExporter
 *
 * The full authorisation matrix: every group or user, against every register,
 * schema and action of the permission catalogue, with the rule that decided it
 * (REQ-RAH-001).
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use Generator;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ObjectPermissionsResolver;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;

/**
 * Streams the matrix rows and seals them with a count and a SHA-256.
 *
 * The block that decides a schema is the one enforcement reads: the schema's
 * own when it has one, else its register's, else none, and no block at all is
 * the open default. A deny on the verb for one of the subject's principals,
 * written on the schema or on its register, wins over a grant; a verb the
 * deciding block does not name
 * for the subject is not granted. The rows are generated, never collected, so
 * a large instance is read twice (once to seal, once to send) rather than held.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionMatrixExporter {

	/**
	 * The columns of a row, in order ({@see PermissionMatrixCsv::COLUMNS}).
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS = PermissionMatrixCsv::COLUMNS;

	public const RULE_ADMINISTRATOR = 'administrator';

	public const RULE_DEFAULT = 'default';

	public const RULE_SCHEMA = 'schema-rule';

	public const RULE_REGISTER = 'register-default';

	public const RULE_ROLE = 'role';

	public const RULE_DENY = 'deny';

	public const RULE_DENY_STAGED = 'deny-staged';

	public const RULE_OBJECT = 'object-grant';

	public const RULE_NONE = 'none';

	/**
	 * Constructor.
	 *
	 * @param PermissionCatalogueInterface $catalogue The grantable verbs, one row each.
	 * @param ObjectPermissionsResolver    $resolver  Reads the holders and the denies out of a block.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function __construct(
		private readonly PermissionCatalogueInterface $catalogue,
		private readonly ObjectPermissionsResolver $resolver = new ObjectPermissionsResolver(),
	) {
	}//end __construct()

	/**
	 * Seal the matrix: count and hash the rows, and hand back an export that streams them.
	 *
	 * @param PermissionMatrixRequest    $request    What the export covers.
	 * @param PermissionMatrixProvenance $provenance Who, when, where and how.
	 *
	 * @return PermissionMatrixExport The sealed export.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function export(PermissionMatrixRequest $request, PermissionMatrixProvenance $provenance): PermissionMatrixExport {
		$context = hash_init('sha256');
		$count = 0;
		foreach ($this->rows(request: $request) as $row) {
			hash_update($context, self::csvLine(row: $row));
			$count++;
		}

		return new PermissionMatrixExport(
			provenance: $provenance,
			seal: ['rowCount' => $count, 'sha256' => hash_final($context), 'objectGrantsListed' => ($request->objectGrants !== null)],
			rows: fn (): Generator => $this->rows(request: $request)
		);
	}//end export()

	/**
	 * Every row of the matrix, register by register, schema by schema, subject by subject.
	 *
	 * @param PermissionMatrixRequest $request What the export covers.
	 *
	 * @return Generator<int, array<string, string>> The rows, keyed by column.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function rows(PermissionMatrixRequest $request): Generator {
		foreach ($request->registers as $register) {
			foreach ($this->registerRows(request: $request, register: $register) as $row) {
				yield $row;
			}
		}

		foreach ($this->objectGrantRows(request: $request) as $row) {
			yield $row;
		}
	}//end rows()

	/**
	 * The rows of one register: schema by schema, subject by subject, verb by verb.
	 *
	 * @param PermissionMatrixRequest $request  What the export covers.
	 * @param Register                $register The register.
	 *
	 * @return Generator<int, array<string, string>> The rows, keyed by column.
	 */
	private function registerRows(PermissionMatrixRequest $request, Register $register): Generator {
		$verbs = $this->catalogue->verbs();
		foreach ($this->schemasOf(register: $register, schemas: $request->schemas) as $schema) {
			$rules = $this->decidingRules(register: $register, schema: $schema);
			$place = ['register' => (string)$register->getSlug(), 'schema' => (string)$schema->getSlug(), 'object' => ''];
			foreach ($request->subjects as $subject) {
				foreach ($verbs as $verb) {
					yield $this->row(
						subject: $subject,
						place: $place,
						verb: $verb,
						decision: $this->decide(rules: $rules, subject: $subject, verb: $verb, enforcing: $request->denyEnforcing)
					);
				}
			}
		}
	}//end registerRows()

	/**
	 * The rows of the object-level grants the request lists, after the schema rows.
	 *
	 * @param PermissionMatrixRequest $request What the export covers.
	 *
	 * @return Generator<int, array<string, string>> The rows, keyed by column; none when no grants are listed.
	 */
	private function objectGrantRows(PermissionMatrixRequest $request): Generator {
		foreach (($request->objectGrants ?? []) as $grant) {
			yield $this->objectGrantRow(grant: $grant);
		}
	}//end objectGrantRows()

	/**
	 * One row as a CSV line, newline included.
	 *
	 * Delegates to {@see PermissionMatrixCsv::line()}.
	 *
	 * @param array<string, string> $row The row, keyed by column.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function csvLine(array $row): string {
		return PermissionMatrixCsv::line(row: $row);
	}//end csvLine()

	/**
	 * The schemas the register holds, in the order given.
	 *
	 * @param Register           $register The register.
	 * @param array<int, Schema> $schemas  The schemas to consider.
	 *
	 * @return array<int, Schema> The schemas of this register.
	 */
	private function schemasOf(Register $register, array $schemas): array {
		$ids = $register->getSchemas();

		return array_values(
			array_filter(
				$schemas,
				static fn (Schema $schema): bool => in_array($schema->getId(), $ids, false) === true
			)
		);
	}//end schemasOf()

	/**
	 * The grants and denies of the block that decides this schema, or null when no block does.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array{grants: array<int, array<string, mixed>>, denied: array<int, array<string, mixed>>}|null The rules.
	 */
	private function decidingRules(Register $register, Schema $schema): ?array {
		$level = $this->decidingLevel(register: $register, schema: $schema);
		if ($level === null) {
			return null;
		}

		$block = $schema->getAuthorization();
		if ($level === 'register') {
			$block = $register->getAuthorization();
		}

		$roles = $this->roleDefinitionsOf(register: $register);
		$set   = $this->resolver->holders(blocks: [$level => $block], roleDefinitions: $roles);

		// A deny is not overridden by a broader grant, so the register's denies
		// reach a schema that writes its own block, and both are read.
		$denies = $this->resolver->holders(
			blocks: ['schema' => $schema->getAuthorization(), 'register' => $register->getAuthorization()],
			roleDefinitions: $roles
		);

		return ['grants' => self::grantsOf(holders: $set['holders']), 'denied' => $denies['denied']];
	}//end decidingRules()

	/**
	 * Every rule the holders carry, in holder order.
	 *
	 * @param array<int|string, mixed> $holders The holders of the deciding block.
	 *
	 * @return array<int, array<string, mixed>> The rules.
	 */
	private static function grantsOf(array $holders): array {
		$grants = [];
		foreach ($holders as $holder) {
			$rules = ($holder['rules'] ?? []);
			if (is_array($rules) === true) {
				$grants = [...$grants, ...$rules];
			}
		}

		return $grants;
	}//end grantsOf()

	/**
	 * Which block decides: the schema's own, else the register's, else none.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return string|null `schema`, `register`, or null for the open default.
	 */
	private function decidingLevel(Register $register, Schema $schema): ?string {
		if ($this->isConfigured(block: $schema->getAuthorization()) === true) {
			return 'schema';
		}

		if ($this->isConfigured(block: $register->getAuthorization()) === true) {
			return 'register';
		}

		return null;
	}//end decidingLevel()

	/**
	 * Whether a block is written at all.
	 *
	 * @param mixed $block The block.
	 *
	 * @return bool True for a non-empty array.
	 */
	private function isConfigured(mixed $block): bool {
		return is_array($block) === true && $block !== [];
	}//end isConfigured()

	/**
	 * The role definitions a register declares.
	 *
	 * @param Register $register The register.
	 *
	 * @return mixed The definitions, or null.
	 */
	private function roleDefinitionsOf(Register $register): mixed {
		$configuration = $register->getConfiguration();

		return ($configuration['roles'] ?? null);
	}//end roleDefinitionsOf()

	/**
	 * Whether the subject holds the verb, and the rule that says so.
	 *
	 * @param array|null              $rules     The deciding block's grants and denies, or null.
	 * @param PermissionMatrixSubject $subject   The subject.
	 * @param string                  $verb      The verb.
	 * @param bool                    $enforcing Whether a deny bites now.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 */
	private function decide(?array $rules, PermissionMatrixSubject $subject, string $verb, bool $enforcing): array {
		if ($subject->isAdministrator() === true) {
			return $this->decision(granted: true, rule: self::RULE_ADMINISTRATOR);
		}

		if ($rules === null) {
			return $this->decision(granted: true, rule: self::RULE_DEFAULT);
		}

		return $this->ruleDecision(rules: $rules, subject: $subject, verb: $verb, enforcing: $enforcing);
	}//end decide()

	/**
	 * The decision a deciding block writes: a deny on the verb wins over a grant
	 * (staged while deny enforcement is off), else the grant, else none.
	 *
	 * @param array                   $rules     The deciding block's grants and denies.
	 * @param PermissionMatrixSubject $subject   The subject.
	 * @param string                  $verb      The verb.
	 * @param bool                    $enforcing Whether a deny bites now.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 */
	private function ruleDecision(array $rules, PermissionMatrixSubject $subject, string $verb, bool $enforcing): array {
		$principals = $subject->principals();
		$grant = $this->firstFor(rules: $rules['grants'], principals: $principals, verb: $verb);
		$deny = $this->firstFor(rules: $rules['denied'], principals: $principals, verb: $verb);

		if ($deny === null) {
			return $this->grantDecision(grant: $grant);
		}

		if ($enforcing === true) {
			return $this->decision(granted: false, rule: self::RULE_DENY, from: $deny);
		}

		return $this->decision(granted: ($grant !== null), rule: self::RULE_DENY_STAGED, from: $deny);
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

		return $this->decision(granted: true, rule: $this->grantRule(grant: $grant), from: $grant);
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
	 * The first rule on this verb that names one of the principals.
	 *
	 * @param array<int, array<string, mixed>> $rules      The rules.
	 * @param array<int, string>               $principals The subject's principal names.
	 * @param string                           $verb       The verb.
	 *
	 * @return array<string, mixed>|null The rule, or null.
	 */
	private function firstFor(array $rules, array $principals, string $verb): ?array {
		foreach ($rules as $rule) {
			if (($rule['action'] ?? null) === $verb && in_array($rule['principal'] ?? null, $principals, true) === true) {
				return $rule;
			}
		}

		return null;
	}//end firstFor()

	/**
	 * A decision, with the level, role and condition of the rule behind it.
	 *
	 * @param bool                      $granted Whether the verb is held.
	 * @param string                    $rule    The rule label.
	 * @param array<string, mixed>|null $from    The rule as resolved, or null for a decision no rule wrote.
	 *
	 * @return array{granted: bool, rule: string, level: string, role: string, conditional: bool} The decision.
	 */
	private function decision(bool $granted, string $rule, ?array $from = null): array {
		return [
			'granted' => $granted,
			'rule' => $rule,
			'level' => (string)($from['level'] ?? ''),
			'role' => (string)($from['role'] ?? ''),
			'conditional' => (($from['conditional'] ?? false) === true),
		];
	}//end decision()

	/**
	 * One matrix row.
	 *
	 * @param PermissionMatrixSubject                            $subject  The subject.
	 * @param array{register: string, schema: string, object: string} $place    Where.
	 * @param string                                             $verb     The verb.
	 * @param array<string, mixed>                               $decision The decision.
	 *
	 * @return array<string, string> The row, keyed by column.
	 */
	private function row(PermissionMatrixSubject $subject, array $place, string $verb, array $decision): array {
		return [
			'subjectType' => $subject->type,
			'subject' => $subject->id,
			'groups' => implode('|', $subject->groups),
			'register' => $place['register'],
			'schema' => $place['schema'],
			'object' => $place['object'],
			'action' => $verb,
			'granted' => $this->flag(value: $decision['granted']),
			'rule' => $decision['rule'],
			'level' => $decision['level'],
			'role' => $decision['role'],
			'conditional' => $this->flag(value: $decision['conditional']),
		];
	}//end row()

	/**
	 * One per-object grant as its own row.
	 *
	 * @param array<string, mixed> $grant The grant: register, schema, object, principal, principalType, action, rule.
	 *
	 * @return array<string, string> The row, keyed by column.
	 */
	private function objectGrantRow(array $grant): array {
		return [
			'subjectType' => (string)($grant['principalType'] ?? PermissionMatrixSubject::TYPE_GROUP),
			'subject' => (string)($grant['principal'] ?? ''),
			'groups' => '',
			'register' => (string)($grant['register'] ?? ''),
			'schema' => (string)($grant['schema'] ?? ''),
			'object' => (string)($grant['object'] ?? ''),
			'action' => (string)($grant['action'] ?? ''),
			'granted' => 'true',
			'rule' => (string)($grant['rule'] ?? self::RULE_OBJECT),
			'level' => 'object',
			'role' => '',
			'conditional' => 'false',
		];
	}//end objectGrantRow()

	/**
	 * A boolean as the matrix writes it.
	 *
	 * @param bool $value The value.
	 *
	 * @return string `true` or `false`.
	 */
	private function flag(bool $value): string {
		if ($value === true) {
			return 'true';
		}

		return 'false';
	}//end flag()
}//end class
