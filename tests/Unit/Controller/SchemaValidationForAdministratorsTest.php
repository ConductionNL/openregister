<?php

/**
 * The runs that validate every object of a schema are for administrators.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\BulkController;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\BulkControllerFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * `mallory` manages the schema through the `planners` group; only `root` is an administrator.
#[CoversClass(\OCA\OpenRegister\Controller\BulkController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkBatchWriter::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkSaveResponses::class)]
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SessionPrincipal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaManageGate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ValidationWindow::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkRefusals::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
 */
#[CoversClass(\OCA\OpenRegister\Controller\BulkController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SessionPrincipal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaManageGate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ValidationWindow::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\BulkRefusals::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class SchemaValidationForAdministratorsTest extends TestCase {

	/**
	 * What reached the service.
	 *
	 * @var list<string>
	 */
	private array $runs = [];

	private function session(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	private function groupManager(): IGroupManager {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $who): bool => $who === 'root');
		$groups->method('getUserGroupIds')->willReturn(['planners']);

		return $groups;
	}//end groupManager()

	private function bulk(string $uid): BulkController {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setAuthorization(['manage' => ['planners']]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$objects = $this->createMock(ObjectService::class);
		$objects->method('validateObjectsBySchema')->willReturnCallback(
			function (): array {
				$this->runs[] = 'bulk';
				return ['valid' => 1, 'invalid' => 0, 'errors' => []];
			}
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);

		return BulkControllerFactory::create(
			'openregister',
			$request,
			$objects,
			$this->createMock(RegisterMapper::class),
			$schemas,
			$this->session($uid),
			$this->groupManager(),
			$this->createMock(IDBConnection::class)
		);
	}//end bulk()

	private function objects(string $uid): ObjectsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap([['register', null, '1'], ['schema', null, '2'], ['limit', null, null], ['offset', null, null]]);

		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('validateAndSaveTable')->willReturnCallback(
			function (): array {
				$this->runs[] = 'objects';
				return ['processed' => 1, 'updated' => 1, 'failed' => 0, 'errors' => []];
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not wired'));

		$reflection = new ReflectionClass(ObjectsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('request')->setValue($controller, $request);
		$reflection->getProperty('objectService')->setValue($controller, $service);
		$reflection->getProperty('logger')->setValue($controller, $this->createMock(LoggerInterface::class));
		$reflection->getProperty('container')->setValue($controller, $container);
		$reflection->getProperty('userSession')->setValue($controller, $this->session($uid));
		$reflection->getProperty('groupManager')->setValue($controller, $this->groupManager());

		return $controller;
	}//end objects()

	public function testAManagerWhoIsNoAdministratorCannotValidateASchemaInBulk(): void {
		$this->assertSame(403, $this->bulk('mallory')->runSchemaValidation('2')->getStatus());
		$this->assertSame([], $this->runs);
	}

	public function testAnAdministratorValidatesASchemaInBulk(): void {
		$this->assertSame(200, $this->bulk('root')->runSchemaValidation('2')->getStatus());
		$this->assertSame(['bulk'], $this->runs);
	}

	public function testAManagerWhoIsNoAdministratorCannotValidateAndSaveATable(): void {
		$this->assertSame(403, $this->objects('mallory')->validate()->getStatus());
		$this->assertSame([], $this->runs);
	}

	public function testAnAdministratorValidatesAndSavesATable(): void {
		$this->assertSame(200, $this->objects('root')->validate()->getStatus());
		$this->assertSame(['objects'], $this->runs);
	}
}//end class
