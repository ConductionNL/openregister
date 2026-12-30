<?php

/**
 * ObjectsController showByKey, updateByKey, patchByKey and destroyByKey: finding the one object a key names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\ObjectKeyResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A schema without identity, a key with a part missing, no match and more than one match are refused the same way by all four.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectDeleteRoute::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTarget::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WriteCaller::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MalformedJsonBody::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RawRequestBody::class)]
class ObjectsControllerByKeyTest extends TestCase {
	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The key resolver double.
	 *
	 * @var ObjectKeyResolver&MockObject
	 */
	private ObjectKeyResolver&MockObject $keys;

	/**
	 * The controller under test.
	 *
	 * @var ObjectsController
	 */
	private ObjectsController $controller;

	/**
	 * The resolved register.
	 *
	 * @var Register
	 */
	private Register $register;

	/**
	 * The resolved schema.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	protected function setUp(): void {
		$this->register = new Register();
		$this->register->setId(1);
		$this->schema = new Schema();
		$this->schema->setId(2);

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		$this->objects->method('getRegister')->willReturn(1);
		$this->objects->method('getSchema')->willReturn(2);
		$this->objects->method('getCurrentRegisterEntity')->willReturn($this->register);
		$this->objects->method('getCurrentSchemaEntity')->willReturn($this->schema);

		$this->keys = $this->createMock(ObjectKeyResolver::class);

		$request = $this->createMock(IRequest::class);
		$request->method('getRequestUri')->willReturn('/api/objects/zaken/zaak/by-key?gemeentecode=0599&zaaknummer=Z-1');
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->objects,
			$this->createMock(IUserSession::class),
			$groups,
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * Every by-key action, answered.
	 *
	 * @return array<string, \OCP\AppFramework\Http\JSONResponse>
	 */
	private function allFour(): array {
		return [
			'show'    => $this->controller->showByKey('zaken', 'zaak', $this->objects, $this->keys),
			'update'  => $this->controller->updateByKey('zaken', 'zaak', $this->objects, $this->keys),
			'patch'   => $this->controller->patchByKey('zaken', 'zaak', $this->objects, $this->keys),
			'destroy' => $this->controller->destroyByKey('zaken', 'zaak', $this->objects, $this->keys),
		];
	}

	public function testASchemaWithoutIdentityHasNoKeys(): void {
		$this->keys->method('identityOf')->with($this->schema)->willReturn(null);
		$this->keys->expects($this->never())->method('resolve');

		foreach ($this->allFour() as $action => $response) {
			$this->assertSame(404, $response->getStatus(), $action);
			$this->assertSame(['message' => 'This schema declares no identity, so its objects have no key.'], $response->getData(), $action);
		}
	}

	public function testAKeyWithAPartMissingIsABadRequest(): void {
		$this->keys->method('identityOf')->willReturn(['gemeentecode', 'zaaknummer', 'jaar']);
		$this->keys->method('missing')
			->with(['gemeentecode', 'zaaknummer', 'jaar'], ['gemeentecode' => '0599', 'zaaknummer' => 'Z-1'])
			->willReturn(['jaar', 'volgnummer']);
		$this->keys->expects($this->never())->method('resolve');

		foreach ($this->allFour() as $action => $response) {
			$this->assertSame(400, $response->getStatus(), $action);
			$this->assertSame(
				['message' => 'The key needs a value for: jaar, volgnummer.', 'missing' => ['jaar', 'volgnummer']],
				$response->getData(),
				$action
			);
		}
	}

	public function testAKeyNoObjectHasIsNotFound(): void {
		$this->keys->method('identityOf')->willReturn(['gemeentecode', 'zaaknummer']);
		$this->keys->method('missing')->willReturn([]);
		$this->keys->method('resolve')
			->with($this->register, $this->schema, ['gemeentecode' => '0599', 'zaaknummer' => 'Z-1'])
			->willReturn([]);

		foreach ($this->allFour() as $action => $response) {
			$this->assertSame(404, $response->getStatus(), $action);
			$this->assertSame(['message' => 'No object has this key.'], $response->getData(), $action);
		}
	}

	public function testAKeyMoreThanOneObjectHasIsAConflict(): void {
		$this->keys->method('identityOf')->willReturn(['gemeentecode']);
		$this->keys->method('missing')->willReturn([]);
		$this->keys->method('resolve')->willReturn(['u-1', 'u-2']);

		foreach ($this->allFour() as $action => $response) {
			$this->assertSame(409, $response->getStatus(), $action);
			$this->assertSame(['message' => 'More than one object has this key.', 'objects' => ['u-1', 'u-2']], $response->getData(), $action);
		}
	}

	public function testOneMatchGoesOnToTheActionWithItsUuid(): void {
		$this->keys->method('identityOf')->willReturn(['gemeentecode']);
		$this->keys->method('missing')->willReturn([]);
		$this->keys->method('resolve')->willReturn(['u-1']);
		$asked = [];
		$this->objects->method('setObject')->willReturnCallback(
			function (mixed $object) use (&$asked) {
				$asked[] = $object;
				return $this->objects;
			}
		);
		$this->objects->method('find')->willReturnCallback(
			function (mixed $id) use (&$asked) {
				$asked[] = $id;
				return null;
			}
		);

		$response = $this->controller->showByKey('zaken', 'zaak', $this->objects, $this->keys);
		$this->assertNotContains($response->getData()['message'] ?? '', ['No object has this key.', 'More than one object has this key.']);
		$this->assertContains('u-1', $asked);
	}

	/**
	 * A register that does not resolve is a 404 naming it on every by-key action, before any key is read.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterIsNotFoundOnEveryAction(): void {
		$unknown = $this->createMock(ObjectService::class);
		$unknown->method('setRegister')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no register'));
		$this->keys->expects($this->never())->method('identityOf');

		$answers = [
			$this->controller->showByKey('nergens', 'zaak', $unknown, $this->keys),
			$this->controller->updateByKey('nergens', 'zaak', $unknown, $this->keys),
			$this->controller->patchByKey('nergens', 'zaak', $unknown, $this->keys),
			$this->controller->destroyByKey('nergens', 'zaak', $unknown, $this->keys),
		];

		foreach ($answers as $response) {
			$this->assertSame(404, $response->getStatus());
			$this->assertArrayHasKey('message', $response->getData());
		}
	}

	/**
	 * One match sends update, patch and destroy on to their action with its uuid.
	 *
	 * @return void
	 */
	public function testOneMatchSendsEveryWriteOnWithItsUuid(): void {
		$this->keys->method('identityOf')->willReturn(['gemeentecode']);
		$this->keys->method('missing')->willReturn([]);
		$this->keys->method('resolve')->willReturn(['u-1']);
		$asked = [];
		$record = function (mixed $id) use (&$asked) {
			$asked[] = $id;
			return null;
		};
		$this->objects->method('find')->willReturnCallback($record);
		$this->objects->method('findSilent')->willReturnCallback(
			function (mixed $id) use (&$asked) {
				$asked[] = $id;
				throw new \OCP\AppFramework\Db\DoesNotExistException('gone since');
			}
		);
		$this->objects->method('setObject')->willReturnCallback(
			function (mixed $object) use (&$asked) {
				$asked[] = $object;
				return $this->objects;
			}
		);
		$this->objects->method('deleteObject')->willReturnCallback(
			function (\OCA\OpenRegister\Contract\ObjectDeletion $deletion) use (&$asked): bool {
				$asked[] = $deletion->uuid;
				return false;
			}
		);

		foreach (['updateByKey', 'patchByKey', 'destroyByKey'] as $action) {
			$asked    = [];
			$response = $this->controller->{$action}('zaken', 'zaak', $this->objects, $this->keys);
			$this->assertNotContains(
				$response->getData()['message'] ?? '',
				['No object has this key.', 'More than one object has this key.'],
				$action
			);
			$this->assertContains('u-1', $asked, $action.' did not go on with the matched uuid');
		}
	}
}
