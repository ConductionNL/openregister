<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An administrator breaks another holder's lock through its own route.
 *
 * The plain `/unlock` releases one's own lock and writes no break. This route
 * calls ObjectService::breakObjectLock, which audits `lock.broken` with the
 * displaced holder and run. Only an administrator reaches the service.
 *
 * @package OCA\OpenRegister\Tests\Unit\Controller
 *
 * @spec openspec/specs/run-scoped-object-locking/spec.md#requirement-an-administrator-may-break-a-lock-and-the-break-is-recorded
 */
class ObjectsControllerBreakLockTest extends TestCase {

	/**
	 * An administrator's break reaches breakObjectLock, never the plain unlock.
	 *
	 * @return void
	 */
	public function testAnAdministratorBreaksThroughTheService(): void {
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->once())->method('breakObjectLock')->with('abc')->willReturn(true);
		$service->expects($this->never())->method('unlockObject');

		$response = $this->controller(service: $service, admin: true)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue(($response->getData()['released'] ?? null));
	}

	/**
	 * A break on an object that holds no lock answers the not-locked 404.
	 *
	 * @return void
	 */
	public function testBreakingNothingAnswers404(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('breakObjectLock')->willReturn(false);

		$response = $this->controller(service: $service, admin: true)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('not-locked', ($response->getData()['error'] ?? null));
	}

	/**
	 * A signed-in non-administrator is refused before the service is reached.
	 *
	 * @return void
	 */
	public function testANonAdministratorIsRefused(): void {
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->never())->method('breakObjectLock');

		$response = $this->controller(service: $service, admin: false)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	/**
	 * An anonymous caller is refused with 401.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->never())->method('breakObjectLock');

		$response = $this->controller(service: $service, admin: false, signedIn: false)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	/**
	 * The service's own administrator refusal maps to 403, anything else to 500.
	 *
	 * @return void
	 */
	public function testTheServiceRefusalIsA403(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('breakObjectLock')->willThrowException(new Exception('Only an administrator may break a lock'));

		$response = $this->controller(service: $service, admin: true)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	/**
	 * A controller over the given service and caller.
	 *
	 * @param ObjectService $service  The object service.
	 * @param bool          $admin    Whether the caller is an administrator.
	 * @param bool          $signedIn Whether anyone is signed in.
	 *
	 * @return ObjectsController The controller.
	 */
	public function testAnUnknownObjectAnswers404(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('breakObjectLock')->willThrowException(new DoesNotExistException('gone'));

		$response = $this->controller(service: $service, admin: true)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}

	public function testAnAmbiguousIdentifierAnswers409(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('breakObjectLock')->willThrowException(new MultipleObjectsReturnedException('two'));

		$response = $this->controller(service: $service, admin: true)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('ambiguous-identifier', ($response->getData()['error'] ?? null));
		$this->assertStringContainsString('"abc"', ($response->getData()['message'] ?? ''));
	}

	public function testAnyOtherFailureIsA500WithItsMessage(): void {
		$service = $this->createMock(ObjectService::class);
		$service->method('breakObjectLock')->willThrowException(new Exception('lock table unavailable'));

		$response = $this->controller(service: $service, admin: true)->breakLock(register: 'dossiq', schema: 'case', id: 'abc');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'lock table unavailable'], $response->getData());
	}

	private function controller(ObjectService $service, bool $admin, bool $signedIn = true): ObjectsController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('caller');

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return ObjectsControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$service,
			$session,
			$groups,
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);
	}
}//end class
