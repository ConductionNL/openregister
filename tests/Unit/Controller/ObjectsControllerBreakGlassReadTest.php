<?php

/**
 * Emergency access on one record opens the single read: show() asks the
 * permission handler after a scoped miss, only for a schema that declares
 * break glass, and a refusal stays the miss it was.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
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
use OCA\OpenRegister\Service\Object\MovedObjectLookupInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver;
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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class ObjectsControllerBreakGlassReadTest extends TestCase {

	private ObjectService&MockObject $objectService;

	private PermissionHandlerInterface&MockObject $permissions;

	private Schema $schema;

	private ?PartyRelationshipGrantResolver $relationships = null;

	private ObjectsController $controller;

	/** @var array<int, array{0: string, 1: bool, 2: bool}> */
	private array $finds = [];

	protected function setUp(): void {
		parent::setUp();

		$this->schema = new Schema();
		$this->schema->setId(4);
		$this->schema->setSlug('dossier');
		$register = new Register();
		$register->setId(7);
		$register->setSlug('zaken');

		$this->objectService = $this->createMock(ObjectService::class);
		$this->objectService->method('find')->willReturnCallback(
			function (string $id, $options, bool $_rbac = true, bool $_multitenancy = true) {
				$this->finds[] = [$id, $_rbac, $_multitenancy];
				if ($_rbac === false) {
					$entity = new ObjectEntity();
					$entity->setUuid($id);
					$entity->setRegister('7');
					$entity->setSchema('4');
					$entity->setOwner('admin');

					return $entity;
				}

				throw new DoesNotExistException('not for you');
			}
		);
		$this->objectService->method('getRegister')->willReturn(7);
		$this->objectService->method('getSchema')->willReturn(4);
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturnCallback(fn (): Schema => $this->schema);

		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$lookup = $this->createMock(MovedObjectLookupInterface::class);
		$lookup->method('movedFrom')->willReturn(null);
		$magicMapper = $this->createMock(MagicMapper::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => match ($id) {
				PermissionHandlerInterface::class => $this->permissions,
				PartyRelationshipGrantResolver::class => ($this->relationships ?? $magicMapper),
				MovedObjectLookupInterface::class => $lookup,
				default => $magicMapper,
			}
		);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['users']);
		$groupManager->method('isAdmin')->willReturn(false);
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);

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
			$this->createMock(originalClassName: IEventDispatcher::class),
			$this->createMock(LoggerInterface::class),
			windowService: $this->createMock(DeletionWindowService::class)
		);
	}

	private function declareBreakGlass(): void {
		$this->schema->setConfiguration(
			[Schema::BREAK_GLASS_ANNOTATION => ['verbs' => ['read'], 'maxDuration' => 'PT1H', 'notify' => ['users' => ['admin']]]]
		);
	}

	public function testAHoldingTakeOpensTheSingleRead(): void {
		$this->declareBreakGlass();
		$this->permissions->expects($this->once())->method('hasPermission')
			->with($this->callback(fn (PermissionAsk $ask): bool => $ask->action === 'read' && $ask->schema === $this->schema))
			->willReturn(true);

		$status = null;
		try {
			$status = $this->controller->show('the-uuid', 'zaken', 'dossier', $this->objectService)->getStatus();
		} catch (\Throwable $e) {
			// Rendering is not under test here; only that the record was handed on.
		}

		$this->assertNotSame(404, $status);
		$this->assertSame([['the-uuid', true, true], ['the-uuid', false, true]], $this->finds);
	}

	public function testARefusedGrantStaysTheMissItWas(): void {
		$this->declareBreakGlass();
		$this->permissions->method('hasPermission')->willReturn(false);

		$response = $this->controller->show('the-uuid', 'zaken', 'dossier', $this->objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame([['the-uuid', true, true], ['the-uuid', false, true]], $this->finds, 'the second read keeps the organisation filter');
	}

	public function testASchemaWithoutBreakGlassCostsNoSecondRead(): void {
		$this->permissions->expects($this->never())->method('hasPermission');

		$response = $this->controller->show('the-uuid', 'zaken', 'dossier', $this->objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame([['the-uuid', true, true]], $this->finds);
	}

	/**
	 * Some relationship schema declares relationship grants.
	 *
	 * @param bool $declared Whether a declaration exists.
	 *
	 * @return void
	 */
	private function declareRelationshipGrants(bool $declared): void {
		$resolver = $this->createMock(PartyRelationshipGrantResolver::class);
		$resolver->method('declaresAny')->willReturn($declared);
		$this->relationships = $resolver;
	}

	/**
	 * A current party relationship opens the single read, as the list's handler would.
	 *
	 * @return void
	 */
	public function testARelationshipGrantOpensTheSingleRead(): void {
		$this->declareRelationshipGrants(declared: true);
		$this->permissions->expects($this->once())->method('hasPermission')
			->with($this->callback(fn (PermissionAsk $ask): bool => $ask->action === 'read' && $ask->schema === $this->schema))
			->willReturn(true);

		$status = null;
		try {
			$status = $this->controller->show('the-uuid', 'zaken', 'dossier', $this->objectService)->getStatus();
		} catch (\Throwable $e) {
			// Rendering is not under test here; only that the record was handed on.
		}

		$this->assertNotSame(404, $status);
		$this->assertSame([['the-uuid', true, true], ['the-uuid', false, true]], $this->finds);
	}

	/**
	 * Without any relationship declaration (and no break glass) the miss costs no second read.
	 *
	 * @return void
	 */
	public function testNoRelationshipDeclarationCostsNoSecondRead(): void {
		$this->declareRelationshipGrants(declared: false);
		$this->permissions->expects($this->never())->method('hasPermission');

		$response = $this->controller->show('the-uuid', 'zaken', 'dossier', $this->objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame([['the-uuid', true, true]], $this->finds);
	}
}//end class
