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

	public const RULE_ADMINISTRATOR = PermissionMatrixDecider::RULE_ADMINISTRATOR;

	public const RULE_DEFAULT = PermissionMatrixDecider::RULE_DEFAULT;

	public const RULE_SCHEMA = PermissionMatrixDecider::RULE_SCHEMA;

	public const RULE_REGISTER = PermissionMatrixDecider::RULE_REGISTER;

	public const RULE_ROLE = PermissionMatrixDecider::RULE_ROLE;

	public const RULE_DENY = PermissionMatrixDecider::RULE_DENY;

	public const RULE_DENY_STAGED = PermissionMatrixDecider::RULE_DENY_STAGED;

	public const RULE_OBJECT = 'object-grant';

	public const RULE_NONE = PermissionMatrixDecider::RULE_NONE;

	/**
	 * Reads the holders and the denies out of a block. Stateless, so this class builds it itself.
	 *
	 * @var ObjectPermissionsResolver
	 */
	private readonly ObjectPermissionsResolver $resolver;

	/**
	 * Decides one verb for one subject from the deciding block. Stateless, so this class builds it itself.
	 *
	 * @var PermissionMatrixDecider
	 */
	private readonly PermissionMatrixDecider $decider;

	/**
	 * Constructor.
	 *
	 * @param PermissionCatalogueInterface $catalogue The grantable verbs, one row each.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function __construct(
		private readonly PermissionCatalogueInterface $catalogue,
	) {
		$this->decider = new PermissionMatrixDecider();
		$this->resolver = new ObjectPermissionsResolver();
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
		foreach ($this->schemasOf(register: $register, schemas: $request->schemas) as $schema) {
			$rules = $this->decidingRules(register: $register, schema: $schema);
			if ($rules !== null) {
				$rules['enforcing'] = $request->denyEnforcing;
			}

			$place = ['register' => (string)$register->getSlug(), 'schema' => (string)$schema->getSlug(), 'object' => ''];
			yield from $this->schemaRows(request: $request, scope: ['place' => $place, 'rules' => $rules]);
		}
	}//end registerRows()

	/**
	 * The rows of one schema: subject by subject, verb by verb.
	 *
	 * @param PermissionMatrixRequest                                 $request What the export covers.
	 * @param array{place: array<string, string>, rules: array|null} $scope   Where the rows apply and the rules that decide them.
	 *
	 * @return Generator<int, array<string, string>> The rows, keyed by column.
	 */
	private function schemaRows(PermissionMatrixRequest $request, array $scope): Generator {
		$verbs = $this->catalogue->verbs();
		foreach ($request->subjects as $subject) {
			$ask = ['administrator' => $subject->isAdministrator(), 'principals' => $subject->principals()];
			foreach ($verbs as $verb) {
				$decision = $this->decider->decide(rules: $scope['rules'], ask: [...$ask, 'verb' => $verb]);
				yield $this->row(subject: $subject, cell: [...$scope['place'], 'action' => $verb, ...$decision]);
			}
		}
	}//end schemaRows()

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
		$set = $this->resolver->holders(blocks: [$level => $block], roleDefinitions: $roles);

		$grants = self::grantsOf(holders: $set['holders']);

		return ['grants' => $grants, 'denied' => $this->deniedFor(register: $register, schema: $schema)];
	}//end decidingRules()

	/**
	 * The denies that reach a schema: its own block's and its register's.
	 *
	 * A deny is not overridden by a broader grant, so the register's denies
	 * reach a schema that writes its own block, and both are read.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return array<int, array<string, mixed>> The denies.
	 */
	private function deniedFor(Register $register, Schema $schema): array {
		$denies = $this->resolver->holders(
			blocks: ['schema' => $schema->getAuthorization(), 'register' => $register->getAuthorization()],
			roleDefinitions: $this->roleDefinitionsOf(register: $register)
		);

		return $denies['denied'];
	}//end deniedFor()

	/**
	 * Every rule of every holder, in holder order.
	 *
	 * @param array<int, array<string, mixed>> $holders The holders the resolver found.
	 *
	 * @return array<int, array<string, mixed>> Their rules, one list.
	 */
	private static function grantsOf(array $holders): array {
		$grants = [];
		foreach ($holders as $holder) {
			$grants = [...$grants, ...(array) $holder['rules']];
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
	 * One matrix row.
	 *
	 * @param PermissionMatrixSubject $subject The subject.
	 * @param array<string, mixed>    $cell    Where (register, schema, object), the verb (action) and the decision.
	 *
	 * @return array<string, string> The row, keyed by column.
	 */
	private function row(PermissionMatrixSubject $subject, array $cell): array {
		return [
			'subjectType' => $subject->type,
			'subject' => $subject->id,
			'groups' => implode('|', $subject->groups),
			...$this->cellColumns(cell: $cell),
		];
	}//end row()

	/**
	 * The columns of a row that come from its cell: where, the verb and the decision.
	 *
	 * @param array<string, mixed> $cell Where (register, schema, object), the verb (action) and the decision.
	 *
	 * @return array<string, string> The columns from `register` to `conditional`.
	 */
	private function cellColumns(array $cell): array {
		return [
			'register' => $cell['register'],
			'schema' => $cell['schema'],
			'object' => $cell['object'],
			'action' => $cell['action'],
			'granted' => $this->flag(value: $cell['granted']),
			'rule' => $cell['rule'],
			'level' => $cell['level'],
			'role' => $cell['role'],
			'conditional' => $this->flag(value: $cell['conditional']),
		];
	}//end cellColumns()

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
			...self::grantPlace(grant: $grant),
			'granted' => 'true',
			'rule' => (string)($grant['rule'] ?? self::RULE_OBJECT),
			'level' => 'object',
			'role' => '',
			'conditional' => 'false',
		];
	}//end objectGrantRow()

	/**
	 * Where a per-object grant applies, and to which verb.
	 *
	 * @param array<string, mixed> $grant The grant.
	 *
	 * @return array<string, string> The `register`, `schema`, `object` and `action` columns.
	 */
	private static function grantPlace(array $grant): array {
		return [
			'register' => (string)($grant['register'] ?? ''),
			'schema' => (string)($grant['schema'] ?? ''),
			'object' => (string)($grant['object'] ?? ''),
			'action' => (string)($grant['action'] ?? ''),
		];
	}//end grantPlace()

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
