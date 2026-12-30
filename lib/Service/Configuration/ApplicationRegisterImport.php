<?php

/**
 * The register an `application` configuration import creates or reconciles.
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

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableLifecycleInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use Psr\Log\LoggerInterface;

/**
 * Creates or reconciles the register of an `application` configuration import.
 *
 * Moved out of the configuration import unchanged; the import calls apply() once per app import.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ApplicationRegisterImport {

	/**
	 * Constructor.
	 *
	 * @param ApplicationRegisterStore     $store               Finds, creates and reconciles the application register.
	 * @param ConfigurationMapperInterface $configurationMapper Links the register to the configuration.
	 * @param LoggerInterface              $logger              Diagnostics.
	 */
	public function __construct(
		private readonly ApplicationRegisterStore $store,
		private readonly ConfigurationMapperInterface $configurationMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Auto-create or reconcile a Register entity for application-type imports
	 *
	 * Implements the runtime-schema-api spec contract: when an imported OAS
	 * document carries `x-openregister.type=application`, derive a Register
	 * from `x-openregister.app` (slug), `info.title` (title), and
	 * `info.description` (description), then attach every imported schema's
	 * numeric ID to the resulting Register's `schemas[]` field.
	 *
	 * Lookup is idempotent on `(slug, organisationId)` so a re-import of the
	 * same OAS updates the existing row instead of inserting a duplicate. The
	 * organisation tuple preserves the multi-tenant boundary that OR relies
	 * on everywhere else — two organisations on the same Nextcloud must be
	 * able to install the same app independently.
	 *
	 * Skipped silently when `x-openregister.type` is absent or set to
	 * anything other than `application` (e.g. `library`, the default), and
	 * when the configuration declares its own `components.registers`: those
	 * registers already hold their schemas, and a second register listing
	 * every schema would duplicate them and their magic tables.
	 * The Configuration row is also updated to reference the resulting
	 * Register ID so the (Configuration, Schemas, Register) triple stays
	 * consistent.
	 *
	 * @param AppImport                   $import The app import: the full OAS document and the app identifier.
	 * @param ImportedConfigurationUpdate $update The Configuration row already persisted and the import result,
	 *                                            whose `schemas` are the imported schemas (Schema entities or
	 *                                            stdClass with getId()); the resulting Register entity is
	 *                                            appended into its `registers`.
	 * @param ObjectTableLifecycleInterface|null $magicMapper The magic mapper that provisions each schema's table; null skips that.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function apply(AppImport $import, ImportedConfigurationUpdate $update, ?ObjectTableLifecycleInterface $magicMapper): void {
		$details = $this->applicationRegisterDetails(data: $import->data, appId: $import->appId);
		if ($details === null) {
			return;
		}

		$schemas = $update->result['schemas'];
		$configuration = $update->configuration;

		$details = $this->withImportedSchemas(details: $details, schemas: $schemas);
		$register = $this->store->findOrCreate(details: $details);

		// Surface the auto-created register in the import result so callers
		// see a complete (Configuration, Schemas, Register) triple.
		$update->result['registers'] = self::withRegister(registers: ($update->result['registers'] ?? []), register: $register);
		$this->linkConfigurationRegister(configuration: $configuration, register: $register);

		if ($magicMapper !== null) {
			$this->ensureApplicationMagicTables(pairs: self::registerSchemas(register: $register, schemas: $schemas), magicMapper: $magicMapper);
		}
	}//end apply()

	/**
	 * The application register details with the imported schemas and their saved ids.
	 *
	 * @param array<string, mixed> $details The register details.
	 * @param array                $schemas The imported schemas.
	 *
	 * @return array<string, mixed> The details.
	 */
	private function withImportedSchemas(array $details, array $schemas): array {
		$details['schemas'] = $schemas;
		$details['schemaIds'] = self::savedSchemaIds(schemas: $schemas);
		return $details;
	}//end withImportedSchemas()

	/**
	 * Keep the Configuration entity's registers[] field in sync with the application register.
	 *
	 * The triple stays consistent and a follow-up `_extend=registers` GET
	 * serializes the new ID without an extra round-trip.
	 *
	 * @param Configuration $configuration The app's configuration.
	 * @param Register      $register      The application register.
	 *
	 * @return void
	 */
	private function linkConfigurationRegister(Configuration $configuration, Register $register): void {
		$configRegisterIds = $configuration->getRegisters() ?? [];
		if (in_array($register->getId(), $configRegisterIds, true) === false) {
			$configRegisterIds[] = $register->getId();
			$configuration->setRegisters($configRegisterIds);
			$this->configurationMapper->update($configuration);
		}
	}//end linkConfigurationRegister()

	/**
	 * The slug, title and description of the register an `application` configuration declares.
	 *
	 * Null when the configuration is not of type `application`, or when it
	 * names no usable slug (which is logged).
	 *
	 * @param array  $data  The full OAS document.
	 * @param string $appId The app identifier, the fallback slug and title.
	 *
	 * @return array{slug: string, title: mixed, description: mixed}|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function applicationRegisterDetails(array $data, string $appId): ?array {
		if ($this->wantsApplicationRegister(data: $data, appId: $appId) === false) {
			return null;
		}

		$xOpenregister = $data['x-openregister'] ?? [];
		$slug = $xOpenregister['app'] ?? $appId;
		if (is_string($slug) === false || $slug === '') {
			$this->logger->warning(
				message: '[ImportHandler] Skipping auto-Register: x-openregister.app missing or empty',
				context: ['file' => __FILE__, 'line' => __LINE__, 'appId' => $appId]
			);
			return null;
		}

		return ['slug' => $slug] + self::applicationRegisterLabels(data: $data, appId: $appId);
	}//end applicationRegisterDetails()

	/**
	 * Whether a configuration asks for an application register: it is of type
	 * `application` and declares no registers of its own (which is logged).
	 *
	 * @param array  $data  The full OAS document.
	 * @param string $appId The app identifier.
	 *
	 * @return bool True when the application register is wanted.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function wantsApplicationRegister(array $data, string $appId): bool {
		if (($data['x-openregister']['type'] ?? null) !== 'application') {
			return false;
		}

		if (self::declaresOwnRegisters(data: $data) === true) {
			$this->logger->debug(
				message: '[ImportHandler] Skipping auto-Register: the configuration declares its own registers',
				context: ['file' => __FILE__, 'line' => __LINE__, 'appId' => $appId]
			);
			return false;
		}

		return true;
	}//end wantsApplicationRegister()

	/**
	 * The title and description of the application register: the document's info first, then x-openregister.
	 *
	 * @param array  $data  The full OAS document.
	 * @param string $appId The app identifier, the fallback title.
	 *
	 * @return array{title: mixed, description: mixed}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function applicationRegisterLabels(array $data, string $appId): array {
		$info = $data['info'] ?? [];
		$xOpenregister = $data['x-openregister'] ?? [];

		return [
			'title' => $info['title'] ?? $xOpenregister['title'] ?? $appId,
			'description' => $info['description'] ?? $xOpenregister['description'] ?? null,
		];
	}//end applicationRegisterLabels()

	/**
	 * Whether a configuration declares at least one register under `components.registers`.
	 *
	 * Such a configuration already says which register holds which schema, so an
	 * application register listing every imported schema would only duplicate
	 * those registers (and their magic tables).
	 *
	 * @param array $data The full OAS document.
	 *
	 * @return bool True when `components.registers` is a non-empty list or map.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function declaresOwnRegisters(array $data): bool {
		$registers = ($data['components']['registers'] ?? null);
		return is_array($registers) === true && count($registers) > 0;
	}//end declaresOwnRegisters()

	/**
	 * The ids of the imported schemas that have been saved.
	 *
	 * @param array $schemas The imported schemas.
	 *
	 * @return array<int, int>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function savedSchemaIds(array $schemas): array {
		$ids = [];
		foreach ($schemas as $schema) {
			if ($schema instanceof Schema && $schema->getId() !== null) {
				$ids[] = (int)$schema->getId();
			}
		}

		return $ids;
	}//end savedSchemaIds()

	/**
	 * A result's registers with the given one added, unless a register with its id is already there.
	 *
	 * @param array    $registers The result's registers.
	 * @param Register $register  The register to add.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function withRegister(array $registers, Register $register): array {
		foreach ($registers as $existing) {
			if ($existing instanceof Register && $existing->getId() === $register->getId()) {
				return $registers;
			}
		}

		$registers[] = $register;
		return $registers;
	}//end withRegister()

	/**
	 * Provision the magic table of every imported schema in an application register.
	 *
	 * EAGER MAGIC-TABLE CREATION (fixes #1615): every imported schema, not
	 * just those that ship seed data. Without this, log-style schemas
	 * (call_log, job_log, synchronization_log, …), which typically have no
	 * seed data, never get their `oc_openregister_table_{registerId}_{schemaId}`
	 * table on `occ app:enable`, and the first runtime write from a service
	 * like CallService throws "relation does not exist". Idempotent on
	 * re-import: ensureTableForRegisterSchema short-circuits when the table
	 * already exists. A failure is logged so the rest of the import completes.
	 *
	 * @param list<RegisterSchema>          $pairs       The application register with each imported schema.
	 * @param ObjectTableLifecycleInterface $magicMapper The magic mapper.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function ensureApplicationMagicTables(array $pairs, ObjectTableLifecycleInterface $magicMapper): void {
		foreach ($pairs as $pair) {
			$this->ensureApplicationMagicTable(pair: $pair, magicMapper: $magicMapper);
		}
	}//end ensureApplicationMagicTables()

	/**
	 * The application register paired with each imported schema; entries that are no Schema are left out.
	 *
	 * @param Register $register The application register.
	 * @param array    $schemas  The imported schemas.
	 *
	 * @return list<RegisterSchema> One pair per Schema, in order.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function registerSchemas(Register $register, array $schemas): array {
		$pairs = [];
		foreach ($schemas as $schema) {
			if ($schema instanceof Schema === true) {
				$pairs[] = new RegisterSchema(register: $register, schema: $schema);
			}
		}

		return $pairs;
	}//end registerSchemas()

	/**
	 * Pre-create the magic mapper table of one schema of an auto-created register; a failure is logged, not thrown.
	 *
	 * @param RegisterSchema                $pair        The auto-created register and the schema.
	 * @param ObjectTableLifecycleInterface $magicMapper The magic mapper.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function ensureApplicationMagicTable(RegisterSchema $pair, ObjectTableLifecycleInterface $magicMapper): void {
		try {
			$magicMapper->ensureTableForRegisterSchema(register: $pair->register, schema: $pair->schema);
		} catch (\Exception $e) {
			$this->logMagicTableFailure(pair: $pair, error: $e);
		}
	}//end ensureApplicationMagicTable()

	/**
	 * Log that the magic table of an auto-created register's schema could not be pre-created.
	 *
	 * @param RegisterSchema $pair  The auto-created register and the schema.
	 * @param \Exception     $error Why it failed.
	 *
	 * @return void
	 */
	private function logMagicTableFailure(RegisterSchema $pair, \Exception $error): void {
		$this->logger->warning(
			message: '[ImportHandler] Failed to pre-create magic mapper table for schema during register auto-create',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schema_id' => (int)$pair->schema->getId(),
				'schema_slug' => $pair->schema->getSlug(),
				'register_id' => $pair->register->getId(),
			] + ['error' => $error->getMessage()]
		);
	}//end logMagicTableFailure()
}//end class
