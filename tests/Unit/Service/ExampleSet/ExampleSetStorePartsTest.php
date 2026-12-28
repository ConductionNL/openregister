<?php

/**
 * The parts ExampleSetStore is split into each do their own share.
 *
 * ExampleSetStoreTest checks the store as a whole; these tests check each part on its own, so a
 * broken part fails here and names itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDraftedCreate;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnership;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRefusals;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowWrites;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSchemaFacts;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSchemaQueries;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStoreWiring;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWrite;
use OCA\OpenRegister\Service\ExampleSet\ObjectCheck;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Tests\Support\RealObjectEntity;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDraftedCreate::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnership::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRefusals::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowChanges::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSchemaFacts::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSchemaQueries::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetStoreWiring::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ObjectCheck::class)]
class ExampleSetStorePartsTest extends TestCase {

	/**
	 * A plain row is created as written; a draft is written in status draft for its own scoped owner.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function testADraftedCreateWritesPlainRowsAsTheyAreAndDraftsForTheirOwner(): void {
		$sent   = [];
		$writes = $this->createMock(ExampleSetRowWrites::class);
		$writes->method('create')->willReturnCallback(static function (ExampleSetWrite $write) use (&$sent): array {
			$sent[] = $write;
			return ['id' => 'row-'.count($sent), 'error' => ''];
		});
		$creates = new ExampleSetDraftedCreate(writes: $writes);
		$table   = new RegisterSchemaRef(register: 'dossiq', schema: 'case');

		$this->assertSame(['id' => 'row-1', 'error' => ''], $creates->create(table: $table, row: ['data' => ['title' => 'T'], 'owner' => 'sanne']));
		$this->assertSame(['title' => 'T'], $sent[0]->data);
		$this->assertSame('sanne', $sent[0]->options->actor->owner);
		$this->assertSame('dossiq', $sent[0]->options->target->register);
		$this->assertSame('case', $sent[0]->options->target->schema);

		$draft = ['title' => 'T', '@self' => ['status' => 'draft', 'owner' => 'portal:sanne.devries']];
		$this->assertSame(['id' => 'row-2', 'error' => ''], $creates->create(table: $table, row: ['data' => $draft, 'owner' => null]));
		$this->assertSame(['title' => 'T', '@self' => ['status' => 'draft']], $sent[1]->data);
		$this->assertNotNull($sent[1]->options->actor->owner);
		$this->assertNotSame('sanne', $sent[1]->options->actor->owner);
	}//end testADraftedCreateWritesPlainRowsAsTheyAreAndDraftsForTheirOwner()

	/**
	 * A draft that also gets an owner from the cast, or a faulty draft, is refused and nothing is written.
	 */
	public function testADraftedCreateRefusesATwiceOwnedOrFaultyDraft(): void {
		$writes = $this->createMock(ExampleSetRowWrites::class);
		$writes->expects($this->never())->method('create');
		$creates = new ExampleSetDraftedCreate(writes: $writes);
		$table   = new RegisterSchemaRef(register: 'dossiq', schema: 'case');

		$twice = $creates->create(table: $table, row: ['data' => ['@self' => ['status' => 'draft', 'owner' => 'portal:x']], 'owner' => 'sanne']);
		$this->assertSame('', $twice['id']);
		$this->assertStringContainsString('may not also name an owner', $twice['error']);

		$faulty = $creates->create(table: $table, row: ['data' => ['@self' => ['status' => 'published']], 'owner' => null]);
		$this->assertSame('', $faulty['id']);
		$this->assertStringContainsString('@self status may only be', $faulty['error']);
	}//end testADraftedCreateRefusesATwiceOwnedOrFaultyDraft()

	/**
	 * The owner is read without RBAC; a failing read is null.
	 */
	public function testOwnershipReadsTheOwnerAndAFailureIsNull(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnOnConsecutiveCalls(
			RealObjectEntity::fromSerialised(['@self' => ['id' => 'case-1', 'owner' => 'daan']]),
			$this->throwException(new \RuntimeException('gone'))
		);
		$ownership = new ExampleSetOwnership(service: static fn () => $objects, container: $this->createMock(ContainerInterface::class));
		$ref       = new ObjectRef(id: 'case-1', register: 'dossiq', schema: 'case');

		$this->assertSame('daan', $ownership->ownerOf(ref: $ref));
		$this->assertNull($ownership->ownerOf(ref: $ref));
	}//end testOwnershipReadsTheOwnerAndAFailureIsNull()

	/**
	 * A hand-over runs as the system and names each failure; without an object service it says so.
	 */
	public function testOwnershipHandsOverAsTheSystemAndNamesWhatFailed(): void {
		$owners = $this->createMock(ObjectOwnershipService::class);
		$owners->method('reassign')->willReturnOnConsecutiveCalls(
			['failed' => []],
			['failed' => [['reason' => 'locked'], ['reason' => 'archived']]]
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($owners);
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->exactly(2))->method('runAsSystem')->willReturnCallback(static fn (callable $operation) => $operation());

		$ownership = new ExampleSetOwnership(service: static fn () => $objects, container: $container);
		$this->assertSame('', $ownership->assignOwner(id: 'case-1', owner: 'sanne'));
		$this->assertSame('locked; archived', $ownership->assignOwner(id: 'case-1', owner: 'sanne'));

		$none = new ExampleSetOwnership(service: static fn () => null, container: $container);
		$this->assertSame('OpenRegister\'s object service is not available', $none->assignOwner(id: 'case-1', owner: 'sanne'));
	}//end testOwnershipHandsOverAsTheSystemAndNamesWhatFailed()

	/**
	 * A valid object has no refusals; an unknown schema, a validation error and a validator fault each give one.
	 */
	public function testRefusalsComeFromTheSchemaLookupAndTheValidator(): void {
		$validator = $this->createMock(ValidateObject::class);
		$validator->method('validateWithPlannedAccounts')->willReturnOnConsecutiveCalls(
			new ValidationResult(null),
			$this->createMock(ValidationResult::class),
			$this->throwException(new \RuntimeException('boom'))
		);
		$validator->method('generateErrorMessage')->willReturn('title is required');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($validator);
		$refusals = new ExampleSetRefusals(
			schemaId: static fn (string $register, string $schema): ?int => $schema === 'case' ? 7 : null,
			container: $container
		);
		$case  = new RegisterSchemaRef(register: 'dossiq', schema: 'case');
		$check = new ObjectCheck(object: ['title' => 'T']);

		$this->assertSame([], $refusals->refusalsFor(table: $case, check: $check));
		$this->assertSame(['title is required'], $refusals->refusalsFor(table: $case, check: $check));
		$this->assertSame(['the validator could not run: boom'], $refusals->refusalsFor(table: $case, check: $check));
		$this->assertSame(
			['this instance has no schema "nope" in a register "dossiq"'],
			$refusals->refusalsFor(table: new RegisterSchemaRef(register: 'dossiq', schema: 'nope'), check: $check)
		);
		$this->assertSame(
			['@self status may only be "draft"'],
			$refusals->refusalsFor(table: $case, check: new ObjectCheck(object: ['@self' => ['status' => 'published']]))
		);
	}//end testRefusalsComeFromTheSchemaLookupAndTheValidator()

	/**
	 * Text-only properties are the plain string ones; translatable and mixed types are not.
	 */
	public function testSchemaFactsListTheTextOnlyPropertiesAndTheIds(): void {
		$schema = new Schema();
		$schema->setProperties([
			'title'   => ['type' => 'string'],
			'note'    => ['type' => ['string', 'null']],
			'name'    => ['type' => 'string', 'translatable' => true],
			'count'   => ['type' => 'integer'],
			'either'  => ['type' => ['string', 'integer']],
		]);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('setRegister')->willReturnCallback(function (mixed $register) use ($objects): ObjectService {
			if ($register !== 'dossiq') {
				throw new \RuntimeException('no such register');
			}

			return $objects;
		});
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('getCurrentSchemaEntity')->willReturn($schema);
		$objects->method('getRegister')->willReturn(3);
		$objects->method('getSchema')->willReturn(9);
		$facts = new ExampleSetSchemaFacts(service: static fn () => $objects);

		$this->assertSame(['title', 'note'], $facts->textProperties(register: 'dossiq', schema: 'case'));
		$this->assertSame([], $facts->textProperties(register: 'nope', schema: 'case'));
		$this->assertSame(['appendOnly' => false, 'kept' => [], 'lenses' => []], $facts->writeRules(register: 'nope', schema: 'case'));
		$this->assertSame(3, $facts->registerId(register: 'dossiq'));
		$this->assertSame(9, $facts->schemaId(register: 'dossiq', schema: 'case'));
		$this->assertNull($facts->schemaId(register: 'nope', schema: 'case'));

		$none = new ExampleSetSchemaFacts(service: static fn () => null);
		$this->assertNull($none->registerId(register: 'dossiq'));
		$this->assertSame([], $none->textProperties(register: 'dossiq', schema: 'case'));
	}//end testSchemaFactsListTheTextOnlyPropertiesAndTheIds()

	/**
	 * The query side looks schemas up through its facts, so a refusal for an unknown schema comes from the same lookup.
	 */
	public function testTheSchemaQueriesShareOneLookup(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willThrowException(new \RuntimeException('no such schema'));
		$queries = new ExampleSetSchemaQueries(service: static fn () => $objects, container: $this->createMock(ContainerInterface::class));

		$this->assertNull($queries->facts->schemaId(register: 'dossiq', schema: 'case'));
		$this->assertSame(
			['this instance has no schema "case" in a register "dossiq"'],
			$queries->refusals->refusalsFor(table: new RegisterSchemaRef(register: 'dossiq', schema: 'case'), check: new ObjectCheck(object: []))
		);
	}//end testTheSchemaQueriesShareOneLookup()

	/**
	 * The row side refuses a write when there is no object service, and reads through the same service.
	 */
	public function testTheRowChangesRefuseWithoutAnObjectService(): void {
		$wiring = new ExampleSetStoreWiring(container: $this->createMock(ContainerInterface::class), logger: $this->createMock(LoggerInterface::class));
		$rows   = new ExampleSetRowChanges(service: static fn () => null, wiring: $wiring);

		$created = $rows->create(table: new RegisterSchemaRef(register: 'dossiq', schema: 'case'), row: ['data' => ['title' => 'T'], 'owner' => null]);
		$this->assertSame('', $created['id']);
		$this->assertNotSame('', $created['error']);
		$this->assertNull($rows->reads->row(ref: new ObjectRef(id: 'case-1', register: 'dossiq', schema: 'case')));
	}//end testTheRowChangesRefuseWithoutAnObjectService()
}//end class
