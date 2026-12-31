<?php

/**
 * Where a mock (demo) configuration lands when its registers already exist.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * A configuration marked `x-openregister.type: mock` carries demo objects for
 * registers an app already installed. It is imported under its own app id
 * (`<app>.demo`) so its version gate stays apart from the app's own
 * configuration, and that app id owns no schema: resolving its schemas by
 * application created a copy of every schema, linked into the real register,
 * and the demo objects landed in copies the app never reads.
 *
 * When every register the mock names already exists, its schemas are found
 * among those registers' own schemas by slug. Nothing is created and nothing
 * is updated; a slug the registers do not hold is reported, not created.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class MockImportTarget
{

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Finds the target registers by slug.
	 * @param SchemaMapperInterface   $schemaMapper   Finds a slug among a register's schema ids.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * The existing registers and their schemas a mock configuration fills, or null when it is not one.
	 *
	 * Null when the configuration is not `type: mock`, names no register, or
	 * names a register that does not exist yet: such an import creates its own
	 * register and schemas as before.
	 *
	 * @param array<string, mixed> $data The configuration payload.
	 *
	 * @return array{registers: array<string, Register>, schemas: array<string, Schema>, missing: list<string>}|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function resolve(array $data): array|null {
		if (($data['x-openregister']['type'] ?? null) !== 'mock') {
			return null;
		}

		$registers = $this->existingRegisters(data: $data);
		if ($registers === null) {
			return null;
		}

		return ['registers' => $registers] + $this->resolveSchemas(data: $data, registers: $registers);
	}//end resolve()

	/**
	 * The schemas the configuration names that the registers hold, and the slugs they do not.
	 *
	 * @param array $data      The configuration.
	 * @param array $registers The existing registers.
	 *
	 * @return array{schemas: array, missing: list<string>} The schemas by slug, and the missing slugs.
	 */
	private function resolveSchemas(array $data, array $registers): array {
		$schemas = [];
		$missing = [];
		foreach ($this->schemaSlugs(data: $data) as $slug) {
			$schema = $this->schemaInRegisters(slug: $slug, registers: $registers);
			if ($schema === null) {
				$missing[] = $slug;
				continue;
			}

			$schemas[$slug] = $schema;
		}

		return ['schemas' => $schemas, 'missing' => $missing];
	}//end resolveSchemas()

	/**
	 * The configuration without the objects of schemas the registers do not hold, and how many were left out.
	 *
	 * Such an object would otherwise fall back to a global slug lookup and land
	 * in a same-slug schema of another app.
	 *
	 * @param array<string, mixed> $data    The configuration payload.
	 * @param list<string>         $missing The schema slugs the registers do not hold.
	 *
	 * @return array{data: array<string, mixed>, removed: int}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function withoutObjectsOf(array $data, array $missing): array {
		$removed = 0;
		if ($missing === []) {
			return ['data' => $data, 'removed' => 0];
		}

		$missingLower = array_map('strtolower', $missing);
		if (is_array($data['components']['objects'] ?? null) === true) {
			$kept = $this->keptObjects(bucket: $data['components']['objects'], missingLower: $missingLower);
			$data['components']['objects'] = $kept['objects'];
			$removed += $kept['removed'];
		}

		if (is_array($data['objects'] ?? null) === true) {
			$kept = $this->keptObjects(bucket: $data['objects'], missingLower: $missingLower);
			$data['objects'] = $kept['objects'];
			$removed += $kept['removed'];
		}

		return ['data' => $data, 'removed' => $removed];
	}//end withoutObjectsOf()

	/**
	 * One object bucket without the objects of the lacking slugs.
	 *
	 * @param array        $bucket       The objects, a list or keyed.
	 * @param list<string> $missingLower The lacking schema slugs, lower-cased.
	 *
	 * @return array{objects: array, removed: int}
	 */
	private function keptObjects(array $bucket, array $missingLower): array {
		$kept = [];
		$removed = 0;
		foreach ($bucket as $key => $object) {
			if (in_array(strtolower($this->objectSchema(object: $object)), $missingLower, true) === true) {
				$removed++;
				continue;
			}

			$kept[$key] = $object;
		}

		if (array_is_list($bucket) === true) {
			$kept = array_values($kept);
		}

		return ['objects' => $kept, 'removed' => $removed];
	}//end keptObjects()

	/**
	 * The schema slug an object's `@self` names; empty when it names none.
	 *
	 * @param mixed $object The listed object.
	 *
	 * @return string
	 */
	private function objectSchema(mixed $object): string {
		if (is_array($object) === false || is_string($object['@self']['schema'] ?? null) === false) {
			return '';
		}

		return $object['@self']['schema'];
	}//end objectSchema()

	/**
	 * A component's slug: its `slug` field, else its key.
	 *
	 * @param mixed      $component The component data.
	 * @param int|string $key       Its key in the components map.
	 *
	 * @return string
	 */
	private function componentSlug(mixed $component, int|string $key): string {
		if (is_array($component) === true && isset($component['slug']) === true) {
			return (string)$component['slug'];
		}

		return (string)$key;
	}//end componentSlug()

	/**
	 * Every register the configuration names, found by slug; null when there is none or one is missing.
	 *
	 * @param array<string, mixed> $data The configuration payload.
	 *
	 * @return array<string, Register>|null Lower-cased slug => register.
	 */
	private function existingRegisters(array $data): array|null {
		$declared = ($data['components']['registers'] ?? null);
		if (is_array($declared) === false || $declared === []) {
			return null;
		}

		$registers = [];
		foreach ($declared as $key => $registerData) {
			$slug = strtolower($this->componentSlug(component: $registerData, key: $key));
			try {
				$registers[$slug] = $this->registerMapper->find(id: $slug, _rbac: false, _multitenancy: false);
			} catch (\Throwable $e) {
				return null;
			}
		}

		return $registers;
	}//end existingRegisters()

	/**
	 * The schema slugs the configuration ships, by `slug` or else by component key.
	 *
	 * @param array<string, mixed> $data The configuration payload.
	 *
	 * @return list<string>
	 */
	private function schemaSlugs(array $data): array {
		$schemas = ($data['components']['schemas'] ?? null);
		if (is_array($schemas) === false) {
			return [];
		}

		$slugs = [];
		foreach ($schemas as $key => $schemaData) {
			$slug = $this->componentSlug(component: $schemaData, key: $key);
			if ($slug !== '') {
				$slugs[] = $slug;
			}
		}

		return $slugs;
	}//end schemaSlugs()

	/**
	 * The first register's own schema carrying this slug.
	 *
	 * @param string                  $slug      The schema slug.
	 * @param array<string, Register> $registers The target registers.
	 *
	 * @return Schema|null
	 */
	private function schemaInRegisters(string $slug, array $registers): ?Schema {
		foreach ($registers as $register) {
			$ids = array_values(array_filter(array_map('intval', $register->getSchemas())));
			if ($ids === []) {
				continue;
			}

			$schema = $this->schemaMapper->findBySlugInIds(slug: $slug, schemaIds: $ids);
			if ($schema !== null) {
				return $schema;
			}
		}

		return null;
	}//end schemaInRegisters()
}//end class
