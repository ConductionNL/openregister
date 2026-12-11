<?php

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Middleware\InboundCall;
use OCA\OpenRegister\Middleware\TenantQuotaMiddleware;
use OCA\OpenRegister\Middleware\TenantStatusException;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Utility\IControllerMethodReflector;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class TenantQuotaMiddlewareTest extends TestCase {
	/** @var TenancyInterface&MockObject */
	private TenancyInterface $organisationService;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var IGroupManager&MockObject */
	private IGroupManager $groupManager;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private TenantQuotaMiddleware $middleware;

	protected function setUp(): void {
		$this->organisationService = $this->createMock(TenancyInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->middleware = new TenantQuotaMiddleware(
			$this->organisationService,
			new InboundCall($this->createMock(IRequest::class), $this->userSession, $this->createMock(IControllerMethodReflector::class), $this->logger),
			$this->groupManager
		);
	}

	public function testSkipsForUnauthenticatedRequests(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->organisationService->expects($this->never())->method('getActiveOrganisation');

		$this->middleware->beforeController('TestController', 'index');
	}

	public function testSkipsWhenNoActiveOrganisation(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);
		$this->organisationService->expects($this->once())->method('getActiveOrganisation')->willReturn(null);
		$this->groupManager->expects($this->never())->method('isAdmin');

		$this->middleware->beforeController('TestController', 'index');
	}

	public function testBlocksSuspendedOrganisation(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);

		$org = new Organisation();
		$org->setStatus('suspended');
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		$this->expectException(TenantStatusException::class);
		$this->expectExceptionCode(403);

		$this->middleware->beforeController('TestController', 'index');
	}

	/**
	 * The way out of a suspended organisation stays open: switching away,
	 * reading the list and reactivating it; every other request is refused.
	 */
	public function testSuspendedOrganisationLeavesTheWayOutOpen(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);

		$org = new Organisation();
		$org->setStatus('suspended');
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		$this->middleware->beforeController('OCA\\OpenRegister\\Controller\\OrganisationController', 'setActive');
		$this->middleware->beforeController('OCA\\OpenRegister\\Controller\\OrganisationController', 'activate');
		$this->middleware->beforeController('OCA\\OpenRegister\\Controller\\OrganisationController', 'index');
		$this->middleware->beforeController('OCA\\OpenRegister\\Controller\\UiController', 'organisation');

		$this->expectException(TenantStatusException::class);
		$this->middleware->beforeController('OCA\\OpenRegister\\Controller\\OrganisationController', 'update');
	}

	public function testBlocksDeprovisioningOrganisation(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);

		$org = new Organisation();
		$org->setStatus('deprovisioning');
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		$this->expectException(TenantStatusException::class);
		$this->expectExceptionCode(403);

		$this->middleware->beforeController('TestController', 'index');
	}

	public function testBlocksRetainedOrganisation(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);

		$org = new Organisation();
		$org->setStatus('retained');
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		$this->expectException(TenantStatusException::class);
		$this->expectExceptionCode(403);
		$this->expectExceptionMessage('Organisation access has ended and its data is retained');

		$this->middleware->beforeController('TestController', 'index');
	}

	public function testAllowsActiveOrganisation(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);

		$org = new Organisation();
		$org->setStatus('active');
		$org->setUuid('test-uuid');
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		// Quota is null, so only the status can refuse this request.
		$this->middleware->beforeController('TestController', 'index');

		$org->setStatus('suspended');
		$this->expectException(TenantStatusException::class);
		$this->middleware->beforeController('TestController', 'index');
	}

	public function testProvisioningAllowsAdminOnly(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin-user');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);

		$org = new Organisation();
		$org->setStatus('provisioning');
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		$this->expectException(TenantStatusException::class);
		$this->expectExceptionCode(403);

		$this->middleware->beforeController('TestController', 'index');
	}

	public function testProvisioningAllowsAdmin(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin-user');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->expects($this->exactly(2))->method('isAdmin')->with('admin-user')
			->willReturnOnConsecutiveCalls(true, false);

		$org = new Organisation();
		$org->setStatus('provisioning');
		$org->setUuid('test-uuid');
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		$this->middleware->beforeController('TestController', 'index');

		$this->expectException(TenantStatusException::class);
		$this->middleware->beforeController('TestController', 'index');
	}

	public function testARequestQuotaIsScaledByTheOrganisationsEnvironment(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);

		$org = new class extends Organisation {
			public int $environmentReads = 0;

			public function getEnvironment(): ?string {
				$this->environmentReads++;
				return 'development';
			}
		};
		$org->setStatus('active');
		$org->setUuid('quota-uuid');
		$org->setRequestQuota(1000000);
		$this->organisationService->method('getActiveOrganisation')->willReturn($org);

		// A quota far above one request: the request goes through.
		$this->middleware->beforeController('TestController', 'index');

		$this->assertSame(1, $org->environmentReads);
	}

	public function testANonJsonResponseIsReturnedUntouched(): void {
		// Only JSON answers count against the bandwidth, so no organisation is read.
		$this->organisationService->expects($this->never())->method('getActiveOrganisation');

		$response = new Response();
		$response->setStatus(204);

		$returned = $this->middleware->afterController('TestController', 'index', $response);

		$this->assertSame($response, $returned);
		$this->assertSame(204, $returned->getStatus());
	}

	public function testAnUnencodableJsonResponseIsReturnedUntouched(): void {
		$org = new Organisation();
		$org->setUuid('test-uuid');
		$this->organisationService->expects($this->once())->method('getActiveOrganisation')->willReturn($org);

		// INF cannot be JSON-encoded, so no content length can be measured.
		$response = new JSONResponse(['value' => INF]);

		$returned = $this->middleware->afterController('TestController', 'index', $response);

		$this->assertSame($response, $returned);
		$this->assertSame(['value' => INF], $returned->getData());
	}

	/**
	 * @spec openspec/changes/archive/2026-12-05-quota-measures-the-rendered-body/tasks.md#task-1
	 */
	public function testTheRenderedJsonBodyCountsAgainstTheBandwidth(): void {
		if (function_exists('apcu_enabled') === false || apcu_enabled() === false) {
			$this->markTestSkipped('APCu is not enabled for the CLI (apc.enable_cli=1).');
		}

		$org = new Organisation();
		$org->setUuid('bandwidth-' . uniqid());
		$this->organisationService->expects($this->once())->method('getActiveOrganisation')->willReturn($org);
		$key = 'or_bw_' . $org->getUuid() . '_' . (new \DateTime())->format('YmdH');

		$response = new JSONResponse(['a' => '<b>']);
		$this->assertSame($response, $this->middleware->afterController('TestController', 'index', $response));
		$this->assertFalse(apcu_fetch($key), 'nothing is counted before the body is rendered');

		$body = $response->render();
		$this->assertSame($body, $this->middleware->beforeOutput('TestController', 'index', $body));
		$this->assertSame(strlen($body), apcu_fetch($key), 'the bytes of the body Nextcloud renders');

		// A later output without a JSON answer before it counts nothing more.
		$this->middleware->beforeOutput('TestController', 'index', 'more');
		$this->assertSame(strlen($body), apcu_fetch($key));
	}

	/**
	 * @spec openspec/changes/archive/2026-12-05-quota-measures-the-rendered-body/tasks.md#task-1
	 */
	public function testANonJsonBodyAndAnAnswerWithoutOrganisationCountNothing(): void {
		$this->organisationService->method('getActiveOrganisation')->willReturn(null);

		$this->middleware->afterController('TestController', 'index', new Response());
		$this->assertSame('<html>', $this->middleware->beforeOutput('TestController', 'index', '<html>'));

		$this->middleware->afterController('TestController', 'index', new JSONResponse(['x' => 1]));
		$this->assertSame('{"x":1}', $this->middleware->beforeOutput('TestController', 'index', '{"x":1}'));
	}
}
