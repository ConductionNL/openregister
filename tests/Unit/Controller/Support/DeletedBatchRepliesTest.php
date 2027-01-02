<?php

/**
 * DeletedBatchReplies, DeletedStore::fullDeletedRow and DeletedDestructionSteps::purgeRequestFor:
 * the pieces the trash's restore and destroy controllers share.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the trash bin's shared replies and lookups.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DeletedAccess;
use OCA\OpenRegister\Controller\Support\DeletedBatchReplies;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedDestructionSteps;
use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Controller\Support\DeletedStoreMappers;
use OCA\OpenRegister\Controller\Support\DeletedStoreObjects;
use OCA\OpenRegister\Controller\Support\DeletedStoreTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindow;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\RenderObjectInterface;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for the trash's shared replies and lookups.
 */
class DeletedBatchRepliesTest extends TestCase {

	/**
	 * A row with this uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function row(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}

	public function testABatchReplyCountsTheUnfinishedAndTheMissingAsFailed(): void {
		$replies = new DeletedBatchReplies();

		$response = $replies->batchReply(
			ids: ['a', 'b', 'c', 'd'],
			objects: [self::row('a'), self::row('b'), self::row('c')],
			done: 2,
			doneKey: 'deleted'
		);

		$data = $response->getData();
		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($data['success']);
		$this->assertSame(2, $data['deleted']);
		$this->assertSame(1, $data['notFound']);
		$this->assertSame(2, $data['failed']);
		$this->assertArrayNotHasKey('restored', $data);
		$this->assertStringContainsString('Permanently deleted', $data['message']);
	}

	public function testABatchRestoreReportsUnderItsOwnKeyAndVerb(): void {
		$response = (new DeletedBatchReplies())->batchReply(
			ids: ['a', 'b'],
			objects: [self::row('a'), self::row('b')],
			done: 2,
			doneKey: 'restored'
		);

		$data = $response->getData();
		$this->assertSame(2, $data['restored']);
		$this->assertSame(0, $data['failed']);
		$this->assertSame(0, $data['notFound']);
		$this->assertStringContainsString('Restored', $data['message']);
	}

	public function testTheRefusalsCarryTheirStatus(): void {
		$replies = new DeletedBatchReplies();

		$this->assertSame(401, $replies->notAuthenticated()->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $replies->notAuthenticated()->getData());
		$this->assertSame(400, $replies->noObjectIdsProvided()->getStatus());
		$this->assertSame(['error' => 'No object IDs provided'], $replies->noObjectIdsProvided()->getData());
	}

	/**
	 * The services over this object mapper, window service and authorizer.
	 *
	 * @param MagicMapperInterface             $objects    The object mapper.
	 * @param DeletionWindowService            $window     The window service.
	 * @param DeletedObjectAuthorizerInterface $authorizer The authorizer.
	 *
	 * @return DeletedControllerServices
	 */
	private function services(
		MagicMapperInterface $objects,
		DeletionWindowService $window,
		DeletedObjectAuthorizerInterface $authorizer
	): DeletedControllerServices {
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();

		return new DeletedControllerServices(
			store: new DeletedStore(
				mappers: new DeletedStoreMappers(
					objects: new DeletedStoreObjects(
						objectEntityMapper: $objects,
						registerMapper: $this->createMock(RegisterMapperInterface::class)
					),
					trail: new DeletedStoreTrail(
						auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class)
					)
				),
				deletion: new DeletionServiceBundle(
					window: $window,
					destroyRight: $blank(DestroyRightService::class),
					clock: $blank(RetentionClockService::class),
					destruction: $blank(DestructionServices::class)
				)
			),
			access: new DeletedAccess(
				authorizer: $authorizer,
				renderObject: $this->createMock(RenderObjectInterface::class),
				userSession: $this->createMock(IUserSession::class)
			)
		);
	}

	public function testTheFullRowIsReadWithDeletedRowsIncludedAndNoContext(): void {
		$row = self::row('u-1');
		/** @var MagicMapperInterface&MockObject $objects */
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->once())->method('find')
			->with('u-1', null, null, true)
			->willReturn($row);

		$services = $this->services(
			$objects,
			$this->createMock(DeletionWindowService::class),
			$this->createMock(DeletedObjectAuthorizerInterface::class)
		);

		$this->assertSame($row, $services->store->fullDeletedRow(uuid: 'u-1'));
	}

	public function testAPurgeRequestCarriesTheSchemaTheWindowAndTheWaiver(): void {
		$row    = self::row('u-2');
		$schema = new Schema();
		$window = (new ReflectionClass(DeletionWindow::class))->newInstanceWithoutConstructor();

		$authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$authorizer->method('resolveSchema')->with($row)->willReturn($schema);

		$windows = $this->createMock(DeletionWindowService::class);
		$windows->expects($this->once())->method('windowOf')
			->with($this->callback(static fn (DeletionWindowQuery $q): bool => $q->object === $row && $q->schema === $schema))
			->willReturn($window);

		$steps = new DeletedDestructionSteps(
			services: $this->services($this->createMock(MagicMapperInterface::class), $windows, $authorizer)
		);

		$purge = $steps->purgeRequestFor(object: $row, force: true);
		$this->assertSame($row, $purge->object);
		$this->assertSame($schema, $purge->schema);
		$this->assertSame($window, $purge->window);
		$this->assertTrue($purge->force);
	}
}
