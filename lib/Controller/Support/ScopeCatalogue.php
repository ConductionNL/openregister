<?php

/**
 * OpenRegister scope catalogue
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

/**
 * The registers and schemas a scope discovery reports on, narrowed by the
 * optional register and schema filters.
 *
 * SECURITY: the multitenancy filter stays on, so the discovery endpoint
 * cannot enumerate registers across tenants; only RBAC is bypassed because
 * the caller computes the per-caller permission verdict downstream.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */
final class ScopeCatalogue {
	/**
	 * Constructor.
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
	 * The registers and schemas in scope for one discovery.
	 *
	 * @param string|null $register Optional register filter (id|uuid|slug).
	 * @param string|null $schema   Optional schema filter (id|uuid|slug).
	 *
	 * @return array{registers: Register[], schemas: Schema[]} The catalogue.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function forFilters(?string $register, ?string $schema): array {
		$registers = $this->resolveRegisters(filter: $register);
		$schemas = $this->resolveSchemas(filter: $schema, within: $this->narrowedTo(filter: $register, registers: $registers));

		return ['registers' => $registers, 'schemas' => $schemas];
	}//end forFilters()

	/**
	 * Resolve the registers in scope for the response.
	 *
	 * @param string|null $filter Optional register filter (id|uuid|slug).
	 *
	 * @return Register[] Registers that should be reported on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	private function resolveRegisters(?string $filter): array {
		if ($this->isFilter(filter: $filter) === true) {
			return $this->orNothing(read: fn (): array => [$this->registerMapper->find($filter, _rbac: false)]);
		}

		return $this->orNothing(read: fn (): array => $this->registerMapper->findAll());
	}//end resolveRegisters()

	/**
	 * Resolve the schemas in scope for the response.
	 *
	 * SECURITY: see resolveRegisters() — multitenancy stays on.
	 *
	 * @param string|null   $filter Optional schema filter (id|uuid|slug).
	 * @param Register|null $within The register a register filter narrowed to; a slug is looked up inside it first.
	 *
	 * @return Schema[] Schemas that should be reported on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function resolveSchemas(?string $filter, ?Register $within = null): array {
		if ($this->isFilter(filter: $filter) === true) {
			return $this->orNothing(
				read: fn (): array => [(new SchemaRefInRegister(schemas: $this->schemaMapper))->find(schemaRef: $filter, register: $within, _rbac: false)]
			);
		}

		return $this->orNothing(read: fn (): array => $this->schemaMapper->findAll(_rbac: false));
	}//end resolveSchemas()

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
	private function narrowedTo(?string $filter, array $registers): ?Register {
		if ($this->isFilter(filter: $filter) === false || count($registers) !== 1) {
			return null;
		}

		$only = reset($registers);
		if (($only instanceof Register) === false) {
			return null;
		}

		return $only;
	}//end narrowedTo()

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
