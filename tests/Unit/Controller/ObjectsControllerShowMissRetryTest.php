<?php

/**
 * A miss on the object page is searched for across tables once, not twice.
 *
 * The show() action resolves an object that moved to another schema itself, in missedShow(),
 * with one cross-table search. So its scoped read passes ScopedObjectFindOptions, which tell find() not to retry a
 * uuid in the register's other schemas: that retry is a second search over the
 * same tables, and on an instance with many schemas it made a 404 slower than a
 * hit (openregister#22205).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Contract\ObjectFindOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\MovedObjectLookupInterface;
use OCA\OpenRegister\Service\Object\ScopedObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;

class ObjectsControllerShowMissRetryTest extends TestCase {

	/**
	 * Build the controller over the given object service and cross-table mapper.
	 *
	 * @param ObjectService&MockObject $objectService The object service.
	 * @param MagicMapper&MockObject   $magicMapper   The mapper the trash lookup uses.
	 * @param MovedObjectLookupInterface|null $movedLookup The moved-object lookup, when the test needs one.
	 *
	 * @return ObjectsController
	 */
	private function controller(ObjectService&MockObject $objectService, MagicMapper&MockObject $magicMapper, ?MovedObjectLookupInterface $movedLookup=null): ObjectsController {
		$register = new Register();
		$register->setId(7);
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(4);
		$schema->setSlug('persoon');
		$objectService->method('getRegister')->willReturn(7);
		$objectService->method('getSchema')->willReturn(4);
		$objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$objectService->method('getCurrentSchemaEntity')->willReturn($schema);

		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => (($id === MovedObjectLookupInterface::class && $movedLookup !== null) ? $movedLookup : $magicMapper)
		);

		$userSession = $this->createStub(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createStub(IUser::class));
		$groupManager = $this->createStub(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['users']);
		$groupManager->method('isAdmin')->willReturn(false);

		$request = $this->createStub(IRequest::class);
		$request->method('getParams')->willReturn([]);

		return ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createStub(IAppConfig::class),
			$this->createStub(IAppManager::class),
			$container,
			$this->createStub(RegisterMapper::class),
			$this->createStub(SchemaMapper::class),
			$this->createStub(AuditTrailMapper::class),
			$objectService,
			$userSession,
			$groupManager,
			$this->createStub(ExportService::class),
			$this->createStub(ImportService::class),
			$this->createStub(IEventDispatcher::class),
			$this->createStub(LoggerInterface::class),
			windowService: $this->createStub(DeletionWindowService::class)
		);
	}//end controller()

	/**
	 * The scoped read turns the register-wide retry off and keeps the URL scope.
	 *
	 * @return void
	 */
	public function testTheScopedReadAsksForNoSchemaRetry(): void {
		$seen = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options=null) use (&$seen): ?ObjectEntity {
				$seen = ['id' => $id, 'register' => $options?->register, 'schema' => $options?->schema, 'scoped' => $options instanceof ScopedObjectFindOptions];
				throw new DoesNotExistException('miss');
			}
		);
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->expects($this->once())->method('findAcross')->willReturn([]);

		$response = $this->controller(objectService: $objectService, magicMapper: $magicMapper)
			->show('00000000-0000-4000-8000-000000000000', 'zaken', 'persoon', $objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame('00000000-0000-4000-8000-000000000000', $seen['id']);
		$this->assertSame('zaken', $seen['register']);
		$this->assertSame('persoon', $seen['schema']);
		$this->assertTrue($seen['scoped'], 'a miss must not be searched for again in the register');
	}//end testTheScopedReadAsksForNoSchemaRetry()

	/**
	 * A live object of another schema that did not move from here is still a 404.
	 *
	 * The cross-table search of the miss finds it, but it never lived at this address, so the
	 * URL's register and schema bound the answer and nothing of the other object is shown.
	 *
	 * @return void
	 */
	public function testALiveObjectOfAnotherSchemaThatDidNotMoveAnswersNotFound(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('miss'));

		$other = new ObjectEntity();
		$other->setUuid('00000000-0000-4000-8000-000000000001');
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->expects($this->once())->method('findAcross')->willReturn(['object' => $other]);

		$movedLookup = $this->createMock(MovedObjectLookupInterface::class);
		$movedLookup->expects($this->once())->method('movedFrom')->willReturn(null);

		$response = $this->controller(objectService: $objectService, magicMapper: $magicMapper, movedLookup: $movedLookup)
			->show('00000000-0000-4000-8000-000000000001', 'zaken', 'persoon', $objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertStringContainsString('not found', (string)($response->getData()['error'] ?? ''));
		$this->assertArrayNotHasKey('@self', (array)$response->getData());
	}//end testALiveObjectOfAnotherSchemaThatDidNotMoveAnswersNotFound()

	/**
	 * The scoped options carry the same fields as the published options they extend.
	 *
	 * @return void
	 */
	public function testTheScopedOptionsKeepThePublishedFields(): void {
		$options = new ScopedObjectFindOptions(register: 'zaken', schema: 'persoon', extend: ['a'], render: false);

		$this->assertInstanceOf(ObjectFindOptions::class, $options);
		$this->assertSame('zaken', $options->register);
		$this->assertSame('persoon', $options->schema);
		$this->assertSame(['a'], $options->extend);
		$this->assertFalse($options->render);
		$this->assertTrue($options->audit);
	}//end testTheScopedOptionsKeepThePublishedFields()
}//end class
