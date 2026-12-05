<?php

/**
 * Tests for PrincipalBarMiddleware.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\InboundCall;
use OCA\OpenRegister\Middleware\PrincipalBarMiddleware;
use OCA\OpenRegister\Middleware\PrincipalBarredException;
use OCA\OpenRegister\Service\Hardening\PrincipalBars;
use OCP\AppFramework\Utility\IControllerMethodReflector;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A barred person keeps their history and writes nothing more.
 *
 * @covers \OCA\OpenRegister\Middleware\PrincipalBarMiddleware
 * @covers \OCA\OpenRegister\Middleware\PrincipalBarredException
 */
class PrincipalBarMiddlewareTest extends TestCase {

	/**
	 * A middleware for a request by an account, with the given bars.
	 *
	 * @param string                               $method The HTTP method.
	 * @param string|null                          $uid    The signed-in account, or null.
	 * @param array<string, array<string, string>> $bars   The bars in force.
	 *
	 * @return PrincipalBarMiddleware The middleware.
	 */
	private function middleware(string $method, ?string $uid, array $bars): PrincipalBarMiddleware {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getMethod')->willReturn($method);

		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$store = $this->createMock(originalClassName: PrincipalBars::class);
		$store->method('barOf')->willReturnCallback(static fn (string $userId): ?array => ($bars[$userId] ?? null));

		$call = new InboundCall(
			request: $request,
			userSession: $session,
			reflector: $this->createMock(originalClassName: IControllerMethodReflector::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		return new PrincipalBarMiddleware(call: $call, bars: $store);
	}//end middleware()

	/**
	 * A write by a barred account is refused with the reason, as a 403.
	 *
	 * @return void
	 */
	public function testABarredAccountWritesNothing(): void {
		$bars = ['piet' => ['reason' => 'Onredelijke verzoeken', 'barredBy' => 'admin', 'barredAt' => 't']];
		foreach (['POST', 'PUT', 'patch', 'DELETE'] as $method) {
			$middleware = $this->middleware(method: $method, uid: 'piet', bars: $bars);
			try {
				$middleware->beforeController(controller: 'C', methodName: 'm');
				$this->fail(message: $method.' was let through');
			} catch (PrincipalBarredException $refused) {
				$response = $middleware->afterException(controller: 'C', methodName: 'm', exception: $refused);
				$this->assertSame(expected: 403, actual: $response->getStatus());
				$this->assertSame(expected: 'Onredelijke verzoeken', actual: $response->getData()['barReason']);
			}
		}
	}//end testABarredAccountWritesNothing()

	/**
	 * A barred account still reads, and anybody not barred writes as before.
	 *
	 * @return void
	 */
	public function testReadsAndOtherAccountsPass(): void {
		$bars = ['piet' => ['reason' => 'r', 'barredBy' => 'admin', 'barredAt' => 't']];
		$cases = [['GET', 'piet'], ['HEAD', 'piet'], ['OPTIONS', 'piet'], ['POST', 'jan'], ['POST', null]];
		foreach ($cases as [$method, $uid]) {
			$this->middleware(method: $method, uid: $uid, bars: $bars)->beforeController(controller: 'C', methodName: 'm');
		}

		$this->middleware(method: 'POST', uid: 'piet', bars: [])->beforeController(controller: 'C', methodName: 'm');
		$this->addToAssertionCount(count: 6);
	}//end testReadsAndOtherAccountsPass()

	/**
	 * Any other exception passes through.
	 *
	 * @return void
	 */
	public function testOtherExceptionsAreNotOurs(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->middleware(method: 'POST', uid: 'piet', bars: [])->afterException(controller: 'C', methodName: 'm', exception: new RuntimeException('x'));
	}//end testOtherExceptionsAreNotOurs()
}//end class
