<?php

/**
 * OpenRegister Example Set Store
 *
 * Reads, validates, writes and deletes rows of any register for an example
 * set. Every call runs without access rules: the caller is `occ`, so there is
 * no user whose rights could be asked. The services are fetched from the
 * container on first use, so the occ command keeps a light DI graph.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Processes\DeclaredStateWritesInterface;
use OCA\OpenRegister\Service\Object\PlannedAccountsCheck;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * Register access for the example-set loader.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The one adapter between the loader and ObjectService/ValidateObject:
 *                                                   every OpenRegister failure becomes a refusal or a reason here.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     The loader's whole register surface (read, match, write, delete,
 *                                                   ids) in one adapter, so the loader never touches ObjectService.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
class ExampleSetStore {
	/**
	 * The most rows one read returns.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * The most pages one read asks for, so a read always ends.
	 */
	private const MAX_PAGES = 20;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out ObjectOperationsInterface and ValidateObject.
	 * @param LoggerInterface    $logger    Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether this instance has the register and the register carries the schema.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function offers(string $register, string $schema): bool {
		return $this->schemaId(register: $register, schema: $schema) !== null;
	}//end offers()

	/**
	 * What the schema's validator says about an object, without writing it.
	 *
	 * The validator runs whether or not the schema has hard validation on,
	 * because a save only validates when it has.
	 *
	 * An account id in $plannedUsers passes a property of format `user`
	 * although the account does not exist yet; every other id is still
	 * asked of Nextcloud's user manager.
	 *
	 * @param RegisterSchemaRef $table The register slug and the schema slug.
	 * @param ObjectCheck       $check The object and the account ids the set creates before it writes objects.
	 *
	 * @return array<int, string> The refusals; empty when the schema accepts the object.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function refusalsFor(RegisterSchemaRef $table, ObjectCheck $check): array {
		// A draft declaration is the object's state, not its data (example-set-draft-objects).
		$draft = (new ExampleSetDraft())->split(data: $check->object);
		if ($draft['refusal'] !== '') {
			return [$draft['refusal']];
		}

		$schemaId = $this->schemaId(register: (string) $table->register, schema: (string) $table->schema);
		if ($schemaId === null) {
			return ['this instance has no schema "'.$table->schema.'" in a register "'.$table->register.'"'];
		}

		return $this->validationRefusals(
			schemaId: $schemaId,
			check: new ObjectCheck(object: $draft['data'], plannedUsers: $check->plannedUsers)
		);
	}//end refusalsFor()

	/**
	 * What the schema's validator refuses in one object's data; none when it passes.
	 *
	 * @param int         $schemaId The schema's id.
	 * @param ObjectCheck $check    The object's data, without its draft declaration, and the planned accounts.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	private function validationRefusals(int $schemaId, ObjectCheck $check): array {
		try {
			$validator = $this->container->get(ValidateObject::class);
			$result    = $validator->validateWithPlannedAccounts(
				object: $check->object,
				check: new PlannedAccountsCheck(schema: $schemaId, plannedUsers: $check->plannedUsers)
			);
			if ($result->isValid() === true) {
				return [];
			}

			return [$validator->generateErrorMessage(result: $result)];
		} catch (Throwable $e) {
			return ['the validator could not run: '.$e->getMessage()];
		}
	}//end validationRefusals()

	/**
	 * The rows of one schema that match the filters, as plain arrays.
	 *
	 * @param RegisterSchemaRef    $table   The register slug and the schema slug.
	 * @param array<string, mixed> $filters Property filters; empty reads every row.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function find(RegisterSchemaRef $table, array $filters): array {
		$service = $this->objectService();
		if ($service === null) {
			return [];
		}

		// A set looks rows up by a property shown only on request (a BSN): read as
		// the system, so the filter is not refused and the value is not masked.
		return $this->allPages(
			read: fn (int $page): array => self::findAllAsSystem(
				service: self::onTable(service: $service, table: $table),
				config: ['filters' => $filters, 'limit' => self::PAGE_SIZE, 'offset' => ($page * self::PAGE_SIZE)]
			),
			table: $table
		);
	}//end find()

	/**
	 * Every page a read returns, as plain rows, until a page is short, MAX_PAGES are read or a read fails.
	 *
	 * @param callable(int): array<mixed> $read  Reads one page, numbered from 0.
	 * @param RegisterSchemaRef           $table The table read, as a failure is logged.
	 *
	 * @return list<array<string, mixed>> The rows read before a failure, if one fails.
	 */
	private function allPages(callable $read, RegisterSchemaRef $table): array {
		$plain = [];
		$more  = true;
		for ($page = 0; $more === true && $page < self::MAX_PAGES; $page++) {
			try {
				$rows = $read($page);
			} catch (Throwable $e) {
				$this->logger->warning('OpenRegister: example set read failed', ['schema' => $table->schema, 'reason' => $e->getMessage()]);
				return $plain;
			}

			$plain = [...$plain, ...$this->plainRows(rows: $rows)];
			$more  = count($rows) >= self::PAGE_SIZE;
		}

		return $plain;
	}//end allPages()

	/**
	 * The object service, pointed at a table.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param RegisterSchemaRef         $table   The register and schema.
	 *
	 * @return ObjectOperationsInterface
	 */
	private static function onTable(ObjectOperationsInterface $service, RegisterSchemaRef $table): ObjectOperationsInterface {
		$service->setRegister(register: $table->register);
		$service->setSchema(schema: $table->schema);
		return $service;
	}//end onTable()

	/**
	 * One page of the table the service points at, read as the system with RBAC and multitenancy off.
	 *
	 * @param ObjectOperationsInterface $service The object service, pointed at the table.
	 * @param array<string, mixed>      $config  The filters, limit and offset.
	 *
	 * @return array<mixed>
	 */
	private static function findAllAsSystem(ObjectOperationsInterface $service, array $config): array {
		return (array) $service->runAsSystem(
			operation: static fn () => $service->findAll(config: $config, _rbac: false, _multitenancy: false)
		);
	}//end findAllAsSystem()

	/**
	 * The rows that are plain arrays (or serialise to one), as plain arrays.
	 *
	 * @param array<mixed> $rows What OpenRegister handed over.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function plainRows(array $rows): array {
		$plain = [];
		foreach ($rows as $row) {
			$row = $this->plain(row: $row);
			if ($row !== null) {
				$plain[] = $row;
			}
		}

		return $plain;
	}//end plainRows()

	/**
	 * Every row of one schema that holds all the asked values, each once.
	 *
	 * Asked with the filter first, then without: OpenRegister does not filter
	 * on every kind of property, so a register that ignores the filter hands
	 * over every row, and the match is checked here either way. Reads across
	 * organisations, so a business key two tenants share yields both rows.
	 *
	 * @param RegisterSchemaRef    $table The register slug and the schema slug.
	 * @param array<string, mixed> $where The asked values, by field.
	 *
	 * @return array<int, array<string, mixed>> The matching rows; empty when none matches.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function rowsMatching(RegisterSchemaRef $table, array $where): array {
		foreach ([$where, []] as $filters) {
			$matching = array_filter(
				$this->find(table: $table, filters: $filters),
				fn (array $row): bool => $this->rowMatches(row: $row, where: $where)
			);
			$found    = $this->onePerId(rows: $matching);
			if ($found !== []) {
				return $found;
			}
		}

		return [];
	}//end rowsMatching()

	/**
	 * The rows, each id once (the last row with an id wins); a row without an id is kept.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function onePerId(array $rows): array {
		$found = [];
		foreach ($rows as $row) {
			$id = $this->idOf(row: $row);
			if ($id === '') {
				$id = 'row-'.count($found);
			}

			$found[$id] = $row;
		}

		return array_values($found);
	}//end onePerId()

	/**
	 * Whether a row holds every asked value.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param array<string, mixed> $where The asked values, by field.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function rowMatches(array $row, array $where): bool {
		foreach ($where as $field => $value) {
			if ($this->sameValue(held: ($row[$field] ?? null), asked: $value) === false) {
				return false;
			}
		}

		return true;
	}//end rowMatches()

	/**
	 * Whether a held value is the asked one, a scalar also when only its text matches.
	 *
	 * @param mixed $held  The row's value.
	 * @param mixed $asked The asked value.
	 *
	 * @return bool
	 */
	private function sameValue(mixed $held, mixed $asked): bool {
		if ($held === $asked) {
			return true;
		}

		return is_scalar($held) === true && is_scalar($asked) === true && (string) $held === (string) $asked;
	}//end sameValue()

	/**
	 * One row by its id, or null when it is not there.
	 *
	 * Null is also what a read that failed gives; a caller that must tell
	 * the two apart uses {@see self::readRow()}.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the row's id.
	 *
	 * @return array<string, mixed>|null The row, with `id` set.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	public function row(ObjectRef $ref): ?array {
		return $this->readRow(ref: $ref)['row'];
	}//end row()

	/**
	 * One row by its id, and why it could not be read when that is not simply "it is not there".
	 *
	 * Only a row OpenRegister says does not exist (a miss, or null) is
	 * absent. A database error, a magic-table error or a schema that cannot
	 * be resolved says nothing about the row, so it comes back as an error:
	 * a caller must not read it as "the instance lost the object".
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the row's id.
	 *
	 * @return array{row: array<string, mixed>|null, error: string} The row with `id` set, or null with '' when it is
	 *                                                              not there, or null with why the read failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function readRow(ObjectRef $ref): array {
		$service = $this->objectService();
		if ($service === null) {
			return ['row' => null, 'error' => 'OpenRegister\'s object service is not available'];
		}

		if ($ref->id === '') {
			return ['row' => null, 'error' => ''];
		}

		return $this->readFound(service: $service, ref: $ref);
	}//end readRow()

	/**
	 * One object read back as the system, as readRow answers it.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The object.
	 *
	 * @return array{row: array<string, mixed>|null, error: string}
	 */
	private function readFound(ObjectOperationsInterface $service, ObjectRef $ref): array {
		try {
			// Read back as the system: a property shown only on request comes back masked
			// otherwise, and the read-back would call a kept value 'not kept'.
			$row = $service->runAsSystem(operation: static fn () => self::findUnscoped(service: $service, ref: $ref));
		} catch (DoesNotExistException) {
			return ['row' => null, 'error' => ''];
		} catch (Throwable $e) {
			return ['row' => null, 'error' => $e->getMessage()];
		}

		return ['row' => $this->rowWithId(row: $row, id: $ref->id), 'error' => ''];
	}//end readFound()

	/**
	 * One object, read with RBAC and multitenancy off.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The object.
	 *
	 * @return mixed
	 */
	private static function findUnscoped(ObjectOperationsInterface $service, ObjectRef $ref): mixed {
		return $service->find(
			id: $ref->id,
			options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema),
			_rbac: false,
			_multitenancy: false
		);
	}//end findUnscoped()

	/**
	 * A read row as a plain array with `id` set, or null when it is none or another row.
	 *
	 * @param mixed  $row What OpenRegister handed over.
	 * @param string $id  The asked id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function rowWithId(mixed $row, string $id): ?array {
		$row = $this->plain(row: $row);
		if ($row === null || $this->idOf(row: $row) !== $id) {
			return null;
		}

		return (['id' => $id] + $row);
	}//end rowWithId()

	/**
	 * Write one row.
	 *
	 * A row whose data declares `@self: {status: "draft", owner: "<scope>:<reference>"}`
	 * is written in status draft for that scoped owner, as a saved portal form is. It
	 * may not also name an account owner: the two owners would contradict each other.
	 *
	 * @param string               $register The register slug.
	 * @param string               $schema   The schema slug.
	 * @param array<string, mixed> $data     The row.
	 * @param string|null          $owner    The account that owns the row; null for the system.
	 *
	 * @return array{id: string, error: string} The new id, or '' with why the write failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-second-install-writes-nothing-req-exs-005
	 */
	public function create(string $register, string $schema, array $data, ?string $owner=null): array {
		$service = $this->objectService();
		if ($service === null) {
			return ['id' => '', 'error' => 'OpenRegister\'s object service is not available'];
		}

		$write = $this->draftedWrite(data: $data, owner: $owner);
		if ($write['error'] !== '') {
			return ['id' => '', 'error' => $write['error']];
		}

		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $register, schema: $schema),
			actor: new SaveActor(owner: $write['owner'])
		);
		return $this->createAsSystem(service: $service, write: new ExampleSetWrite(data: $write['data'], options: $options));
	}//end create()

	/**
	 * Save a new object as the system and answer its id, or why it was not written.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ExampleSetWrite           $write   The data and the save options.
	 *
	 * @return array{id: string, error: string}
	 */
	private function createAsSystem(ObjectOperationsInterface $service, ExampleSetWrite $write): array {
		try {
			$saved = self::saveAsSystem(service: $service, write: $write);
		} catch (Throwable $e) {
			return ['id' => '', 'error' => $e->getMessage()];
		}

		return $this->createdId(saved: $saved);
	}//end createAsSystem()

	/**
	 * Save an object as the system, with RBAC and multitenancy off.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ExampleSetWrite           $write   The data and the save options.
	 *
	 * @return mixed The saved object.
	 */
	private static function saveAsSystem(ObjectOperationsInterface $service, ExampleSetWrite $write): mixed {
		return $service->runAsSystem(
			fn () => $service->saveObject(object: $write->data, options: $write->options, _rbac: false, _multitenancy: false)
		);
	}//end saveAsSystem()

	/**
	 * The data and owner a write sends once a draft declaration is applied, or why the row may not be written.
	 *
	 * @param array<string, mixed> $data  The row.
	 * @param string|null          $owner The account that owns the row; null for the system.
	 *
	 * @return array{data: array<string, mixed>, owner: string|null, error: string}
	 */
	private function draftedWrite(array $data, ?string $owner): array {
		$draft = (new ExampleSetDraft())->split(data: $data);
		if ($draft['refusal'] !== '') {
			return ['data' => [], 'owner' => null, 'error' => $draft['refusal']];
		}

		if ($draft['owner'] === null) {
			return ['data' => $draft['data'], 'owner' => $owner, 'error' => ''];
		}

		if ($owner !== null) {
			return ['data' => [], 'owner' => null, 'error' => 'a draft names its own owner; it may not also name an owner from the cast'];
		}

		$data          = $draft['data'];
		$data['@self'] = ['status' => ObjectEntity::STATUS_DRAFT];
		return ['data' => $data, 'owner' => $draft['owner']->value(), 'error' => ''];
	}//end draftedWrite()

	/**
	 * The id of a written row, or why the write counts as failed.
	 *
	 * @param mixed $saved What the save handed back.
	 *
	 * @return array{id: string, error: string}
	 */
	private function createdId(mixed $saved): array {
		$id = $this->idOf(row: (array) $this->plain(row: $saved));
		if ($id === '') {
			return ['id' => '', 'error' => 'OpenRegister answered the write without an id'];
		}

		return ['id' => $id, 'error' => ''];
	}//end createdId()

	/**
	 * Save an existing row with new data; '' when saved, otherwise why not.
	 *
	 * @param ObjectRef            $ref  The register slug, the schema slug and the row's id.
	 * @param array<string, mixed> $data The whole row as it should be stored.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function update(ObjectRef $ref, array $data): string {
		$service = $this->objectService();
		if ($service === null) {
			return 'OpenRegister\'s object service is not available';
		}

		unset($data['@self'], $data['id']);
		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $ref->register, schema: $ref->schema),
			uuid: $ref->id
		);
		return $this->saveInDeclaredState(service: $service, write: new ExampleSetWrite(data: $data, options: $options));
	}//end update()

	/**
	 * Save an existing object as the system while its declared lifecycle state is entered, and answer why not.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ExampleSetWrite           $write   The data and the save options, naming the object's uuid.
	 *
	 * @return string Empty when written, otherwise why not.
	 */
	private function saveInDeclaredState(ObjectOperationsInterface $service, ExampleSetWrite $write): string {
		$uuid    = (string) $write->options->uuid;
		$actions = $this->lifecycleActions();
		$actions?->enterDeclaredState(uuid: $uuid);
		try {
			self::saveAsSystem(service: $service, write: $write);
		} catch (Throwable $e) {
			return $e->getMessage();
		} finally {
			$actions?->leaveDeclaredState(uuid: $uuid);
		}

		return '';
	}//end saveInDeclaredState()

	/**
	 * The owner of a stored object, or null when it cannot be read.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the object's id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function ownerOf(ObjectRef $ref): ?string {
		try {
			return $this->objectService()
				?->find(id: $ref->id, options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema), _rbac: false, _multitenancy: false)
				?->getOwner();
		} catch (Throwable) {
			return null;
		}
	}//end ownerOf()

	/**
	 * Hand a stored object to an account, as the system, through OpenRegister's audited ownership change.
	 *
	 * @param string $id    The object's id; OpenRegister finds its register and schema.
	 * @param string $owner The account.
	 *
	 * @return string '' when handed over, otherwise why not.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function assignOwner(string $id, string $owner): string {
		$service = $this->objectService();
		if ($service === null) {
			return 'OpenRegister\'s object service is not available';
		}

		$reassignment = new OwnershipReassignment(newOwner: $owner, cascade: false);
		try {
			$outcome = $service->runAsSystem(
				fn () => $this->container->get(ObjectOwnershipService::class)->reassign(identifiers: [$id], reassignment: $reassignment)
			);
		} catch (Throwable $e) {
			return $e->getMessage();
		}

		return implode('; ', array_column((array) ($outcome['failed'] ?? []), 'reason'));
	}//end assignOwner()

	/**
	 * The top-level properties a schema types as text only: a value of one that reads back as a structure (JSON text
	 * the register decodes on read) is to be written as text again. A translatable text is not one of them: it reads
	 * back as its language map, and sent as JSON text it would be stored as that text in every language.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-change-sends-a-text-property-as-text
	 */
	public function textProperties(string $register, string $schema): array {
		$entity = $this->schemaEntity(register: $register, schema: $schema);
		if ($entity === null) {
			return [];
		}

		$text = [];
		foreach (array_filter((array) $entity->getProperties(), 'is_array') as $name => $definition) {
			if ($this->isTextOnly(definition: $definition) === true) {
				$text[] = (string) $name;
			}
		}

		return $text;
	}//end textProperties()

	/**
	 * Whether a property definition types its value as text only (a nullable text included).
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return bool
	 */
	private function isTextOnly(array $definition): bool {
		// A translatable text reads back as a language map, which is its stored shape: not JSON text to encode.
		if (($definition['translatable'] ?? false) === true) {
			return false;
		}

		$type = (array) ($definition['type'] ?? []);
		return in_array('string', $type, true) === true && array_diff($type, ['string', 'null']) === [];
	}//end isTextOnly()

	/**
	 * The schema entity of a register and schema slug, or null when it cannot be read.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return Schema|null
	 */
	private function schemaEntity(string $register, string $schema): ?Schema {
		$service = $this->objectService();
		if ($service === null) {
			return null;
		}

		try {
			$service->setRegister(register: $register);
			$service->setSchema(schema: $schema);
			return $service->getCurrentSchemaEntity();
		} catch (Throwable) {
			return null;
		}
	}//end schemaEntity()

	/**
	 * What a schema lets an update change.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return array{appendOnly: bool, kept: array<int, string>, lenses: array<int, string>} Whether rows are never
	 *         updated, the fields kept as first written (readOnly, immutable), and the lens fields (never stored).
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-sends-only-what-the-schema-lets-a-write-change
	 */
	public function writeRules(string $register, string $schema): array {
		$rules  = ['appendOnly' => false, 'kept' => [], 'lenses' => []];
		$entity = $this->schemaEntity(register: $register, schema: $schema);
		if ($entity === null) {
			return $rules;
		}

		foreach ((array) $entity->getProperties() as $name => $definition) {
			if ($this->isKeptAsWritten(definition: $definition) === true) {
				$rules['kept'][] = (string) $name;
			}
		}

		$rules['appendOnly'] = $entity->isAppendOnly();
		$rules['lenses']     = array_keys($entity->getLenses());

		return $rules;
	}//end writeRules()

	/**
	 * Whether a property definition keeps its value as first written (readOnly or immutable).
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool
	 */
	private function isKeptAsWritten(mixed $definition): bool {
		return is_array($definition) === true
			&& (($definition['readOnly'] ?? false) === true || ($definition[Schema::IMMUTABLE_PROPERTY_KEYWORD] ?? false) === true);
	}//end isKeptAsWritten()

	/**
	 * The lifecycle action context, which tells the lifecycle guard that a write sets declared state; null when absent.
	 *
	 * @return DeclaredStateWritesInterface|null
	 */
	private function lifecycleActions(): ?DeclaredStateWritesInterface {
		try {
			$actions = $this->container->get(DeclaredStateWritesInterface::class);
		} catch (Throwable) {
			return null;
		}

		if ($actions instanceof DeclaredStateWritesInterface) {
			return $actions;
		}

		return null;
	}//end lifecycleActions()

	/**
	 * Delete one row the set's install record lists; '' when it is gone, otherwise why not.
	 *
	 * Removing an example set is an administrative act on data the set itself
	 * wrote, not a user deleting a record. So a row of a schema that declares
	 * `x-openregister-archival` is deleted through the system path the
	 * retention sweep uses (`_retentionSweep: true`), and, as on that path, a
	 * row under an active legal hold is never deleted. The remover is the only
	 * caller, and only with ids from the install record.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the row's id, as the install record holds it.
	 *
	 * @return string '' when the row is gone; otherwise the reason it stays.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-what-the-set-wrote-even-in-an-archival-schema-and-says-why-anything-stays-req-exs-022
	 */
	public function deleteRecorded(ObjectRef $ref): string {
		$service = $this->objectService();
		if ($service === null) {
			return 'OpenRegister\'s object service is not available';
		}

		$refusal = self::refusalBeforeDelete(read: $this->readBeforeDelete(service: $service, ref: $ref));
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->deleteFound(service: $service, ref: $ref);
	}//end deleteRecorded()

	/**
	 * What stops a recorded object being deleted: a failed read, or a legal hold. Empty when it is already gone.
	 *
	 * @param array{row: mixed, error: string} $read The read before the delete.
	 *
	 * @return string|null Null when the object may be deleted.
	 */
	private static function refusalBeforeDelete(array $read): ?string {
		if ($read['error'] !== '') {
			return $read['error'];
		}

		if ($read['row']?->hasActiveLegalHold() === true) {
			return 'it is under an active legal hold';
		}

		if ($read['row'] === null) {
			return '';
		}

		return null;
	}//end refusalBeforeDelete()

	/**
	 * The row a delete is about, null when OpenRegister says it is not there, or why it could not be read.
	 *
	 * Only a row OpenRegister says is not there is gone; a read that failed
	 * proves nothing, so the row stays in the record and the reason is named.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The register slug, the schema slug and the row's id.
	 *
	 * @return array{row: ObjectEntity|null, error: string}
	 */
	private function readBeforeDelete(ObjectOperationsInterface $service, ObjectRef $ref): array {
		try {
			$row = self::findUnscoped(service: $service, ref: $ref);
		} catch (DoesNotExistException) {
			return ['row' => null, 'error' => ''];
		} catch (Throwable $e) {
			$context = ['schema' => $ref->schema, 'id' => $ref->id, 'reason' => $e->getMessage()];
			$this->logger->warning('OpenRegister: example set read before delete failed', $context);
			return ['row' => null, 'error' => 'it could not be read: '.$e->getMessage()];
		}

		return ['row' => $row, 'error' => ''];
	}//end readBeforeDelete()

	/**
	 * Delete a row that was read, through the system path; '' when it is gone, otherwise why not.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The register slug, the schema slug and the row's id.
	 *
	 * @return string
	 */
	private function deleteFound(ObjectOperationsInterface $service, ObjectRef $ref): string {
		try {
			$deleted = self::deleteInSweep(service: $service, ref: $ref);
		} catch (Throwable $e) {
			$this->logger->warning('OpenRegister: example set delete failed', ['schema' => $ref->schema, 'id' => $ref->id, 'reason' => $e->getMessage()]);
			return $e->getMessage();
		}

		if ($deleted === false) {
			return 'OpenRegister did not delete it';
		}

		return '';
	}//end deleteFound()

	/**
	 * Delete one object with RBAC and multitenancy off, as a retention sweep does.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ObjectRef                 $ref     The object.
	 *
	 * @return bool Whether it was deleted.
	 */
	private static function deleteInSweep(ObjectOperationsInterface $service, ObjectRef $ref): bool {
		return $service->deleteObject(
			deletion: new ObjectDeletion(uuid: $ref->id, target: new ObjectFindTarget(register: $ref->register, schema: $ref->schema)),
			_rbac: false,
			_multitenancy: false,
			_retentionSweep: true
		);
	}//end deleteInSweep()

	/**
	 * The id OpenRegister gave a row, wherever it put it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id, or '' when the row names none.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function idOf(array $row): string {
		$self = [];
		if (is_array($row['@self'] ?? null) === true) {
			$self = $row['@self'];
		}

		foreach ([($self['id'] ?? null), ($self['uuid'] ?? null), ($row['id'] ?? null), ($row['uuid'] ?? null)] as $id) {
			if (is_string($id) === true && $id !== '') {
				return $id;
			}
		}

		return '';
	}//end idOf()

	/**
	 * The database id of a register, or null when the instance has none with that slug.
	 *
	 * @param string $register The register slug.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-register-or-schema-is-named-by-slug-and-written-as-its-id-req-exs-021
	 */
	public function registerId(string $register): ?int {
		$service = $this->objectService();
		if ($service === null) {
			return null;
		}

		try {
			$service->setRegister(register: $register);

			return $service->getRegister();
		} catch (Throwable) {
			return null;
		}
	}//end registerId()

	/**
	 * The database id of a schema inside a register, or null.
	 *
	 * The schema is looked for inside that register only, never across the instance.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-register-or-schema-is-named-by-slug-and-written-as-its-id-req-exs-021
	 */
	public function schemaId(string $register, string $schema): ?int {
		$service = $this->objectService();
		if ($service === null) {
			return null;
		}

		try {
			$service->setRegister(register: $register);
			$service->setSchema(schema: $schema);

			return $service->getSchema();
		} catch (Throwable) {
			return null;
		}
	}//end schemaId()

	/**
	 * A row as a plain array, or null when it is not one.
	 *
	 * @param mixed $row What OpenRegister handed over.
	 *
	 * @return array<string, mixed>|null
	 */
	private function plain(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end plain()

	/**
	 * OpenRegister's ObjectService, or null when it cannot be built.
	 *
	 * @return ObjectOperationsInterface|null
	 */
	private function objectService(): ?ObjectOperationsInterface {
		try {
			$service = $this->container->get(ObjectOperationsInterface::class);
		} catch (Throwable) {
			return null;
		}

		if ($service instanceof ObjectService) {
			return $service;
		}

		return null;
	}//end objectService()
}//end class
