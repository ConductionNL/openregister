<?php

/**
 * OpenRegister RegisterService
 *
 * Service class for managing registers in the OpenRegister application.
 *
 * This service acts as a facade for register operations,
 * coordinating between RegisterMapper and FileService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Serializer\RegisterExpansion;
use OCA\OpenRegister\Service\Serializer\RegisterListExtension;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;

/**
 * RegisterService manages registers in the OpenRegister application
 *
 * Service class for managing registers in the OpenRegister application.
 * This service acts as a facade for register operations, coordinating between
 * RegisterMapper and FileService. Handles register CRUD operations, file management,
 * and organisation-related operations.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $_multitenancy boolean flag is part of the public API
 * contract shared with RegisterMapper::findAll/find; the method signature must match callers that
 * explicitly pass `false` to bypass multitenancy for admin/repair contexts.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods)           The 32 methods and the complexity of 67 were already
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) there on main; phpmd reports them now because this file
 * changed to name the moved contract. Splitting the class is work for the maintainability stream.
 */
class RegisterService implements RegisterServiceInterface {

	/**
	 * Applies `_extend` post-processing (`schemas`, `@self.stats`).
	 *
	 * @var RegisterSerializer
	 */
	private readonly RegisterSerializer $registerSerializer;

	/**
	 * Counts each schema's objects in its magic table for a register's stats.
	 *
	 * @var RegisterSchemaObjectCounter
	 */
	private readonly RegisterSchemaObjectCounter $schemaObjectCounter;

	/**
	 * Constructor
	 *
	 * Initializes service with required dependencies for register operations.
	 *
	 * @param RegisterServiceStorage       $storage             Register and schema mappers and the raw connection.
	 * @param RegisterServiceHelpers $helpers File service for register folders and the register serializer.
	 * @param OrganisationServiceInterface $organisationService Organisation service for permissions.
	 * @param LoggerInterface              $logger              Logger for error tracking.
	 *                                                          `@self.stats`), shared between the HTTP
	 *                                                          controller and DI consumers.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterServiceStorage $storage,
		private readonly RegisterServiceHelpers $helpers,
		private readonly OrganisationServiceInterface $organisationService,
		private readonly LoggerInterface $logger,
	) {
		$this->registerSerializer  = $helpers->registerSerializer;
		$this->schemaObjectCounter = new RegisterSchemaObjectCounter(db: $storage->db, logger: $logger);
	}//end __construct()

	/**
	 * Find a register by ID with optional extensions
	 *
	 * Retrieves register entity by ID with optional extended data.
	 * Extensions can include related entities like schemas, objects, etc.
	 *
	 * @param int|string $id The ID of the register to find.
	 * @param array<string> $_extend Optional array of extension names to include.
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return Register The found register entity
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If register not found
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple registers found (should not happen)
	 * @throws \OCP\DB\Exception If database error occurs
	 *
	 * @spec exclude Pure pass-through to RegisterMapper::find; no business logic.
	 */
	#[\Override]
	public function find(int|string $id, array $_extend = [], bool $_multitenancy = true): Register {
		// NB: `_extend` is declared for signature compatibility with the
		// pre-spec contract; the mapper no longer accepts it. Use
		// `findSerialized()` to obtain an array payload with `_extend`
		// post-processing applied.
		unset($_extend);
		return $this->storage->registerMapper->find(id: $id, _multitenancy: $_multitenancy);
	}//end find()

