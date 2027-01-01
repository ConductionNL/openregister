<?php

declare(strict_types=1);

/**
 * POST /api/objects/{register}/{schema}/validate: a sample checked without saving,
 * with the rights a create or an update of it would need.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectValidationVerdict;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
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
use OCA\OpenRegister\Service\Object\PermissionAsk;

#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectValidationVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectValidationVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ObjectsControllerValidateSampleTest extends TestCase {

	private PermissionHandlerInterface&MockObject $permissions;

	private Schema $schema;

	protected function setUp(): void {
		parent::setUp();
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->schema = new Schema();
		$this->schema->setId(2);
	}

	/**
	 * The request's object service: resolves reg/sch to 1/2 and answers the given verdict.
	 */
	private function service(ObjectValidationVerdict $verdict, ?array &$asked=null): ObjectService {
		$register = new Register();
		$register->setId(1);
		$service = $this->createMock(ObjectService::class);
		$service->method('setRegister')->willReturnSelf();
		$service->method('setSchema')->willReturnSelf();
		$service->method('getRegister')->willReturn(1);
		$service->method('getSchema')->willReturn(2);
		$service->method('getCurrentRegisterEntity')->willReturn($register);
		$service->method('getCurrentSchemaEntity')->willReturn($this->schema);
		$service->method('validateObject')->willReturnCallback(
			static function (array $object, $register, $schema, ?string $id=null) use ($verdict, &$asked): ObjectValidationVerdict {
				$asked = ['object' => $object, 'register' => $register, 'schema' => $schema, 'id' => $id];
				return $verdict;
			}
		);

		return $service;
	}

	/**
	 * The controller with a request carrying these params and a stored object for an update.
	 */
	private function controller(array $params, ?ObjectEntity $stored=null): ObjectsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, $default=null) => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $id === PermissionHandlerInterface::class ? $this->permissions : $this->createMock($id));
		$storedService = $this->createMock(ObjectService::class);
		$storedService->method('setRegister')->willReturnSelf();
		$storedService->method('setSchema')->willReturnSelf();
		$storedService->method('find')->willReturn($stored);

		return ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$container,
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$storedService,
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ObjectExporterInterface::class),
			$this->createMock(ObjectImporterInterface::class),
			null,
			$this->createMock(LoggerInterface::class)
		);
	}

	public function testAValidSampleIsAnswered200Valid(): void {
		$this->permissions->method('hasPermission')->willReturnCallback(static fn (PermissionAsk $ask): bool => $ask->action === 'create');
		$asked = null;

		$response = $this->controller(['gemeente' => 'Utrecht', '_route' => 'x'])->validateSample('reg', 'sch', $this->service(new ObjectValidationVerdict(), $asked));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['valid' => true, 'errors' => []], $response->getData());
		$this->assertSame(['object' => ['gemeente' => 'Utrecht'], 'register' => 1, 'schema' => 2, 'id' => null], $asked);
	}

	public function testAnInvalidSampleIsAnswered200WithItsErrors(): void {
		$this->permissions->method('hasPermission')->willReturn(true);
		$errors = [['property' => 'gemeente', 'message' => 'Atlantis is not in the list.', 'rule' => 'coded-value']];

		$response = $this->controller(['gemeente' => 'Atlantis'])->validateSample('reg', 'sch', $this->service(new ObjectValidationVerdict($errors)));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['valid' => false, 'errors' => $errors], $response->getData());
	}

	public function testWithoutCreateTheVerdictIsRefused(): void {
		$this->permissions->method('hasPermission')->willReturn(false);
		$asked = null;

		$response = $this->controller(['gemeente' => 'Utrecht'])->validateSample('reg', 'sch', $this->service(new ObjectValidationVerdict(), $asked));

		$this->assertSame(403, $response->getStatus());
		$this->assertNull($asked, 'no verdict was computed');
	}

	public function testAnUpdateSampleNeedsUpdateOnThatObject(): void {
		$stored = new ObjectEntity();
		$stored->setUuid('u-1');
		$stored->setOwner('alice');
		$this->permissions->expects($this->once())->method('hasPermission')
			->with(
				$this->callback(
					fn (PermissionAsk $ask): bool => $ask->schema === $this->schema
						&& $ask->action === 'update'
						&& $ask->userId === null
						&& $ask->objectOwner === 'alice'
						&& $ask->object === $stored
				)
			)
			->willReturn(true);
		$asked = null;

		$response = $this->controller(['id' => 'u-1', 'wijk' => 'Zuid'], $stored)->validateSample('reg', 'sch', $this->service(new ObjectValidationVerdict(), $asked));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('u-1', $asked['id']);
		$this->assertSame(['wijk' => 'Zuid'], $asked['object'], 'the id is the target, not part of the sample');
	}

	/**
	 * Without update on the object the update sample is refused with 403 and no verdict is computed,
	 * even when the caller may create in the schema: a verdict can reveal whether a unique value exists.
	 */
	public function testWithoutUpdateOnTheObjectTheUpdateSampleIsRefused(): void {
		$stored = new ObjectEntity();
		$stored->setUuid('u-1');
		$stored->setOwner('alice');
		$this->permissions->method('hasPermission')->willReturnCallback(static fn (PermissionAsk $ask): bool => $ask->action === 'create');
		$asked = null;

		$response = $this->controller(['id' => 'u-1', 'wijk' => 'Zuid'], $stored)->validateSample('reg', 'sch', $this->service(new ObjectValidationVerdict(), $asked));

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'You may not update this object.'], $response->getData());
		$this->assertNull($asked, 'no verdict was computed');
	}

	public function testAnUpdateOfAnObjectTheCallerCannotReadIs404(): void {
		$asked = null;

		$response = $this->controller(['id' => 'missing'], null)->validateSample('reg', 'sch', $this->service(new ObjectValidationVerdict(), $asked));

		$this->assertSame(404, $response->getStatus());
		$this->assertNull($asked);
	}

	public function testAnUnresolvableRegisterIs404AndAsksNoPermission(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$service = $this->createMock(ObjectService::class);
		$service->method('setRegister')->willThrowException(new DoesNotExistException('register nope'));
		$service->expects($this->never())->method('validateObject');

		$response = $this->controller(['gemeente' => 'Utrecht'])->validateSample('nope', 'sch', $service);

		$this->assertSame(404, $response->getStatus());
		$this->assertArrayHasKey('message', $response->getData());
	}

	public function testAServiceThatCannotValidateIsAnswered500AfterTheRightsAreChecked(): void {
		// An object service that is not the validating one: the rights are still
		// asked (a verdict can reveal a unique value), then the request is told
		// validation is unavailable rather than failing with a type error.
		$this->permissions->method('hasPermission')->willReturn(true);
		$register = new Register();
		$register->setId(1);
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('getRegister')->willReturn(1);
		$service->method('getSchema')->willReturn(2);
		$service->method('getCurrentRegisterEntity')->willReturn($register);
		$service->method('getCurrentSchemaEntity')->willReturn($this->schema);

		$response = $this->controller(['gemeente' => 'Utrecht'])->validateSample('reg', 'sch', $service);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['message' => 'Validation is not available.'], $response->getData());
	}

	public function testTheRouteIsDeclaredBeforeTheObjectWildcardThatWouldSwallowIt(): void {
		$routes = \OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes::expanded()['routes'];
		$index = static fn (string $name, string $url, string $verb): ?int => array_key_first(array_filter(
			$routes,
			static fn (array $route): bool => ($route['name'] ?? '') === $name && ($route['url'] ?? '') === $url && ($route['verb'] ?? '') === $verb
		));

		$validate = $index('objects#validateSample', '/api/objects/{register}/{schema}/validate', 'POST');
		$postPatch = $index('objects#postPatch', '/api/objects/{register}/{schema}/{id}', 'POST');

		$this->assertNotNull($validate);
		$this->assertNotNull($postPatch);
		$this->assertLessThan($postPatch, $validate);
	}
}
