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

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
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
	 * Answers register, schema and property questions.
	 *
	 * @var ExampleSetSchemaLookup
	 */
	private readonly ExampleSetSchemaLookup $lookup;

	/**
	 * Validates an object and reads and changes row owners.
	 *
	 * @var ExampleSetObjectAccess
	 */
	private readonly ExampleSetObjectAccess $access;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out ObjectOperationsInterface and ValidateObject.
	 * @param LoggerInterface    $logger    Logger.
	 *
	 * @return void
	 */
	public function __construct(
		ContainerInterface $container,
		LoggerInterface $logger,
	) {
		$this->lookup    = new ExampleSetSchemaLookup(container: $container);
		$this->access     = new ExampleSetObjectAccess(container: $container, lookup: $this->lookup);
		$service       = fn () => $this->lookup->service();
		$this->reads   = new ExampleSetRowReads(objectService: $service, logger: $logger);
		$this->writes  = new ExampleSetRowWrites(objectService: $service);
		$this->updates = new ExampleSetRowUpdates(writes: $this->writes, container: $container);
		$this->deletes = new ExampleSetRowDeletes(reads: $this->reads, logger: $logger);
	}//end __construct()

	/**
	 * Whether this instance has the register and the register carries the schema.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function offers(string $register, string $schema): bool {
		return $this->lookup->offers(register: $register, schema: $schema);
	}//end offers()

	/**
	 * What the schema's validator says about an object, without writing it; the refusals, none when it passes.
	 *
	 * @param RegisterSchemaRef $table The register slug and the schema slug.
	 * @param ObjectCheck $check The object and the account ids the set creates before it writes objects.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function refusalsFor(RegisterSchemaRef $table, ObjectCheck $check): array {
		return $this->access->refusalsFor(table: $table, check: $check);
	}//end refusalsFor()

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
	 * Create one row as the system; the new id, or '' with why the write failed.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 * @param array $data The row.
	 * @param ?string $owner The account that owns the row; null for the system.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function create(string $register, string $schema, array $data, ?string $owner=null): array {
		return $this->writes->createRow(register: $register, schema: $schema, data: $data, owner: $owner);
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
	 * The owner of a stored object, or null when it cannot be read.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the object's id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function ownerOf(ObjectRef $ref): ?string {
		return $this->access->ownerOf(ref: $ref);
	}//end ownerOf()

	/**
	 * Hand a stored object to an account through OpenRegister's audited ownership change; '' when handed over, otherwise why not.
	 *
	 * @param string $id The object's id; OpenRegister finds its register and schema.
	 * @param string $owner The account.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function assignOwner(string $id, string $owner): string {
		return $this->access->assignOwner(id: $id, owner: $owner);
	}//end assignOwner()

	/**
	 * The top-level properties a schema types as text only.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function textProperties(string $register, string $schema): array {
		return $this->lookup->textProperties(register: $register, schema: $schema);
	}//end textProperties()

	/**
	 * What a schema lets an update change: appendOnly, kept and lens fields.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function writeRules(string $register, string $schema): array {
		return $this->lookup->writeRules(register: $register, schema: $schema);
	}//end writeRules()

	/**
	 * The database id of a register, or null when the instance has none with that slug.
	 *
	 * @param string $register The register slug.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function registerId(string $register): ?int {
		return $this->lookup->registerId(register: $register);
	}//end registerId()

	/**
	 * The database id of a schema inside a register, or null.
	 *
	 * @param string $register The register slug.
	 * @param string $schema The schema slug.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function schemaId(string $register, string $schema): ?int {
		return $this->lookup->schemaId(register: $register, schema: $schema);
	}//end schemaId()

}//end class
