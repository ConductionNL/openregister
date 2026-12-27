<?php

/**
 * The processing annotation that governs a schema, inherited from its register.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Gdpr\ProcessingAnnotationReader;

/**
 * Reads the `x-openregister-processing` annotation of a schema and its register and merges them.
 *
 * Split from ProcessingLogService, which decides what to log; this class only
 * answers which configuration applies. The schema's block wins, field by
 * field over the register's, and the attribution map merges per action.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
final class ProcessingConfigResolver {

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog Schema and register annotation readers.
	 */
	public function __construct(private readonly RegisterSchemaCatalogInterface $catalog) {
	}//end __construct()

	/**
	 * Resolve the effective processing config for a schema, inheriting
	 * the new dialect or the legacy string from schema then register.
	 *
	 * @param string|int|null $schemaId Schema identifier.
	 * @param string|int|null $registerId Register identifier.
	 *
	 * @return array<string, mixed>|null Normalised config, or null when none.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function resolve($schemaId, $registerId): ?array {
		$schemaConfig = $this->readAnnotation(loader: fn () => $this->loadSchemaConfig(schemaId: $schemaId));
		$registerConfig = $this->readAnnotation(loader: fn () => $this->loadRegisterConfig(registerId: $registerId));

		// Schema-level wins; fall back to register-level field by field.
		if ($schemaConfig === null) {
			return $registerConfig;
		}

		$effective = array_merge(($registerConfig ?? []), $schemaConfig);
		// Attribution merges per-key, schema overriding register.
		$effective['attribution'] = array_merge(($registerConfig['attribution'] ?? []), ($schemaConfig['attribution'] ?? []));

		return $effective;
	}//end resolve()

	/**
	 * Normalise an annotation block from either the new dialect or the
	 * legacy single-string key, through the reader data subject discovery uses too.
	 *
	 * @param callable $loader Returns the raw configuration array or null.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md#requirement-discovery-also-finds-records-through-schema-declared-subject-id-fields
	 */
	private function readAnnotation(callable $loader): ?array {
		return (new ProcessingAnnotationReader())->read(config: $loader());
	}//end readAnnotation()

	/**
	 * Load a schema's configuration array, RBAC/multitenancy bypassed.
	 *
	 * @param string|int|null $schemaId Schema identifier.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadSchemaConfig($schemaId): ?array {
		if ($schemaId === null || $schemaId === '' || $schemaId === 0) {
			return null;
		}

		$schema = $this->catalog->schemas()->find($schemaId, _rbac: false, _multitenancy: false);
		return $schema->getConfiguration();
	}//end loadSchemaConfig()

	/**
	 * Load a register's configuration array, RBAC/multitenancy bypassed.
	 *
	 * @param string|int|null $registerId Register identifier.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadRegisterConfig($registerId): ?array {
		if ($registerId === null || $registerId === '' || $registerId === 0) {
			return null;
		}

		$register = $this->catalog->registers()->find($registerId, _multitenancy: false);
		return $register->getConfiguration();
	}//end loadRegisterConfig()
}//end class
