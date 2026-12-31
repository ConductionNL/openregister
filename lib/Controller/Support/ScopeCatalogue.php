<?php

/**
 * OpenRegister Scope Catalogue
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * The registers and schemas the scopes endpoint reports on.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */
final class ScopeCatalogue {
	/**
	 * Name the lookups.
	 *
	 * @param RegisterMapperInterface $registerMapper Register lookup.
	 * @param SchemaMapperInterface   $schemaMapper   Schema lookup.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * The registers and schemas the two filters narrow the report to.
	 *
	 * @param array{register: ?string, schema: ?string} $filters The register and schema filters (id|uuid|slug).
	 *
	 * @return array{registers: Register[], schemas: Schema[]} What the filters resolved to.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function resolve(array $filters): array {
		$registers = $this->registers(filter: $filters['register']);
		$within = $this->narrowedTo(filter: $filters['register'], registers: $registers);

		return ['registers' => $registers, 'schemas' => $this->schemas(filter: $filters['schema'], within: $within)];
	}//end resolve()

	/**
	 * Resolve the registers in scope for the response.
	 *
	 * SECURITY: the multitenancy filter stays on, so the discovery endpoint
	 * cannot enumerate registers across tenants; only RBAC is bypassed because
	 * the body computes the per-caller permission verdict downstream.
	 *
	 * @param string|null $filter Optional register filter (id|uuid|slug).
	 *
	 * @return Register[] Registers that should be reported on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	public function registers(?string $filter): array {
		if ($this->isFilter(filter: $filter) === true) {
			return $this->orNothing(read: fn (): array => [$this->registerMapper->find($filter, _rbac: false)]);
		}

		return $this->orNothing(read: fn (): array => $this->registerMapper->findAll());
	}//end registers()

	/**
	 * Resolve the schemas in scope for the response.
	 *
	 * SECURITY: see registers() — multitenancy stays on.
	 *
	 * @param string|null   $filter Optional schema filter (id|uuid|slug).
	 * @param Register|null $within The register a register filter narrowed to; a slug is looked up inside it first.
	 *
	 * @return Schema[] Schemas that should be reported on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function schemas(?string $filter, ?Register $within = null): array {
		if ($this->isFilter(filter: $filter) === true) {
			return $this->orNothing(
				read: fn (): array => [(new SchemaRefInRegister(schemas: $this->schemaMapper))->find(schemaRef: $filter, register: $within, _rbac: false)]
			);
		}

		return $this->orNothing(read: fn (): array => $this->schemaMapper->findAll(_rbac: false));
	}//end schemas()

	/**
	 * The one register a register filter narrowed the scopes to, or null.
	 *
	 * @param string|null $filter    The register filter.
	 * @param array       $registers What the filter resolved to.
	 *
	 * @return Register|null The register, or null without a filter.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function narrowedTo(string|null $filter, array $registers): Register|null {
		if (count($registers) !== 1) {
			return null;
		}

		$only = reset($registers);
		if ($this->isFilter(filter: $filter) === true && $only instanceof Register) {
			return $only;
		}

		return null;
	}//end narrowedTo()

	/**
	 * One schema by id, uuid or slug, or null when there is none.
	 *
	 * Stays global: the matrix preview route names only the schema and the user.
	 *
	 * @param string $id The schema (id|uuid|slug).
	 *
	 * @return Schema|null The schema, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-30-rbac-department-role-matrix/tasks.md
	 */
	public function schema(string $id): ?Schema {
		try {
			return $this->schemaMapper->find($id);
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return null;
		}
	}//end schema()

	/**
	 * Whether a narrowing filter was given.
	 *
	 * @param string|null $filter The filter.
	 *
	 * @return bool True for a non-empty filter.
	 */
	private function isFilter(?string $filter): bool {
		return $filter !== null && $filter !== '';
	}//end isFilter()

	/**
	 * Run a lookup, answering nothing when it fails.
	 *
	 * @param Closure(): array<int, mixed> $read The lookup.
	 *
	 * @return array<int, mixed> What it found, or an empty list.
	 */
	private function orNothing(Closure $read): array {
		try {
			return $read();
		} catch (\Throwable $e) {
			return [];
		}
	}//end orNothing()
}//end class
