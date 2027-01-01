<?php

/**
 * Unit tests for the parts ExampleSetStore hands its calls to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCreate;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnership;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowWrites;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSchemaReads;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStoreParts;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValidation;
use OCA\OpenRegister\Service\ExampleSet\ObjectCheck;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The schema reads, ownership, validation and create parts, and the bundle that builds them.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetStoreParts::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSchemaReads::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnership::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValidation::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCreate::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowWrites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ObjectCheck::class)]
class ExampleSetStorePartsTest extends TestCase {

	/**
	 * An object service that knows register `zaken` (4) holding schema `zaak` (17), whose schema entity is given.
	 *
	 * @param Schema|null $entity The schema entity.
	 *
	 * @return ObjectOperationsInterface
	 */
	private function objects(?Schema $entity=null): ObjectOperationsInterface {
		$objects  = $this->createMock(ObjectOperationsInterface::class);
		$register = null;
		$objects->method('setRegister')->willReturnCallback(
			static function (mixed $slug) use (&$register, $objects): ObjectOperationsInterface {
				if ($slug !== 'zaken') {
					throw new RuntimeException('no register');
				}

				$register = $slug;
				return $objects;
			}
		);
		$objects->method('setSchema')->willReturnCallback(
			static function (mixed $slug) use ($objects): ObjectOperationsInterface {
				if ($slug !== 'zaak') {
					throw new RuntimeException('no schema');
				}

				return $objects;
			}
		);
		$objects->method('getRegister')->willReturn(4);
		$objects->method('getSchema')->willReturn(17);
		$objects->method('getCurrentSchemaEntity')->willReturn($entity);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return $objects;
	}//end objects()

	/**
	 * Register and schema ids come from their slugs; a miss or a missing object service is null.
	 *
	 * @return void
	 */
	public function testIdsComeFromTheSlugsAndAMissIsNull(): void {
		$reads = new ExampleSetSchemaReads(objectService: fn (): ObjectOperationsInterface => $this->objects());
		$none  = new ExampleSetSchemaReads(objectService: static fn (): ?ObjectOperationsInterface => null);

		$this->assertSame(4, $reads->registerId(register: 'zaken'));
		$this->assertSame(17, $reads->schemaId(register: 'zaken', schema: 'zaak'));
		$this->assertNull($reads->registerId(register: 'besluiten'));
		$this->assertNull($reads->schemaId(register: 'zaken', schema: 'besluit'));
		$this->assertNull($none->registerId(register: 'zaken'));
		$this->assertSame([], $none->textProperties(register: 'zaken', schema: 'zaak'));
		$this->assertSame(['appendOnly' => false, 'kept' => [], 'lenses' => []], $none->writeRules(register: 'zaken', schema: 'zaak'));
	}//end testIdsComeFromTheSlugsAndAMissIsNull()

	/**
	 * Text-only properties exclude translatable text, and the write rules name the kept fields and append-only.
	 *
	 * @return void
	 */
	public function testTheSchemaNamesItsTextPropertiesAndWriteRules(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title'   => ['type' => 'string'],
				'note'    => ['type' => ['string', 'null']],
				'label'   => ['type' => 'string', 'translatable' => true],
				'count'   => ['type' => 'integer', 'readOnly' => true],
				'created' => ['type' => 'string', Schema::IMMUTABLE_PROPERTY_KEYWORD => true],
			]
		);
		$schema->setAppendOnly(true);
		$reads = new ExampleSetSchemaReads(objectService: fn (): ObjectOperationsInterface => $this->objects(entity: $schema));

		$this->assertSame(['title', 'note', 'created'], $reads->textProperties(register: 'zaken', schema: 'zaak'));
		$rules = $reads->writeRules(register: 'zaken', schema: 'zaak');
		$this->assertTrue($rules['appendOnly']);
		$this->assertSame(['count', 'created'], $rules['kept']);
	}//end testTheSchemaNamesItsTextPropertiesAndWriteRules()

	/**
	 * Handing an object over runs as the system and answers the failure reasons; without a service it says so.
	 *
	 * @return void
	 */
	public function testAnOwnerIsHandedOverAsTheSystemAndFailuresAreNamed(): void {
		$grants = $this->createMock(ObjectGrantsInterface::class);
		$grants->expects($this->once())->method('reassign')->willReturn(['failed' => [['reason' => 'held'], ['reason' => 'gone']]]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectGrantsInterface::class)->willReturn($grants);

		$ownership = new ExampleSetOwnership(objectService: fn (): ObjectOperationsInterface => $this->objects(), container: $container);
		$none      = new ExampleSetOwnership(objectService: static fn (): ?ObjectOperationsInterface => null, container: $container);

		$this->assertSame('held; gone', $ownership->assignOwner(id: 'o-1', owner: 'jan'));
		$this->assertSame('OpenRegister\'s object service is not available', $none->assignOwner(id: 'o-1', owner: 'jan'));
		$this->assertNull($none->ownerOf(ref: new ObjectRef(register: 'zaken', schema: 'zaak', id: 'o-1')));
	}//end testAnOwnerIsHandedOverAsTheSystemAndFailuresAreNamed()

	/**
	 * The validator's verdict becomes the refusal; an unknown schema, a bad draft or a failing validator are refusals too.
	 *
	 * @return void
	 */
	public function testTheValidatorsVerdictBecomesTheRefusal(): void {
		$result = new \Opis\JsonSchema\ValidationResult(null);
		$validator = $this->createMock(ObjectValidatorInterface::class);
		$validator->method('validateWithPlannedAccounts')->willReturnOnConsecutiveCalls($result, $this->throwException(new RuntimeException('down')));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectValidatorInterface::class)->willReturn($validator);
		$validation = new ExampleSetValidation(
			schemas: new ExampleSetSchemaReads(objectService: fn (): ObjectOperationsInterface => $this->objects()),
			container: $container
		);
		$table = new RegisterSchemaRef(register: 'zaken', schema: 'zaak');

		$this->assertSame([], $validation->refusalsFor(table: $table, check: new ObjectCheck(object: ['title' => 'A'])));
		$this->assertSame(['the validator could not run: down'], $validation->refusalsFor(table: $table, check: new ObjectCheck(object: ['title' => 'A'])));
		$this->assertSame(
			['this instance has no schema "besluit" in a register "zaken"'],
			$validation->refusalsFor(table: new RegisterSchemaRef(register: 'zaken', schema: 'besluit'), check: new ObjectCheck(object: []))
		);
		$this->assertSame(['@self may declare status and owner only'], $validation->refusalsFor(table: $table, check: new ObjectCheck(object: ['@self' => ['x' => 1]])));
	}//end testTheValidatorsVerdictBecomesTheRefusal()

	/**
	 * A draft that names its own owner may not also name one from the cast, and a bad draft is refused before writing.
	 *
	 * @return void
	 */
	public function testACreateRefusesAContradictingOrBadDraftBeforeWriting(): void {
		$create = new ExampleSetCreate(writes: new ExampleSetRowWrites(objectService: static fn (): ?ObjectOperationsInterface => null));
		$draft  = ['title' => 'A', '@self' => ['status' => 'draft', 'owner' => 'portal:abc']];

		$table = new RegisterSchemaRef(register: 'zaken', schema: 'zaak');
		$this->assertSame(
			['id' => '', 'error' => 'a draft names its own owner; it may not also name an owner from the cast'],
			$create->create(table: $table, data: $draft, owner: 'jan')
		);
		$this->assertSame(['id' => '', 'error' => '@self status may only be "draft"'], $create->create(table: $table, data: ['@self' => ['status' => 'published']]));
		$this->assertSame(['id' => '', 'error' => 'OpenRegister\'s object service is not available'], $create->create(table: $table, data: $draft));
	}//end testACreateRefusesAContradictingOrBadDraftBeforeWriting()

	/**
	 * The bundle builds every part over one object service, and a container that cannot build it leaves the parts without one.
	 *
	 * @return void
	 */
	public function testTheBundleFetchesTheObjectServiceLazily(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->exactly(2))->method('get')->with(ObjectOperationsInterface::class)
			->willReturnOnConsecutiveCalls($this->throwException(new RuntimeException('no service')), new \stdClass());
		$parts = new ExampleSetStoreParts(container: $container, logger: $this->createMock(LoggerInterface::class));

		$this->assertNull($parts->schemas->registerId(register: 'zaken'));
		$this->assertNull($parts->schemas->registerId(register: 'zaken'));
	}//end testTheBundleFetchesTheObjectServiceLazily()
}//end class
