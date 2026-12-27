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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectOwnershipInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Service\Object\PlannedAccountsCheck;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidateObjectInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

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
	 * Reads rows.
	 *
	 * @var ExampleSetRowReads
	 */
	private readonly ExampleSetRowReads $reads;

	/**
	 * Creates and updates rows.
	 *
	 * @var ExampleSetRowWrites
	 */
	private readonly ExampleSetRowWrites $writes;

	/**
	 * Updates rows.
	 *
	 * @var ExampleSetRowUpdates
	 */
	private readonly ExampleSetRowUpdates $updates;

	/**
	 * Deletes rows.
	 *
	 * @var ExampleSetRowDeletes
	 */
	private readonly ExampleSetRowDeletes $deletes;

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
		$service       = fn (): ?ObjectOperationsInterface => $this->objectService();
		$this->reads   = new ExampleSetRowReads(objectService: $service, logger: $logger);
		$this->writes  = new ExampleSetRowWrites(objectService: $service);
		$this->updates = new ExampleSetRowUpdates(writes: $this->writes, container: $container);
		$this->deletes = new ExampleSetRowDeletes(reads: $this->reads, logger: $logger);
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
		return $this->reads->find(table: $table, filters: $filters);
	}//end find()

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
		$shape = new ExampleSetRowValues();
		foreach ([$where, []] as $filters) {
			$matching = array_filter(
				$this->find(table: $table, filters: $filters),
				fn (array $row): bool => $shape->rowMatches(row: $row, where: $where)
			);
			$found    = $shape->onePerId(rows: $matching);
			if ($found !== []) {
				return $found;
			}
		}

		return [];
	}//end rowsMatching()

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
		return (new ExampleSetRowValues())->rowMatches(row: $row, where: $where);
	}//end rowMatches()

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
		return $this->reads->row(ref: $ref);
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
		return $this->reads->readRow(ref: $ref);
	}//end readRow()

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
		return (new ExampleSetRowValues())->idOf(row: $row);
	}//end idOf()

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
		$write = $this->draftedWrite(data: $data, owner: $owner);
		if ($write['error'] !== '') {
			return ['id' => '', 'error' => $write['error']];
		}

		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $register, schema: $schema),
			actor: new SaveActor(owner: $write['owner'])
		);
		return $this->writes->create(write: new ExampleSetWrite(data: $write['data'], options: $options));
	}//end create()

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
		return $this->updates->update(ref: $ref, data: $data);
	}//end update()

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
		return $this->deletes->deleteRecorded(ref: $ref);
	}//end deleteRecorded()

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
				fn () => $this->container->get(ObjectOwnershipInterface::class)->reassign(identifiers: [$id], reassignment: $reassignment)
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
