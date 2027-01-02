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
use Psr\Log\LoggerInterface;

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
 */
class RegisterService implements RegisterServiceInterface {

	/**
	 * Serializes registers with `_extend` applied and the per-schema stats.
	 *
	 * @var RegisterPayload
	 */
	private readonly RegisterPayload $payload;

	/**
	 * Creates and removes register folders.
	 *
	 * @var RegisterFolderKeeper
	 */
	private readonly RegisterFolderKeeper $folders;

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
		$this->payload = self::payloadOf(storage: $storage, helpers: $helpers, logger: $logger);
		$this->folders = self::foldersOf(storage: $storage, helpers: $helpers, logger: $logger);
	}//end __construct()

	/**
	 * The register payload builder over the serializer, the schema mapper and the connection.
	 *
	 * @param RegisterServiceStorage $storage Register and schema mappers and the raw connection.
	 * @param RegisterServiceHelpers $helpers File service and register serializer.
	 * @param LoggerInterface        $logger  Logger for error tracking.
	 *
	 * @return RegisterPayload
	 *
	 * @spec exclude Construction helper; no business logic.
	 */
	private static function payloadOf(RegisterServiceStorage $storage, RegisterServiceHelpers $helpers, LoggerInterface $logger): RegisterPayload {
		return new RegisterPayload(
			serializer: $helpers->registerSerializer,
			schemaMapper: $storage->schemaMapper,
			db: $storage->db,
			logger: $logger
		);
	}//end payloadOf()

	/**
	 * The register folder keeper over the file service and the register mapper.
	 *
	 * @param RegisterServiceStorage $storage Register and schema mappers and the raw connection.
	 * @param RegisterServiceHelpers $helpers File service and register serializer.
	 * @param LoggerInterface        $logger  Logger for error tracking.
	 *
	 * @return RegisterFolderKeeper
	 *
	 * @spec exclude Construction helper; no business logic.
	 */
	private static function foldersOf(RegisterServiceStorage $storage, RegisterServiceHelpers $helpers, LoggerInterface $logger): RegisterFolderKeeper {
		return new RegisterFolderKeeper(
			fileService: $helpers->fileService,
			registerMapper: $storage->registerMapper,
			logger: $logger
		);
	}//end foldersOf()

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
	 *
	 * @deprecated Since this release; removed in the next major. Call RegisterService::searchRegisters() with a RegisterSearch instead.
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
		$search = self::legacySearch(query: [$searchConditions, $searchParams, $_extend], page: [$limit, $offset, $filters]);
		return $this->searchRegisters(search: $search, _multitenancy: $_multitenancy);
	}//end findAll()

	/**
	 * The RegisterSearch the deprecated findAll() parameters describe.
	 *
	 * @param array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string>|null} $query Conditions, parameters, extend.
	 * @param array{0: int|null, 1: int|null, 2: array<string, mixed>|null}                           $page  Limit, offset and filters.
	 *
	 * @return RegisterSearch
	 *
	 * @spec exclude Adapter for the deprecated findAll() signature; no business logic.
	 */
	private static function legacySearch(array $query, array $page): RegisterSearch {
		[$conditions, $params, $extend] = $query;
		[$limit, $offset, $filters]     = $page;
		return (new RegisterSearch(searchConditions: ($conditions ?? []), searchParams: ($params ?? []), extend: ($extend ?? [])))
			->paged(limit: $limit, offset: $offset, filters: $filters);
	}//end legacySearch()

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
	#[\Override]
	public function searchRegisters(RegisterSearch $search, bool $_multitenancy = true): array {
		return $this->storage->registerMapper->findListed(listing: $search->listing(multitenancy: $_multitenancy));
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
		return $this->payload->one(register: $this->find(id: $id, _extend: $_extend, _multitenancy: $_multitenancy), _extend: $_extend);
	}//end findSerialized()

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
		return $this->payload->page(
			registers: $this->searchRegisters(search: $search, _multitenancy: $_multitenancy),
			_extend: $search->extend
		);
	}//end searchRegistersSerialized()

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
		$this->folders->ensure(entity: $register);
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
		$this->folders->ensure(entity: $register);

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
		$this->folders->remove(register: $register);

		return $deleted;
	}//end delete()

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
		return $this->payload->counts(registerId: $registerId, schemas: $schemas);
	}//end getSchemaObjectCounts()

}//end class