	/**
	 * Find all registers with optional filters and extensions
	 *
	 * Retrieves all registers matching optional filters and search conditions.
	 * Supports pagination via limit and offset parameters.
	 * Extensions can include related entities like schemas, objects, etc.
	 *
	 * @param int|null $limit Maximum number of results to return (null = no limit)
	 * @param int|null $offset Number of results to skip for pagination
	 * @param array<string, mixed>|null $filters Filters to apply (e.g., ['organisation_id' => 1])
	 * @param array<string, mixed>|null $searchConditions Search conditions for advanced filtering
	 * @param array<string, mixed>|null $searchParams Search parameters for query building
	 * @param array<string> $_extend Optional extensions to include in results.
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return Register[] Array of found register entities
	 *
	 * @psalm-return array<Register>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)    Optional parameters use null defaults for flexibility
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Multiple optional filter parameters for flexibility
	 *
	 * @spec exclude Pure pass-through to RegisterMapper::findAll; no business logic.
	 */
	#[\Override]
	public function findAll(
		int|null $limit = null,
		int|null $offset = null,
		array|null $filters = [],
		array|null $searchConditions = [],
		array|null $searchParams = [],
		array|null $_extend = [],
		bool $_multitenancy = true,
	): array {
		$query = new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset, filters: ($filters ?? []));
		$search = new RegisterSearch(
			query: $query,
			searchConditions: ($searchConditions ?? []),
			searchParams: ($searchParams ?? []),
			extend: ($_extend ?? [])
		);
		return $this->searchRegisters(search: $search, _multitenancy: $_multitenancy);
	}//end findAll()

	/**
	 * Find the registers one search selects.
	 *
	 * `extend` is not applied here; {@see searchRegistersSerialized()} applies it.
	 *
	 * @param RegisterSearch $search        The page, filters and raw search conditions.
	 * @param bool           $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return Register[] The registers.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function searchRegisters(RegisterSearch $search, bool $_multitenancy = true): array {
		return $this->storage->registerMapper->findListed(
			listing: new RegisterListing(
				query: new ListQuery(
					limit: ($search->query->limitOrNull() ?? ListQuery::UNBOUNDED),
					offset: ($search->query->offset ?? 0),
					filters: $search->query->filters
				),
				searchConditions: $search->searchConditions,
				searchParams: $search->searchParams,
				multitenancy: $_multitenancy
			)
		);
	}//end searchRegisters()

	/**
	 * Find a register by ID and serialize it with `_extend` applied
	 *
	 * Combines `find()` with `RegisterSerializer::serialize()`. When
	 * `_extend` requests both `schemas` and `@self.stats`, this method
	 * pre-computes the per-schema counts via `getSchemaObjectCounts()`
	 * and hands them to the serializer so the serializer itself has
	 * no DI back-reference to this service.
	 *
	 * @param int|string $id The ID of the register to find.
	 * @param array $_extend Extension keys to apply (`schemas`, `@self.stats`).
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array Serialized register payload.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If register not found.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 *   (Requirement: RegisterService SHALL expose serialized query methods that honor `_extend`)
	 */
	public function findSerialized(int|string $id, array $_extend = [], bool $_multitenancy = true): array {
		return $this->serializeOne(register: $this->find(id: $id, _extend: $_extend, _multitenancy: $_multitenancy), _extend: $_extend);
	}//end findSerialized()

	/**
	 * Serialize one register with `_extend` applied, with its per-schema counts when both `schemas` and `@self.stats` are asked.
	 *
	 * @param Register      $register The register.
	 * @param array<string> $_extend  Extension keys to apply.
	 *
	 * @return array Serialized register payload.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegisterExpansion is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function serializeOne(Register $register, array $_extend): array {
		$stats = null;
		if ($this->wantsSchemaStats(_extend: $_extend) === true) {
			$stats = $this->statsFor(register: $register);
		}

		return $this->registerSerializer->serializeExpanded(
			$register,
			RegisterExpansion::fromExtend(extend: $_extend, schemaStats: $stats)
		);
	}//end serializeOne()

	/**
	 * Whether `_extend` asks for both `schemas` and `@self.stats`, the case that needs per-schema counts.
	 *
	 * @param array<string> $_extend Extension keys.
	 *
	 * @return bool True when both are requested.
	 */
	private function wantsSchemaStats(array $_extend): bool {
		return in_array('schemas', $_extend, true) === true
			&& in_array('@self.stats', $_extend, true) === true;
	}//end wantsSchemaStats()

	/**
	 * The per-schema object counts of one register.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<int, array{total: int}> Schema id to counts.
	 */
	private function statsFor(Register $register): array {
		return $this->getSchemaObjectCounts(
			registerId: (int)$register->getId(),
			schemas: $this->resolveSchemasForStats(schemaIds: $register->getSchemas())
		);
	}//end statsFor()

	/**
	 * Find the registers one search selects and serialize each with its extensions applied.
	 *
	 * When `schemas` and `@self.stats` are both requested, per-register stats are
	 * pre-computed and handed to the serializer.
	 *
	 * @param RegisterSearch $search        The page, filters, raw search conditions and extensions.
	 * @param bool           $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return array<int,array> Array of serialized register payloads.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function searchRegistersSerialized(RegisterSearch $search, bool $_multitenancy = true): array {
		$registers = $this->searchRegisters(search: $search, _multitenancy: $_multitenancy);

		$stats = $this->statsByRegisterId(registers: $registers, _extend: $search->extend);

		return $this->registerSerializer->serializePage(
			registers: $registers,
			extension: new RegisterListExtension(extend: $search->extend, statsByRegister: $stats)
		);
	}//end searchRegistersSerialized()

	/**
	 * Per-register schema counts when `_extend` asks for them, else null.
	 *
	 * @param Register[]    $registers The registers to count for.
	 * @param array<string> $_extend   Extension keys.
	 *
	 * @return array<int, array<int, array{total: int}>>|null Register id to schema counts.
	 */
	private function statsByRegisterId(array $registers, array $_extend): ?array {
		if ($this->wantsSchemaStats(_extend: $_extend) === false) {
			return null;
		}

		$statsByRegisterId = [];
		foreach ($registers as $register) {
			$statsByRegisterId[(int)$register->getId()] = $this->statsFor(register: $register);
		}

		return $statsByRegisterId;
	}//end statsByRegisterId()

	/**
	 * Resolve schema IDs to hydrated objects for stats computation.
	 *
	 * `getSchemaObjectCounts()` reads `tablePrefix` and `slug` off each
	 * schema (used to build the magic-table name). The serializer hands
	 * us bare IDs, so we resolve them here. Orphan IDs are silently
	 * dropped — they cannot produce a stats lookup anyway.
	 *
	 * @param array $schemaIds Schema ID array (int|string).
	 *
	 * @return array<int,\OCA\OpenRegister\Db\Schema> Resolved schema entities for the stats query.
	 */
	private function resolveSchemasForStats(array $schemaIds): array {
		$schemas = [];
		foreach ($schemaIds as $schemaId) {
			try {
				// Stays global: the id IS the register's own entry for the schema, so there is no id set to narrow a
				// legacy slug entry against.
				$schemas[] = $this->storage->schemaMapper->find(id: $schemaId, _multitenancy: false);
			} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
				// Orphan IDs cannot contribute to stats; skip silently.
				// The RegisterSerializer logs the orphan when it hits the
				// same ID during expansion.
				continue;
			}
		}

		return $schemas;
	}//end resolveSchemasForStats()

	/**
	 * Create a new register from array data.
	 *
	 * @param array $data The data to create the register from
	 *
	 * @return Register The created register
	 *
	 * @throws Exception If register creation fails
	 *
	 * @spec openspec/specs/file-actions/spec.md#object-and-register-folder-provisioning
	 *   (after mapper create, assigns the active/default organisation for multi-tenancy
	 *   and provisions the register's backing folder)
	 */
	#[\Override]
	public function createFromArray(array $data): Register {
		// Create the register first.
		$register = $this->storage->registerMapper->createFromArray(object: $data);

		// Set organisation from active organisation for multi-tenancy (if not already set).
		if ($register->getOrganisation() === null || $register->getOrganisation() === '') {
			$organisationUuid = $this->organisationService->getOrganisationForNewEntity();
			$register->setOrganisation($organisationUuid);
			$register = $this->storage->registerMapper->update($register);
		}

		// Ensure folder exists for the new register.
		$this->ensureRegisterFolderExists(entity: $register);
		$this->logCreated(register: $register);

		return $register;
	}//end createFromArray()

	/**
	 * Say, once, what was created.
	 *
	 * ONE line, at the end, saying what was created — replacing seven that
	 * narrated the steps ("Starting", "Calling ensureRegisterFolderExists",
	 * "Folder creation completed"). Creating a register IS worth info: it is
	 * rare and structural. Each intermediate step of doing so is not, and
	 * reporting them at info made the interesting line harder to find, not
	 * easier. On failure the exception carries the location anyway.
	 *
	 * @param Register $register The created register.
	 *
	 * @return void
	 */
	private function logCreated(Register $register): void {
		$this->logger->info(
			message: sprintf(
				'[RegisterService] Created register %d (%s) in organisation %s',
				$register->getId(),
				($register->getSlug() ?? $register->getTitle() ?? ''),
				($register->getOrganisation() ?? 'none')
			),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logCreated()

	/**
	 * Update an existing register from array data.
	 *
	 * @param int $id The ID of the register to update
	 * @param array $data The new data for the register
	 *
	 * @return Register The updated register
	 *
	 * @throws Exception If register update fails
	 *
	 * @spec openspec/specs/file-actions/spec.md#object-and-register-folder-provisioning
	 *   (after mapper update, ensures the register's backing folder exists,
	 *   healing legacy null/string folder properties)
	 */
	#[\Override]
	public function updateFromArray(int $id, array $data): Register {
		// Update the register first.
		$register = $this->storage->registerMapper->updateFromArray(id: $id, object: $data);

		// Ensure folder exists for the updated register (handles legacy folder properties).
		$this->ensureRegisterFolderExists(entity: $register);

		return $register;
	}//end updateFromArray()

	/**
	 * Delete a register, then remove its folder.
	 *
	 * The folder goes only after the row is gone: the mapper refuses a register
	 * that still has objects, and that refusal must leave the folder in place.
	 * A folder that cannot be removed is logged, not raised, because the
	 * register itself is already deleted (openregister#4107).
	 *
	 * @param Register $register The register to delete
	 *
	 * @return Register The deleted register
	 *
	 * @throws Exception If register has attached objects or deletion fails
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function delete(Register $register): Register {
		$deleted = $this->storage->registerMapper->delete($register);

		try {
			$this->helpers->fileService->deleteRegisterFolder(register: $register);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: "[RegisterService] Register {$register->getId()} was deleted but its folder was not removed: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $deleted;
	}//end delete()

	/**
	 * Ensure folder exists for a Register.
	 *
	 * This method checks if the register has a valid folder ID and creates one if needed.
	 * It handles legacy cases where the folder property might be null, empty, or a string path.
	 *
	 * @param Register $entity The register entity to ensure folder for
	 *
	 * @return void
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Multiple folder state checks and error handling
	 */
	private function ensureRegisterFolderExists(Register $entity): void {
		$folderProperty = $entity->getFolder();

		// Check if folder needs to be created (null, empty string, or legacy string path).
		if ($folderProperty === null || $folderProperty === '' || is_string($folderProperty) === true) {
			$this->createRegisterFolder(entity: $entity);
		}
	}//end ensureRegisterFolderExists()

	/**
	 * Create the register's folder and record its id; a failure is logged, never raised.
	 *
	 * @param Register $entity The register.
	 *
	 * @return void
	 */
	private function createRegisterFolder(Register $entity): void {
		try {
			// Create folder and get the folder node.
			$this->recordFolder(entity: $entity, folderNode: $this->helpers->fileService->createEntityFolder($entity));
		} catch (Exception $e) {
			// Log the error but don't fail the register creation/update.
			// The register can still function without a folder.
			$this->logger->error(
				message: "[RegisterService] Failed to create folder for register {$entity->getId()}: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end createRegisterFolder()

	/**
	 * Store a freshly created folder's id on the register.
	 *
	 * @param Register  $entity     The register.
	 * @param Node|null $folderNode The created folder, or null when creation failed.
	 *
	 * @return void
	 */
	private function recordFolder(Register $entity, ?Node $folderNode): void {
		if ($folderNode === null) {
			$this->logger->warning(
				message: "[RegisterService] Failed to create folder for register {$entity->getId()}",
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return;
		}

		// Update the entity with the folder ID, then save it.
		$entity->setFolder((string)$folderNode->getId());
		$this->storage->registerMapper->update($entity);
		$this->logFolderCreated(entity: $entity, folderNode: $folderNode);
	}//end recordFolder()

	/**
	 * Log the folder a register was given.
	 *
	 * @param Register $entity     The register.
	 * @param Node     $folderNode Its new folder.
	 *
	 * @return void
	 */
	private function logFolderCreated(Register $entity, Node $folderNode): void {
		$folderId   = $folderNode->getId();
		$registerId = $entity->getId();
		$this->logger->info(
			message: "[RegisterService] Created folder with ID {$folderId} for register {$registerId}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logFolderCreated()

	/**
	 * Get object counts per schema for a register using optimized SQL
	 *
	 * This method builds a single SQL query that counts objects for each schema
	 * from their magic tables.
	 *
	 * @param int $registerId The register ID to get counts for
	 * @param array $schemas Array of schema objects with their configurations
	 *
	 * @return array<int, array{total: int}> Associative array mapping schema IDs to counts
	 *
	 * @psalm-return array<int, array{total: int}>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function getSchemaObjectCounts(int $registerId, array $schemas): array {
		if (empty($schemas) === true) {
			return [];
		}

		return $this->schemaObjectCounter->counts(registerId: $registerId, schemas: $schemas);
	}//end getSchemaObjectCounts()

}//end class
