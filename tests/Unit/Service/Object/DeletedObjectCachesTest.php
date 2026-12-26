<?php

/**
 * Unit test for the cache invalidation after a soft delete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\CascadeShapes;
use OCA\OpenRegister\Service\Object\DeletedObjectCaches;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Service\Object\DeletionStore;
use OCA\OpenRegister\Service\SettingsServiceInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A soft delete invalidates the object's caches with its numeric register and schema ids, and a
 * failing invalidation is logged as a warning instead of aborting the delete.
 */
#[CoversClass(DeletedObjectCaches::class)]
#[UsesClass(DeletionStore::class)]
#[UsesClass(DeletionRecording::class)]
#[UsesClass(AuditRecording::class)]
#[UsesClass(DeletionAttribution::class)]
#[UsesClass(CascadeShapes::class)]
class DeletedObjectCachesTest extends TestCase {

	/**
	 * The cache handler.
	 *
	 * @var CacheHandlerInterface&MockObject
	 */
	private CacheHandlerInterface&MockObject $cacheHandler;

	/**
	 * The logger behind the audit recording.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The unit under test.
	 *
	 * @var DeletedObjectCaches
	 */
	private DeletedObjectCaches $caches;

	/**
	 * Build the unit with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cacheHandler = $this->createMock(CacheHandlerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$store = new DeletionStore(
			objectEntityMapper: $this->createMock(MagicMapperInterface::class),
			cacheHandler: $this->cacheHandler
		);
		$recording = new DeletionRecording(
			audit: new AuditRecording(trail: $this->createMock(AuditTrailMapperInterface::class), logger: $this->logger),
			settingsService: $this->createMock(SettingsServiceInterface::class),
			attribution: new DeletionAttribution(
				userSession: $this->createMock(IUserSession::class),
				organisationMapper: $this->createMock(OrganisationMapperInterface::class),
				logger: $this->logger
			)
		);
		$this->caches = new DeletedObjectCaches(store: $store, recording: $recording);
	}//end setUp()

	/**
	 * Build an object entity with the given register and schema.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $register, string $schema): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('c0ffee00-0000-4000-8000-000000000001');
		$entity->setRegister($register);
		$entity->setSchema($schema);

		return $entity;
	}//end entity()

	/**
	 * Numeric register and schema ids are passed on as integers with the soft-delete operation.
	 *
	 * @return void
	 */
	public function testInvalidatesWithNumericIds(): void {
		$entity = $this->entity(register: '12', schema: '34');
		$this->cacheHandler->expects($this->once())
			->method('invalidateForObjectChange')
			->with($entity, 'soft_delete', 12, 34);
		$this->logger->expects($this->never())->method('warning');

		$this->caches->invalidate(entity: $entity);
	}//end testInvalidatesWithNumericIds()

	/**
	 * A register or schema given by slug is passed on as null.
	 *
	 * @return void
	 */
	public function testNonNumericIdsBecomeNull(): void {
		$entity = $this->entity(register: 'publicaties', schema: 'document');
		$this->cacheHandler->expects($this->once())
			->method('invalidateForObjectChange')
			->with($entity, 'soft_delete', null, null);

		$this->caches->invalidate(entity: $entity);
	}//end testNonNumericIdsBecomeNull()

	/**
	 * A failing invalidation is logged with the object's uuid and does not reach the caller.
	 *
	 * @return void
	 */
	public function testFailureIsLoggedNotThrown(): void {
		$this->cacheHandler->method('invalidateForObjectChange')
			->willThrowException(new \RuntimeException('cache down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'[DeleteObject] Cache invalidation failed after a soft delete',
				['uuid' => 'c0ffee00-0000-4000-8000-000000000001', 'exception' => 'cache down']
			);

		$this->caches->invalidate(entity: $this->entity(register: '1', schema: '2'));
	}//end testFailureIsLoggedNotThrown()
}//end class
