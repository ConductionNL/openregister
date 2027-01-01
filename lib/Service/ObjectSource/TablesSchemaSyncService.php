<?php

/**
 * TablesSchemaSyncService — reconciles the auto-seeded `tables` virtual register
 * so that one read-only virtual schema exists per Nextcloud Tables table.
 *
 * Given plain table descriptors (`{id, title, columns}`) — produced by
 * {@see TablesTableReader}, never by touching Tables types here — this service
 * seeds/updates one schema per table under the `tables` register (deterministic
 * idempotent slug `nc-<slug(title)>-t<tableId>`, carrying the
 * `x-openregister-object-source` binding and a `managed` marker) and retires the
 * managed schemas of tables that are gone. It NEVER overwrites a schema it did
 * not create (a hand-authored `config.tableId` binding is left untouched), per
 * design D7. The same reconcile runs from the Repair step, the
 * `occ openregister:tables:sync` command, and — for single-table retirement —
 * the `TableDeletedEvent` listener.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/tables-virtual-register/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaRetirementInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaReconcilerInterface;

/**
 * Reconciler for the auto-seeded `tables` virtual register and its schemas.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class TablesSchemaSyncService implements TablesSchemaReconcilerInterface, TablesSchemaRetirementInterface {

	/**
	 * The virtual register slug every Tables schema is seeded under.
	 *
	 * @var string
	 */
	public const REGISTER_SLUG = 'tables';

	/**
	 * The provider id serving these schemas' objects.
	 *
	 * @var string
	 */
	public const PROVIDER_ID = 'tables';

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Register data mapper.
	 * @param SchemaMapperInterface $schemaMapper Schema data mapper.
	 * @param TablesColumnMapper $columnMapper Column → schema-property projection.
	 * @param LoggerInterface $logger Logger for reconcile diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly TablesColumnMapper $columnMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Reconcile the `tables` register against the current set of tables.
	 *
	 * Idempotent: re-running with an unchanged table set makes no changes. Seeds
	 * or refreshes one managed schema per descriptor and retires managed schemas
	 * whose table is no longer present.
	 *
	 * @param array<int, array<string, mixed>> $tables The table descriptors ({id, title, columns}).
	 *
	 * @return array{seeded: int, retired: int, skipped: int} Reconcile statistics.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	#[\Override]
	public function reconcile(array $tables): array {
		$register     = $this->ensureRegister();
		$seenTableIds = array_map(static fn (array $table): int => (int)($table['id'] ?? 0), $tables);
		$seeding      = $this->seedAll(register: $register, tables: $tables);
		$retired      = $this->retireMissing(run: new TablesRetireRun(register: $register, keepTableIds: $seenTableIds));

		return ['seeded' => $seeding['seeded'], 'retired' => $retired, 'skipped' => $seeding['skipped']];
	}//end reconcile()

	/**
	 * Seed or refresh the managed schema of every table, in order.
	 *
	 * @param Register                         $register The `tables` register.
	 * @param array<int, array<string, mixed>> $tables   The table descriptors ({id, title, columns}).
	 *
	 * @return array{seeded: int, skipped: int} How many were seeded and how many skipped.
	 */
	private function seedAll(Register $register, array $tables): array {
		$stats = ['seeded' => 0, 'skipped' => 0];
		foreach ($tables as $table) {
			if ($this->seedTable(register: $register, table: $table) === true) {
				$stats['seeded']++;
				continue;
			}

			$stats['skipped']++;
		}

		return $stats;
	}//end seedAll()

	/**
	 * Retire the managed schema bound to a single deleted table.
	 *
	 * @param int $tableId The id of the deleted table.
	 *
	 * @return bool True when a schema was retired.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	#[\Override]
	public function retireByTableId(int $tableId): bool {
		try {
			$register = $this->registerMapper->find(self::REGISTER_SLUG, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return false;
		}

		$retired = $this->retireMissing(run: new TablesRetireRun(register: $register, keepTableIds: [], onlyTableId: $tableId));

		return $retired > 0;
	}//end retireByTableId()

	/**
	 * Whether a managed schema exists for the given table id (relation target).
	 *
	 * @param int $tableId The candidate target table id.
	 *
	 * @return bool True when a managed schema is bound to that table.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	public function hasManagedSchemaForTableId(int $tableId): bool {
		try {
			$register = $this->registerMapper->find(self::REGISTER_SLUG, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return false;
		}

		return isset($this->managedSchemasByTableId(register: $register)[$tableId]);
	}//end hasManagedSchemaForTableId()

	/**
	 * Deterministic idempotent slug for a table's virtual schema.
	 *
	 * @param string $title The table title.
	 * @param int $tableId The table id.
	 *
	 * @return string The schema slug (`nc-<slug(title)>-t<tableId>`).
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	public function deterministicSlug(string $title, int $tableId): string {
		$slug = strtolower(trim($title));
		$slug = (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
		$slug = trim($slug, '-');
		if ($slug === '') {
			$slug = 'table';
		}

		return sprintf('nc-%s-t%d', $slug, $tableId);
	}//end deterministicSlug()

	/**
	 * Find or create the `tables` virtual register.
	 *
	 * @return Register The existing or newly created register.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	private function ensureRegister(): Register {
		try {
			return $this->registerMapper->find(self::REGISTER_SLUG, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return $this->registerMapper->createFromArray(
				object: [
					'title' => 'Tables',
					'slug' => self::REGISTER_SLUG,
					'description' => 'Read-only virtual register projecting Nextcloud Tables tables as OpenRegister objects.',
					'application' => self::REGISTER_SLUG,
					'schemas' => [],
				]
			);
		}
	}//end ensureRegister()

	/**
	 * Seed or refresh the managed schema for one table.
	 *
	 * @param Register $register The `tables` register.
	 * @param array<string, mixed> $table The table descriptor ({id, title, columns}).
	 *
	 * @return bool True when the schema was created or refreshed, false when skipped.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	private function seedTable(Register $register, array $table): bool {
		$payload = $this->schemaPayload(table: $table);

		$schema = $this->findSchemaBySlug(slug: $payload['slug'], register: $register);
		if ($schema !== null && $this->isManaged(schema: $schema) === false) {
			$this->warnHandAuthored(slug: $payload['slug']);
			return false;
		}

		$this->linkSchema(register: $register, schema: $this->saveSchema(schema: $schema, payload: $payload));

		return true;
	}//end seedTable()

	/**
	 * Refresh the table's managed schema, or create it when there is none yet.
	 *
	 * @param Schema|null          $schema  The managed schema, or null when the table has none.
	 * @param array<string, mixed> $payload The schema payload of the table.
	 *
	 * @return Schema The schema to link to the register.
	 */
	private function saveSchema(?Schema $schema, array $payload): Schema {
		if ($schema === null) {
			return $this->schemaMapper->createFromArray(object: $payload);
		}

		$this->schemaMapper->updateFromArray(id: (int)$schema->getId(), object: $payload);
		return $schema;
	}//end saveSchema()


	/**
	 * The schema with a slug, outside RBAC and tenancy, looked up among the `tables` register's schemas first.
	 *
	 * @param string   $slug     The schema slug.
	 * @param Register $register The `tables` register.
	 *
	 * @return Schema|null The schema, or null when there is none.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function findSchemaBySlug(string $slug, Register $register): ?Schema {
		try {
			return (new SchemaRefInRegister(schemas: $this->schemaMapper))
				->find(schemaRef: $slug, register: $register, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end findSchemaBySlug()

	/**
	 * Warn that a table's slug belongs to a hand-authored schema, which sync never overwrites.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return void
	 */
	private function warnHandAuthored(string $slug): void {
		$this->logger->warning(
			sprintf('[ObjectSource:tables] schema "%s" is hand-authored — not overwriting during sync', $slug)
		);
	}//end warnHandAuthored()

	/**
	 * The managed schema a table projects to.
	 *
	 * @param array<string, mixed> $table The table descriptor ({id, title, columns}).
	 *
	 * @return array<string, mixed> The schema payload.
	 */
	private function schemaPayload(array $table): array {
		$tableId = (int)($table['id'] ?? 0);
		$title = (string)($table['title'] ?? '');
		$slug = $this->deterministicSlug(title: $title, tableId: $tableId);
		$shape = $this->columnMapper->buildSchemaProperties(columns: (array)($table['columns'] ?? []));

		return [
			'title' => self::schemaTitle(title: $title, slug: $slug),
			'slug' => $slug,
			'description' => sprintf('Read-only virtual schema for Nextcloud Tables table #%d.', $tableId),
			'properties' => $shape['properties'],
			'required' => $shape['required'],
			'configuration' => self::sourceConfiguration(tableId: $tableId),
		];
	}//end schemaPayload()

	/**
	 * A managed schema's title: the table's, or its slug when the table is untitled.
	 *
	 * @param string $title The table title.
	 * @param string $slug  The schema slug.
	 *
	 * @return string The title.
	 */
	private static function schemaTitle(string $title, string $slug): string {
		if ($title === '') {
			return $slug;
		}

		return $title;
	}//end schemaTitle()

	/**
	 * The configuration that marks a schema as the managed, read-only projection of a table.
	 *
	 * @param int $tableId The table id.
	 *
	 * @return array<string, mixed> The configuration.
	 */
	private static function sourceConfiguration(int $tableId): array {
		return [
			'x-schema-org' => 'schema:Thing',
			'x-openregister-object-source' => [
				'provider' => self::PROVIDER_ID,
				'readOnly' => true,
				'config' => ['tableId' => $tableId, 'managed' => true],
			],
		];
	}//end sourceConfiguration()

	/**
	 * Retire managed schemas whose table is no longer present.
	 *
	 * @param TablesRetireRun $run The register and the tables this pass retires.
	 *
	 * @return int The number of schemas retired.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	private function retireMissing(TablesRetireRun $run): int {
		[$retired, $schemaIds] = $this->retireEach(run: $run);

		if ($retired > 0) {
			$run->register->setSchemas($schemaIds);
			$this->registerMapper->update($run->register);
		}

		return $retired;
	}//end retireMissing()

	/**
	 * Retire each retirable managed schema and drop the retired ones from the register's list.
	 *
	 * @param TablesRetireRun $run The register and the tables this pass retires.
	 *
	 * @return array{0: int, 1: array<int, mixed>} [schemas retired, the register's remaining schema references].
	 */
	private function retireEach(TablesRetireRun $run): array {
		$retired = 0;
		$schemaIds = $run->register->getSchemas();
		foreach ($this->managedSchemasByTableId(register: $run->register) as $tableId => $schema) {
			if (self::isRetirable(run: $run, tableId: $tableId) === false) {
				continue;
			}

			if ($this->retire(schema: $schema) === false) {
				// Do NOT unlink a schema we failed to delete: that would detach a
				// surviving schema from its register and hide it from every editor —
				// the precise data-corruption pattern this change exists to close.
				continue;
			}

			$retired++;
			$schemaIds = self::withoutSchema(schemaIds: $schemaIds, schema: $schema);
		}

		return [$retired, $schemaIds];
	}//end retireEach()

	/**
	 * Whether a mirrored table's schema is up for retirement.
	 *
	 * @param TablesRetireRun $run     The tables this pass keeps, or the one table it retires.
	 * @param mixed           $tableId The mirrored table.
	 *
	 * @return bool
	 */
	private static function isRetirable(TablesRetireRun $run, mixed $tableId): bool {
		if ($run->onlyTableId !== null) {
			return $tableId === $run->onlyTableId;
		}

		return in_array($tableId, $run->keepTableIds, true) === false;
	}//end isRetirable()

	/**
	 * Delete one mirror schema; a refused delete is logged and reported, never forced.
	 *
	 * **DELETE SAFETY (runtime-schema-api)**: no `force: true` here.
	 *
	 * These schemas are read-only MIRRORS of Nextcloud Tables tables — their
	 * objects live in Tables, not in a magic table — so the repaired
	 * SchemaMapper guard normally counts 0 and retiring a mirror of a
	 * now-deleted table proceeds exactly as before. If a magic table DOES hold
	 * rows for such a schema, that is real user data that this sync job has no
	 * mandate to destroy; refusing (and leaving the schema linked) is the safe
	 * outcome. Forcing here would silently orphan it.
	 *
	 * @param Schema $schema The managed schema.
	 *
	 * @return bool True when it was deleted.
	 */
	private function retire(Schema $schema): bool {
		try {
			$this->schemaMapper->delete($schema);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:tables] could not retire schema ' . $schema->getSlug() . ': ' . $e->getMessage());
			return false;
		}
	}//end retire()

	/**
	 * A register's schema references without the given schema (by id or slug).
	 *
	 * @param array<int, mixed> $schemaIds The references.
	 * @param Schema            $schema    The retired schema.
	 *
	 * @return array<int, mixed>
	 */
	private static function withoutSchema(array $schemaIds, Schema $schema): array {
		return array_values(
			array_filter(
				$schemaIds,
				static fn ($ref) => (string)$ref !== (string)$schema->getId()
					&& (string)$ref !== (string)$schema->getSlug()
			)
		);
	}//end withoutSchema()

	/**
	 * Load the managed schemas of the register, keyed by their bound table id.
	 *
	 * @param Register $register The `tables` register.
	 *
	 * @return array<int, Schema> Map of tableId → managed schema.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	private function managedSchemasByTableId(Register $register): array {
		$result = [];
		foreach ($register->getSchemas() as $ref) {
			$schema = $this->findUnscopedSchema(ref: $ref);
			if ($schema === null || $this->isManaged(schema: $schema) === false) {
				continue;
			}

			$tableId = (int)($schema->getObjectSource()['config']['tableId'] ?? 0);
			if ($tableId !== 0) {
				$result[$tableId] = $schema;
			}
		}

		return $result;
	}//end managedSchemasByTableId()

	/**
	 * A schema a register lists, read outside RBAC and multitenancy.
	 *
	 * @param mixed $ref The schema reference as the register lists it.
	 *
	 * @return Schema|null Null when it cannot be read.
	 */
	private function findUnscopedSchema(mixed $ref): ?Schema {
		// Stays global: the ref IS the register's own entry for the schema, so
		// there is no id set to narrow a slug entry against.
		try {
			return $this->schemaMapper->find($ref, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end findUnscopedSchema()

	/**
	 * Whether a schema is managed by this sync (vs hand-authored).
	 *
	 * @param Schema $schema The schema to test.
	 *
	 * @return bool True when the schema carries the managed marker.
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	private function isManaged(Schema $schema): bool {
		$source = $schema->getObjectSource();
		if ($source === null || $source['provider'] !== self::PROVIDER_ID) {
			return false;
		}

		return ($source['config']['managed'] ?? false) === true;
	}//end isManaged()

	/**
	 * Ensure a schema is linked into the register's schema list.
	 *
	 * @param Register $register The `tables` register.
	 * @param Schema $schema The schema to link.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tables-virtual-register/spec.md
	 */
	private function linkSchema(Register $register, Schema $schema): void {
		$schemaIds = $register->getSchemas();
		if (in_array($schema->getId(), $schemaIds, false) === true) {
			return;
		}

		$schemaIds[] = $schema->getId();
		$register->setSchemas($schemaIds);
		$this->registerMapper->update($register);
	}//end linkSchema()
}//end class
