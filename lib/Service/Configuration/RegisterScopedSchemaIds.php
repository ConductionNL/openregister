<?php

/**
 * RegisterScopedSchemaIds: the schema ids each declared schema slug may resolve to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\RegisterMapperInterface;

/**
 * Per schema slug, the union of the schema ids already attached (pre-import)
 * to the register(s) an import declares that slug for.
 *
 * PER-REGISTER SLUG-UNIQUENESS (openspec/changes/per-register-schema-slug-uniqueness).
 * Reads the RAW `components.registers.*.schemas` slug lists, so it must run
 * before the schema import pass mutates anything: that pass later replaces
 * those slug lists with resolved numeric ids. For every register a slug is
 * declared under, the register's CURRENT `Register::getSchemas()` id list
 * contributes to that slug's candidate set; a register that does not exist
 * yet contributes an empty set. A slug declared by more than one register in
 * the import unions all of their existing ids, so a schema shared across
 * registers still resolves for either of them.
 *
 * A schema slug that no register in the import declares is absent from the
 * result; `ImportHandler::importSchema()` treats a missing key the same as
 * `null` and falls back to its application-scoped or global resolution.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class RegisterScopedSchemaIds {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Finds each declared register's current schema ids.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper
	) {
	}//end __construct()

	/**
	 * The candidate schema ids of every schema slug the payload's registers declare.
	 *
	 * @param array $data The full configuration payload, pre-mutation.
	 *
	 * @return array<string, int[]> Lower-cased schema slug => candidate schema ids.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function of(array $data): array {
		$registers = ($data['components']['registers'] ?? null);
		if (is_array($registers) === false) {
			return [];
		}

		// Lower(schemaSlug) => [lower(registerSlug), ...] this import's registers
		// declare wanting that slug.
		$registersForSlug = $this->registersPerSchemaSlug(registers: $registers);
		if ($registersForSlug === []) {
			return [];
		}

		return $this->candidateSchemaIdsPerSlug(registersForSlug: $registersForSlug);
	}//end of()

	/**
	 * The candidate schema ids of every declared schema slug.
	 *
	 * @param array<string, string[]> $registersForSlug Lower(schemaSlug) => [lower(registerSlug), ...].
	 *
	 * @return array<string, int[]> Lower-cased schema slug => candidate schema ids.
	 */
	private function candidateSchemaIdsPerSlug(array $registersForSlug): array {
		// Lower(registerSlug) => its pre-import schema id list, fetched once per
		// register in the order the slugs first reference it.
		$regSchemaIds = $this->currentSchemaIdsPerRegister(registersForSlug: $registersForSlug);
		$result = [];
		foreach ($registersForSlug as $schemaSlugLower => $registerSlugs) {
			$result[$schemaSlugLower] = $this->candidateSchemaIds(registerSlugs: $registerSlugs, regSchemaIds: $regSchemaIds);
		}

		return $result;
	}//end candidateSchemaIdsPerSlug()

	/**
	 * The lower-cased register slugs that declare each lower-cased schema slug.
	 *
	 * @param array $registers The raw `components.registers` map, register slug => register data.
	 *
	 * @return array<string, string[]> Lower(schemaSlug) => [lower(registerSlug), ...].
	 */
	private function registersPerSchemaSlug(array $registers): array {
		$registersForSlug = [];
		foreach ($registers as $registerSlug => $registerData) {
			$registerSlugLower = strtolower((string)$registerSlug);
			foreach ($this->declaredSchemaSlugs(registerData: $registerData) as $schemaSlug) {
				$registersForSlug[strtolower($schemaSlug)][] = $registerSlugLower;
			}
		}

		return $registersForSlug;
	}//end registersPerSchemaSlug()

	/**
	 * The non-empty string schema slugs one raw register declares.
	 *
	 * @param mixed $registerData The raw register data.
	 *
	 * @return string[] The declared slugs, in order.
	 */
	private function declaredSchemaSlugs(mixed $registerData): array {
		if (is_array($registerData) === false) {
			return [];
		}

		$schemaSlugs = ($registerData['schemas'] ?? null);
		if (is_array($schemaSlugs) === false) {
			return [];
		}

		return $this->usableSchemaSlugs(schemaSlugs: $schemaSlugs);
	}//end declaredSchemaSlugs()

	/**
	 * The entries of a raw schema slug list that are non-empty strings.
	 *
	 * @param array $schemaSlugs The raw `schemas` list of a register.
	 *
	 * @return string[] The usable slugs, in order.
	 */
	private function usableSchemaSlugs(array $schemaSlugs): array {
		$usable = [];
		foreach ($schemaSlugs as $schemaSlug) {
			if (is_string($schemaSlug) === true && $schemaSlug !== '') {
				$usable[] = $schemaSlug;
			}
		}

		return $usable;
	}//end usableSchemaSlugs()

	/**
	 * The pre-import schema id list of every register the slugs reference,
	 * looked up once each, in the order the slugs first reference them.
	 *
	 * @param array<string, string[]> $registersForSlug Lower(schemaSlug) => [lower(registerSlug), ...].
	 *
	 * @return array<string, array> Lower(registerSlug) => its current schema id list.
	 */
	private function currentSchemaIdsPerRegister(array $registersForSlug): array {
		$regSchemaIds = [];
		foreach (array_unique(array_merge(...array_values($registersForSlug))) as $registerSlugLower) {
			$regSchemaIds[$registerSlugLower] = $this->currentSchemaIdsOf(registerSlugLower: $registerSlugLower);
		}

		return $regSchemaIds;
	}//end currentSchemaIdsPerRegister()

	/**
	 * The schema id list a register has before this import, or none when it does not exist yet.
	 *
	 * @param string $registerSlugLower The lower-cased register slug.
	 *
	 * @return array The register's current schema ids.
	 */
	private function currentSchemaIdsOf(string $registerSlugLower): array {
		try {
			// CRITICAL: disable RBAC and multitenancy, mirroring ImportHandler::importRegister()'s
			// own lookup — this precompute must see a register that exists
			// regardless of the importing context's current tenant/permissions, or a
			// real register would be misread as "doesn't exist yet" and this slug
			// would wrongly fork a duplicate schema instead of resolving to the
			// existing one.
			$existingRegister = $this->registerMapper->find(
				id: $registerSlugLower,
				_rbac: false,
				_multitenancy: false
			);
			return $existingRegister->getSchemas();
		} catch (\Throwable $ignore) {
			// Register does not exist yet (fresh import) — nothing to scope against.
			return [];
		}
	}//end currentSchemaIdsOf()

	/**
	 * The numeric schema ids a slug may resolve to: the union of its registers' current ids.
	 *
	 * @param string[]             $registerSlugs Lower-cased slugs of the registers declaring the schema slug.
	 * @param array<string, array> $regSchemaIds  Lower(registerSlug) => its current schema id list.
	 *
	 * @return int[] The distinct candidate ids, in order.
	 */
	private function candidateSchemaIds(array $registerSlugs, array $regSchemaIds): array {
		$ids = [];
		foreach (array_unique($registerSlugs) as $registerSlugLower) {
			foreach ($regSchemaIds[$registerSlugLower] as $candidateId) {
				if (is_numeric($candidateId) === true) {
					$ids[] = (int)$candidateId;
				}
			}
		}

		return array_values(array_unique($ids));
	}//end candidateSchemaIds()
}//end class
