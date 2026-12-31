<?php

/**
 * A write lands on the object the caller's own read resolved.
 *
 * PUT, PATCH and POST-patch read the object in the caller's scope, then save.
 * The save looks its identifier up again without that scope, so the URL id
 * alone could name another row there: "1" is object B's id and object A's
 * uuid, a slug can equal another object's id. The save is therefore handed
 * the uuid of the object the caller read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ConflictTrail::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectVersionGuard::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SentWrite::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionClaim::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\StringTypedPatch::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTarget::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WriteCaller::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ClientWrite::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MalformedJsonBody::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RawRequestBody::class)]
class ObjectsControllerSaveTargetTest extends TestCase {

	private IRequest&MockObject $request;
	private ObjectService&MockObject $objectService;
	private IGroupManager&MockObject $groupManager;

	/**
	 * The identifier each save was handed.
	 *
	 * @var array<int, mixed>
	 */
	private array $saveTargets = [];

	/**
	 * The already-read row each save was handed.
	 *
	 * @var array<int, ObjectEntity|null>
	 */
	private array $saveRows = [];

	/**
	 * Object B: the one the caller may read, with numeric id 1 and slug "the-slug".
	 */
	private ObjectEntity $visible;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$this->visible = new ObjectEntity();
		$this->visible->setId(1);
		$this->visible->setUuid('uuid-b');
		$this->visible->setSlug('the-slug');
		$this->visible->setRegister('1');
		$this->visible->setSchema('2');
		$this->visible->setObject(['title' => 'B']);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('getRegister')->willReturn(1);
		$this->objectService->method('getSchema')->willReturn(2);
		// The caller's own read: whatever identifier names B in the caller's scope answers B.
		$this->objectService->method('findSilent')->willReturn($this->visible);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$args = [$object, $options->extend, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy, $options->policy->silent, $options->policy->validation, $options->uploadedFiles, $options->actor->currentUser, $options->policy->failIfExists, $options->actor->unowned, $options->policy->dedupOverride, $options->actor->owner];
				$this->saveTargets[] = ($args['uuid'] ?? $args[4] ?? null);
				$this->saveRows[] = $options->row;
				return $this->visible;
			}
		);

		$this->request->method('getParams')->willReturn(['title' => 'changed']);
		$this->request->method('getHeader')->willReturn('application/json');
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => $default);
	}//end setUp()

	/**
	 * A controller for alice, who is not an administrator.
	 *
	 * @return ObjectsController The controller.
	 */
	private function controller(): ObjectsController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn(['staff']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => $id === 'userId' ? 'alice' : throw new \RuntimeException('not available')
		);

		return ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$container,
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$session,
			$this->groupManager,
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end controller()

	/**
	 * Identifiers that name B for the caller and may name another row without the caller's scope.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function identifiers(): array {
		return [
			'an id that is a hidden object\'s uuid' => ['1'],
			'a slug that is a hidden object\'s id or uuid' => ['the-slug'],
		];
	}//end identifiers()

	#[DataProvider('identifiers')]
	public function testPutWritesTheObjectTheCallerRead(string $identifier): void {
		$result = $this->controller()->update('1', '2', $identifier, $this->objectService);

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(['uuid-b'], $this->saveTargets);
	}

	#[DataProvider('identifiers')]
	public function testPatchWritesTheObjectTheCallerRead(string $identifier): void {
		$result = $this->controller()->patch('1', '2', $identifier, $this->objectService);

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(['uuid-b'], $this->saveTargets);
	}

	#[DataProvider('identifiers')]
	public function testPostPatchWritesTheObjectTheCallerRead(string $identifier): void {
		$result = $this->controller()->postPatch('1', '2', $identifier, $this->objectService);

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(['uuid-b'], $this->saveTargets);
	}

	/**
	 * A PUT hands the row the caller read to the save, so the save does not read it again.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 *
	 * @return void
	 */
	public function testPutHandsTheRowItReadToTheSave(): void {
		$result = $this->controller()->update('1', '2', 'uuid-b', $this->objectService);

		$this->assertSame(expected: 200, actual: $result->getStatus());
		$this->assertSame(expected: [$this->visible], actual: $this->saveRows);
	}
}
