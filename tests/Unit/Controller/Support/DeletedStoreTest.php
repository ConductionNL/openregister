<?php

/**
 * Unit tests for DeletedStore and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Controller\Support\DeletedStoreMappers;
use OCA\OpenRegister\Controller\Support\DeletedStoreObjects;
use OCA\OpenRegister\Controller\Support\DeletedStoreTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 *
 * @covers \OCA\OpenRegister\Controller\Support\DeletedStore
 * @covers \OCA\OpenRegister\Controller\Support\DeletedStoreMappers
 * @covers \OCA\OpenRegister\Controller\Support\DeletedStoreObjects
 * @covers \OCA\OpenRegister\Controller\Support\DeletedStoreTrail
 */
class DeletedStoreTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$objectEntityMapper = $this->double(MagicMapperInterface::class);
		$registerMapper = $this->double(RegisterMapperInterface::class);
		$auditTrailMapper = $this->double(AuditTrailMapperInterface::class);
		$schemaMapper = $this->double(SchemaMapperInterface::class);
		$deletion = $this->double(DeletionServiceBundle::class);

		$services = new DeletedStore(
			mappers: new DeletedStoreMappers(
				objects: new DeletedStoreObjects(
					objectEntityMapper: $objectEntityMapper,
					registerMapper: $registerMapper
				),
				trail: new DeletedStoreTrail(
					auditTrailMapper: $auditTrailMapper,
					schemaMapper: $schemaMapper
				)
			),
			deletion: $deletion
		);

		$this->assertSame($objectEntityMapper, $services->objectEntityMapper);
		$this->assertSame($registerMapper, $services->registerMapper);
		$this->assertSame($auditTrailMapper, $services->auditTrailMapper);
		$this->assertSame($schemaMapper, $services->schemaMapper);
		$this->assertSame($deletion, $services->deletion);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$objectEntityMapper = $this->double(MagicMapperInterface::class);
		$registerMapper = $this->double(RegisterMapperInterface::class);
		$auditTrailMapper = $this->double(AuditTrailMapperInterface::class);
		$deletion = $this->double(DeletionServiceBundle::class);

		$services = new DeletedStore(
			mappers: new DeletedStoreMappers(
				objects: new DeletedStoreObjects(
					objectEntityMapper: $objectEntityMapper,
					registerMapper: $registerMapper
				),
				trail: new DeletedStoreTrail(
					auditTrailMapper: $auditTrailMapper
				)
			),
			deletion: $deletion
		);

		$this->assertNull($services->schemaMapper);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
