<?php

/**
 * DeleteObject cascade edge tests: unusable cascade values are skipped, an
 * integrity-governed delete with nothing to cascade carries no cascade
 * context, and a failed cache invalidation after a cascaded soft delete is
 * logged without undoing the delete.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionIntegrity;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Cascade edge tests for DeleteObject::deleteObject.
 */
class DeleteObjectCascadeEdgeTest extends TestCase {

	private MagicMapper&MockObject $objectMapper;

	private ReferentialIntegrityService&MockObject $integrity;

	private CacheHandler&MockObject $cache;

	private LoggerInterface&MockObject $logger;

	private Register $register;

	private Schema $parentSchema;

	private Schema $childSchema;

	/**
	 * Every applyDeletionActions call, as [analysis, origin].
	 *
	 * @var list<array{0: DeletionAnalysis, 1: CascadeDeleteOrigin}>
	 */
	private array $applied = [];

	/**
	 * The child uuids looked up.
	 *
	 * @var list<string>
	 */
	private array $lookups = [];

	protected function setUp(): void {
		parent::setUp();
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->integrity    = $this->createMock(ReferentialIntegrityService::class);
		$this->cache        = $this->createMock(CacheHandler::class);
		$this->logger       = $this->createMock(LoggerInterface::class);

		$this->register = new Register();
		$this->register->setId(1);
		$this->parentSchema = new Schema();
		$this->parentSchema->setId(10);
		$this->parentSchema->setSlug('parent');
		$this->parentSchema->setProperties(['kid' => ['cascade' => true, '$ref' => '#/components/schemas/kid']]);
		$this->childSchema = new Schema();
		$this->childSchema->setId(20);
		$this->childSchema->setSlug('kid');

		$this->objectMapper->method('update')->willReturnArgument(0);
		$this->integrity->method('cascadePropertyTable')->willReturn(new RegisterSchema(register: $this->register, schema: $this->childSchema));
		$this->integrity->method('applyDeletionActions')->willReturnCallback(
			function (DeletionAnalysis $analysis, CascadeDeleteOrigin $origin): array {
				$this->applied[] = [$analysis, $origin];
				return ['retained' => []];
			}
		);
		$this->objectMapper->method('find')->willReturnCallback(
			function (string|int $identifier): ObjectEntity {
				$this->lookups[] = (string) $identifier;
				return $this->entity(uuid: (string) $identifier, schema: '20');
			}
		);
	}//end setUp()

	private function entity(string $uuid, string $schema, ?array $object = null): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('1');
		$entity->setSchema($schema);
		$entity->setOwner('owner');
		if ($object !== null) {
			$entity->setObject($object);
		}

		return $entity;
	}//end entity()

	/**
	 * Delete the parent holding this `kid` value.
	 *
	 * @param mixed $kid The parent's cascade property value.
	 */
	private function deleteParentWith(mixed $kid): bool {
		$parent = $this->entity(uuid: 'parent-uuid', schema: '10', object: ['kid' => $kid]);
		$this->objectMapper->method('findAcrossAllSources')->willReturn(
			['object' => $parent, 'register' => $this->register, 'schema' => $this->parentSchema]
		);
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => false]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));

		$handler = new DeleteObject(
			store: new \OCA\OpenRegister\Service\Object\DeletionStore(
				objectEntityMapper: $this->objectMapper,
				cacheHandler: $this->cache
			),
			recording: new \OCA\OpenRegister\Service\Object\DeletionRecording(
				audit: new AuditRecording($this->createMock(AuditTrailMapper::class), $this->logger),
				settingsService: $settings,
				attribution: new DeletionAttribution($userSession, $this->createMock(OrganisationMapper::class), $this->createMock(LoggerInterface::class))
			),
			checks: new \OCA\OpenRegister\Service\Object\DeletionChecks(
				integrity: new DeletionIntegrity($this->integrity, $this->createMock(IDBConnection::class)),
				rowRules: new DeleteRowRules($this->createMock(PermissionHandlerInterface::class), $container)
			)
		);

		return $handler->deleteObject(new DeletionRequest(register: 1, schema: 10, uuid: 'parent-uuid'), true, true);
	}//end deleteParentWith()

	public function testUnusableCascadeValuesAreSkippedAndAFailedCacheInvalidationIsOnlyLogged(): void {
		$this->integrity->method('hasIncomingOnDeleteReferences')->willReturn(false);
		$this->cache->method('invalidateForObjectChange')->willReturnCallback(
			static function (ObjectEntity $object, string $operation): void {
				if ($object->getUuid() === 'child-uuid' && $operation === 'soft_delete') {
					throw new \Exception('cache down');
				}
			}
		);
		$cacheWarnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$cacheWarnings): void {
				if ($message === '[DeleteObject] Cache invalidation failed after a soft delete') {
					$cacheWarnings[] = $context;
				}
			}
		);

		$this->assertTrue($this->deleteParentWith([['nested'], '', null, 'child-uuid']));

		$this->assertSame([['uuid' => 'child-uuid', 'exception' => 'cache down']], $cacheWarnings);
		$this->assertSame(['child-uuid'], $this->lookups);
		$this->assertCount(1, $this->applied);
		$this->assertSame(['child-uuid'], array_column($this->applied[0][0]->cascadeTargets, 'objectUuid'));
	}//end testUnusableCascadeValuesAreSkippedAndAFailedCacheInvalidationIsOnlyLogged()

	public function testAGovernedDeleteWithNothingToCascadeCarriesNoCascadeContext(): void {
		$this->integrity->method('hasIncomingOnDeleteReferences')->willReturn(true);
		$this->integrity->method('canDelete')->willReturn(DeletionAnalysis::empty());

		$this->assertTrue($this->deleteParentWith(null));

		$this->assertSame([], $this->lookups);
		$this->assertCount(1, $this->applied);
		$this->assertSame([], $this->applied[0][0]->cascadeTargets);
	}//end testAGovernedDeleteWithNothingToCascadeCarriesNoCascadeContext()
}//end class
