<?php

/**
 * The request quota and bandwidth counters of TenantQuotaMiddleware against real APCu.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Middleware\InboundCall;
use OCA\OpenRegister\Middleware\TenantQuotaExceededException;
use OCA\OpenRegister\Middleware\TenantQuotaMiddleware;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\IControllerMethodReflector;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An organisation over its request quota this hour is refused with a 429; empty bodies count no bandwidth.
 */
class TenantQuotaMiddlewareCountersTest extends TestCase {
	private TenantQuotaMiddleware $middleware;

	private Organisation $organisation;

	protected function setUp(): void {
		if (function_exists('apcu_enabled') === false || apcu_enabled() === false) {
			$this->markTestSkipped('APCu is not enabled for the CLI (apc.enable_cli=1).');
		}

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));

		$this->organisation = new Organisation();
		$this->organisation->setStatus('active');
		$this->organisation->setUuid('quota-' . uniqid());

		$organisationService = $this->createMock(TenancyInterface::class);
		$organisationService->method('getActiveOrganisation')->willReturn($this->organisation);

		$this->middleware = new TenantQuotaMiddleware(
			$organisationService,
			new InboundCall($this->createMock(IRequest::class), $userSession, $this->createMock(IControllerMethodReflector::class), $this->createMock(LoggerInterface::class)),
			$this->createMock(IGroupManager::class)
		);
	}

	private function counter(string $prefix): mixed {
		return apcu_fetch($prefix . '_' . $this->organisation->getUuid() . '_' . (new \DateTime())->format('YmdH'));
	}

	public function testTheRequestAfterTheQuotaIsRefusedUntilTheNextHour(): void {
		$this->organisation->setRequestQuota(2);

		$this->middleware->beforeController('TestController', 'index');
		$this->middleware->beforeController('TestController', 'index');
		$this->assertSame(2, $this->counter('or_quota'), 'each request that went through is counted');

		try {
			$this->middleware->beforeController('TestController', 'index');
			$this->fail('the third request in the hour is over a quota of two');
		} catch (TenantQuotaExceededException $e) {
			$this->assertSame('Request quota exceeded', $e->getMessage());
			$this->assertSame(2, $e->getQuota());
			$nextHour = (new \DateTime('+1 hour'))->setTime((int)(new \DateTime('+1 hour'))->format('H'), 0, 0);
			$this->assertSame($nextHour->format('c'), $e->getResetAt());
			$this->assertGreaterThanOrEqual(1, $e->getRetryAfter());
			$this->assertLessThanOrEqual(3600, $e->getRetryAfter());
		}

		$this->assertSame(2, $this->counter('or_quota'), 'a refused request is not counted');

		$response = $this->middleware->afterException('TestController', 'index', $e);
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(429, $response->getStatus());
		$this->assertSame(['error' => 'Request quota exceeded', 'quota' => 2, 'resetAt' => $e->getResetAt()], $response->getData());
		$this->assertSame((string)$e->getRetryAfter(), $response->getHeaders()['Retry-After']);
	}

	public function testATestEnvironmentGetsFiveTimesTheQuota(): void {
		$this->organisation->setRequestQuota(1);
		$this->organisation->setEnvironment('test');

		for ($i = 0; $i < 5; $i++) {
			$this->middleware->beforeController('TestController', 'index');
		}

		$this->expectException(TenantQuotaExceededException::class);
		$this->middleware->beforeController('TestController', 'index');
	}

	public function testAnEmptyBodyCountsNoBandwidth(): void {
		$this->middleware->afterController('TestController', 'index', new JSONResponse([]));
		$this->assertSame('', $this->middleware->beforeOutput('TestController', 'index', ''));
		$this->assertFalse($this->counter('or_bw'));

		$this->middleware->afterController('TestController', 'index', new JSONResponse([]));
		$this->middleware->beforeOutput('TestController', 'index', '[]');
		$this->middleware->afterController('TestController', 'index', new JSONResponse([]));
		$this->middleware->beforeOutput('TestController', 'index', '{"a":1}');
		$this->assertSame(9, $this->counter('or_bw'), 'a second body adds to the hour already counted');
	}

	/**
	 * A rendered OpenRegister page (a template response) leaves the bandwidth counter untouched.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#scenario-a-page-is-not-counted
	 *
	 * @return void
	 */
	public function testAPageIsNotCounted(): void {
		$this->middleware->afterController('TestController', 'index', new JSONResponse([]));
		$this->middleware->beforeOutput('TestController', 'index', '{"a":1}');
		$this->assertSame(7, $this->counter('or_bw'));

		$page = new \OCP\AppFramework\Http\TemplateResponse('openregister', 'index');
		$this->middleware->afterController('PageController', 'index', $page);
		$this->middleware->beforeOutput('PageController', 'index', '<!DOCTYPE html><html><body>' . str_repeat('x', 500) . '</body></html>');

		$this->assertSame(7, $this->counter('or_bw'), 'the page body did not change the counter');
	}

	/**
	 * A counter APCu cannot increment is replaced by the size of this body.
	 *
	 * @return void
	 */
	public function testACounterThatHoldsNoNumberStartsAgainFromThisBody(): void {
		apcu_store('or_bw_' . $this->organisation->getUuid() . '_' . (new \DateTime())->format('YmdH'), 'not a number');

		$this->middleware->afterController('TestController', 'index', new JSONResponse([]));
		$this->middleware->beforeOutput('TestController', 'index', '{"a":1}');
		$this->assertSame(
			expected: 7,
			actual: $this->counter(prefix: 'or_bw'),
			message: 'a counter that cannot be incremented is replaced by this body\'s size'
		);
	}
}
