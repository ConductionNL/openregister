<?php

/**
 * Reading an object at a draft version through show(): a draft the caller may not see
 * answers like a missing object.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions/design.md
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
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * `GET .../{id}?version=<key>` on a draft the caller may not see (records-draft-versions 2.1).
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions/design.md
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftVersionRead::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRequestParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectShow::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ShowServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EmptyValueStripper::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ShownEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\VerbListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftAccess::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ObjectsControllerDraftVersionTest extends TestCase {

	private DraftService&MockObject $drafts;

	private ObjectService&MockObject $objectService;

	private ObjectsController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->drafts = $this->createMock(DraftService::class);
		$live = new ObjectEntity();
		$live->setUuid('obj-1');
		$live->setObject(['title' => 'Old title']);

		$this->objectService = $this->createMock(ObjectService::class);
		$this->objectService->method('find')->willReturn($live);

		$register = new Register();
		$register->setId(7);
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(4);
		$schema->setSlug('persoon');

		$this->objectService->method('getRegister')->willReturn(7);
		$this->objectService->method('getSchema')->willReturn(4);
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn($schema);

		$magicMapper = $this->createMock(MagicMapper::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => ($id === DraftService::class ? $this->drafts : $magicMapper)
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['users']);
		$groupManager->method('isAdmin')->willReturn(false);

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['version' => 'update-1']);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'version' ? 'update-1' : $default)
		);

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$container,
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$userSession,
			$groupManager,
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class),
			windowService: $this->createMock(DeletionWindowService::class)
		);
	}

	public function testADraftTheCallerMayNotSeeAnswersNotFound(): void {
		$this->drafts->expects($this->once())->method('find')
			->with(
				$this->callback(
					static fn (DraftAccess $access): bool => $access->object instanceof ObjectEntity && $access->schema instanceof Schema && $access->caller === 'bob'
				),
				'update-1'
			)
			->willReturn(null);
		$this->drafts->expects($this->never())->method('merged');

		$response = $this->controller->show('obj-1', 'zaken', 'persoon', $this->objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Not Found'], $response->getData());
	}

	public function testAVisibleDraftIsRenderedMergedAndStampedWithItsVersion(): void {
		$draft = new \OCA\OpenRegister\Db\DraftVersion();
		$draft->setName('Spelling fix');
		$draft->setBaseVersion('1.0.0');
		$this->drafts->expects($this->once())->method('find')->willReturn($draft);
		$this->drafts->expects($this->once())->method('merged')->willReturn(['title' => 'New title']);
		$this->objectService->method('renderEntity')->willReturnCallback(
			static function (ObjectEntity $entity): array {
				return ['title' => $entity->getObject()['title'], '@self' => ['id' => 'obj-1']];
			}
		);

		$response = $this->controller->show('obj-1', 'zaken', 'persoon', $this->objectService);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('New title', $response->getData()['title']);
		$this->assertSame(
			['key' => 'update-1', 'name' => 'Spelling fix', 'base' => '1.0.0'],
			$response->getData()['@self']['_version']
		);
	}
}//end class
