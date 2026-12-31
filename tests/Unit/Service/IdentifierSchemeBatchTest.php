<?php

/**
 * IdentifierSchemeBatch walks a scheme migration run one batch at a time.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\IdentifierSchemeRun;
use OCA\OpenRegister\Db\IdentifierSchemeRunMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ForeignIdentifierRegistry;
use OCA\OpenRegister\Service\IdentifierSchemeBatch;
use OCA\OpenRegister\Service\IdentifierSchemeCarryOver;
use OCA\OpenRegister\Service\IdentifierSchemeMigrationRequest;
use OCA\OpenRegister\Service\IdentifierSchemeMigrationStores;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierSchemeBatchTest extends TestCase {

	private IdentifierSchemeRunMapper&MockObject $runs;

	private SchemaMapperInterface&MockObject $schemas;

	private ObjectOperationsInterface&MockObject $objects;

	private IdentifierSchemeBatch $batch;

	protected function setUp(): void {
		$this->runs    = $this->createMock(originalClassName: IdentifierSchemeRunMapper::class);
		$this->schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$this->objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);

		$stores = new IdentifierSchemeMigrationStores(runs: $this->runs, schemas: $this->schemas, objects: $this->objects);
		$carry  = new IdentifierSchemeCarryOver(
			foreignIds: $this->createMock(originalClassName: ForeignIdentifierRegistry::class),
			sequences: $this->createMock(originalClassName: RunningNumbersInterface::class),
			config: $this->createMock(originalClassName: IConfig::class)
		);

		$this->batch = new IdentifierSchemeBatch(stores: $stores, carryOver: $carry);
	}//end setUp()

	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setId(9);
		$schema->setProperties(
			[
				'identifier' => ['type' => 'string', 'x-openregister-generated' => ['sequence' => 'case', 'format' => 'Z-{year}-{seq:5}']],
			]
		);

		return $schema;
	}//end schema()

	private static function aRun(int $processed=0): IdentifierSchemeRun {
		$run = new IdentifierSchemeRun();
		$run->setRegisterId(3);
		$run->setSchemaId(9);
		$run->setProperty('identifier');
		$run->setPreviousFormat('Z-{seq:4}');
		$run->setProcessed($processed);
		$run->setRewritten(0);
		$run->setSkipped(0);
		$run->setFailed(0);

		return $run;
	}//end aRun()

	private static function object(string $identifier): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject(['identifier' => $identifier]);

		return $object;
	}//end object()

	public function testSequenceOfNamesTheCounterOfTheCurrentFormat(): void {
		$this->schemas->method('find')->with(9)->willReturn(self::schema());

		$request = new IdentifierSchemeMigrationRequest(registerId: 3, schemaId: 9, property: 'identifier', previousFormat: 'Z-{seq:4}');

		$this->assertSame(expected: 'case', actual: $this->batch->sequenceOf(request: $request));
	}//end testSequenceOfNamesTheCounterOfTheCurrentFormat()

	public function testSequenceOfRefusesAPreviousFormatEqualToTheCurrentOne(): void {
		$this->schemas->method('find')->willReturn(self::schema());

		$request = new IdentifierSchemeMigrationRequest(registerId: 3, schemaId: 9, property: 'identifier', previousFormat: 'Z-{year}-{seq:5}');

		$this->expectException(exception: InvalidArgumentException::class);
		$this->batch->sequenceOf(request: $request);
	}//end testSequenceOfRefusesAPreviousFormatEqualToTheCurrentOne()

	public function testPopulationCountsTheObjectsOfTheRunsRegisterAndSchema(): void {
		$this->objects->expects($this->once())
			->method('count')
			->with(['filters' => ['register' => 3, 'schema' => 9]])
			->willReturn(42);

		$this->assertSame(expected: 42, actual: $this->batch->population(run: self::aRun()));
	}//end testPopulationCountsTheObjectsOfTheRunsRegisterAndSchema()

	public function testPopulationIsZeroWhenTheObjectsCannotBeCounted(): void {
		$this->objects->method('count')->willThrowException(new RuntimeException('no table'));

		$this->assertSame(expected: 0, actual: $this->batch->population(run: self::aRun()));
	}//end testPopulationIsZeroWhenTheObjectsCannotBeCounted()

	public function testNextIsFalseAndStoresNothingWhenNoObjectIsLeft(): void {
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->method('findAll')->willReturn([]);
		$this->runs->expects($this->never())->method('update');

		$this->assertFalse(condition: $this->batch->next(run: self::aRun(processed: 7), batchSize: 5));
	}//end testNextIsFalseAndStoresNothingWhenNoObjectIsLeft()

	public function testNextReadsTheBatchAfterTheProcessedObjectsInIdOrderWithoutRbac(): void {
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->expects($this->once())
			->method('findAll')
			->with(
				[
					'limit'   => 5,
					'offset'  => 7,
					'sort'    => ['id' => 'ASC'],
					'filters' => ['register' => 3, 'schema' => 9],
				],
				false,
				false
			)
			->willReturn([]);

		$this->batch->next(run: self::aRun(processed: 7), batchSize: 5);
	}//end testNextReadsTheBatchAfterTheProcessedObjectsInIdOrderWithoutRbac()

	public function testNextSkipsObjectsWithoutAnOldValueOrWithAnUnreadableOne(): void {
		$this->schemas->method('find')->willReturn(self::schema());
		$run = self::aRun(processed: 2);

		$this->objects->method('findAll')->willReturn(
			[self::object(identifier: ''), self::object(identifier: 'not-an-identifier'), 'not an entity', null]
		);
		$this->runs->expects($this->once())->method('update')->with($run);

		$this->assertTrue(condition: $this->batch->next(run: $run, batchSize: 10));
		$this->assertSame(expected: 4, actual: $run->getProcessed());
		$this->assertSame(expected: 2, actual: $run->getSkipped());
		$this->assertSame(expected: 0, actual: $run->getRewritten());
		$this->assertSame(expected: 0, actual: $run->getFailed());
	}//end testNextSkipsObjectsWithoutAnOldValueOrWithAnUnreadableOne()
}//end class
