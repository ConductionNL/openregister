<?php

declare(strict_types=1);

/**
 * DeletedObjectCaches Unit Tests.
 *
 * The cache invalidation after a soft delete: numeric register and schema ids are passed on,
 * anything else becomes null, and a failing cache handler is logged instead of thrown.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\DeletedObjectCaches;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Service\Object\DeletionStore;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DeletedObjectCaches.
 */
class DeletedObjectCachesTest extends TestCase {

	/**
	 * The cache handler the invalidation calls.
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
	 * The handler under test.
	 *
	 * @var DeletedObjectCaches
	 */
	private DeletedObjectCaches $caches;

	/**
	 * Wire the handler over a mocked cache handler and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->cacheHandler = $this->createMock(CacheHandlerInterface::class);
		$this->logger       = $this->createMock(LoggerInterface::class);

		$this->caches = new DeletedObjectCaches(
			store: new DeletionStore(
				objectEntityMapper: $this->createMock(MagicMapperInterface::class),
				cacheHandler: $this->cacheHandler
			),
			recording: new DeletionRecording(
				audit: new AuditRecording($this->createMock(AuditTrailMapperInterface::class), $this->logger),
				settingsService: $this->createMock(SettingsServiceInterface::class),
				attribution: new DeletionAttribution(
					$this->createMock(IUserSession::class),
					$this->createMock(OrganisationMapperInterface::class),
					$this->logger
				)
			)
		);
	}//end setUp()

	/**
	 * Build an object with the given register and schema values.
	 *
	 * @param string|null $register The register value.
	 * @param string|null $schema   The schema value.
	 *
	 * @return ObjectEntity
	 */
	private function entity(?string $register, ?string $schema): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('11111111-2222-3333-4444-555555555555');
		$entity->setRegister($register);
		$entity->setSchema($schema);
		return $entity;
	}//end entity()

	/**
	 * Numeric register and schema ids reach the cache handler as integers, with the soft_delete operation.
	 *
	 * @return void
	 */
	public function testNumericIdsArePassedAsIntegers(): void {
		$entity = $this->entity('7', '12');

		$this->cacheHandler->expects($this->once())
			->method('invalidateForObjectChange')
			->with($entity, 'soft_delete', 7, 12);
		$this->logger->expects($this->never())->method('warning');

		$this->caches->invalidate($entity);
	}//end testNumericIdsArePassedAsIntegers()

	/**
	 * A register or schema that is not numeric (a slug, or none) is passed as null.
	 *
	 * @return void
	 */
	public function testNonNumericIdsBecomeNull(): void {
		$entity = $this->entity('my-register', null);

		$this->cacheHandler->expects($this->once())
			->method('invalidateForObjectChange')
			->with($entity, 'soft_delete', null, null);

		$this->caches->invalidate($entity);
	}//end testNonNumericIdsBecomeNull()

	/**
	 * A failing cache handler is logged with the object's uuid and the reason, and not thrown.
	 *
	 * @return void
	 */
	public function testFailureIsLoggedNotThrown(): void {
		$entity = $this->entity('7', '12');

		$this->cacheHandler->method('invalidateForObjectChange')
			->willThrowException(new RuntimeException('cache down'));
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'[DeleteObject] Cache invalidation failed after a soft delete',
				[
					'uuid'      => '11111111-2222-3333-4444-555555555555',
					'exception' => 'cache down',
				]
			);

		$this->caches->invalidate($entity);
	}//end testFailureIsLoggedNotThrown()
}//end class
