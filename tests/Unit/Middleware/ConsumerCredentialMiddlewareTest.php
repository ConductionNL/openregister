<?php

/**
 * ConsumerCredentialMiddleware: an API call without a user that carries a
 * consumer JWT or X-Api-Key is authenticated as that consumer; a refused
 * credential gets a uniform, throttled 401 (openregister#4042).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\AuthenticationException;
use OCA\OpenRegister\Exception\TokenRateLimitExceededException;
use OCA\OpenRegister\Middleware\ConsumerCredentialMiddleware;
use OCA\OpenRegister\Middleware\Support\ConsumerCredentialThrottle;
use OCA\OpenRegister\Kernel\Contracts\ConsumerCredentialCheckInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\Bruteforce\MaxDelayReached;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ConsumerCredentialMiddleware::class)]
#[CoversClass(ConsumerCredentialThrottle::class)]
#[UsesClass(AuthenticationException::class)]
#[UsesClass(TokenRateLimitExceededException::class)]
final class ConsumerCredentialMiddlewareTest extends TestCase {

	private const JWT = 'eyJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJ6YWFrc3lzdGVlbSJ9.c2lnbmF0dXJl';

	/**
	 * The credential checker.
	 *
	 * @var ConsumerCredentialCheckInterface&MockObject
	 */
	private ConsumerCredentialCheckInterface&MockObject $authorization;

	/**
	 * The brute-force throttler.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler&MockObject $throttler;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->authorization = $this->createMock(ConsumerCredentialCheckInterface::class);
		$this->throttler     = $this->createMock(IThrottler::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The middleware for a request on a path, with headers, and maybe a signed-in user.
	 *
	 * @param string                $path    The request path.
	 * @param array<string, string> $headers The request headers.
	 * @param IUser|null            $user    The user Nextcloud signed in, if any.
	 *
	 * @return ConsumerCredentialMiddleware
	 */
	private function middleware(string $path='/apps/openregister/api/objects/r/s', array $headers=[], ?IUser $user=null): ConsumerCredentialMiddleware {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn($path);
		$request->method('getRemoteAddress')->willReturn('10.0.1.7');
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => ($headers[$name] ?? ''));

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ConsumerCredentialMiddleware($request, $session, $this->authorization, new ConsumerCredentialThrottle($this->throttler, $this->logger));
	}//end middleware()

	public function testABearerJwtOnAnApiCallWithoutAUserIsAuthenticatedAsItsConsumer(): void {
		$this->throttler->expects($this->once())->method('sleepDelayOrThrowOnMax')
			->with('10.0.1.7', ConsumerCredentialThrottle::ACTION);
		$this->authorization->expects($this->once())->method('authorizeJwt')->with('Bearer '.self::JWT);
		$this->authorization->expects($this->never())->method('authorizeApiKey');
		$this->throttler->expects($this->never())->method('registerAttempt');

		$this->middleware(headers: ['Authorization' => 'Bearer '.self::JWT])->beforeController(new \stdClass(), 'index');
	}//end testABearerJwtOnAnApiCallWithoutAUserIsAuthenticatedAsItsConsumer()

	public function testAnApiKeyIsCheckedAgainstTheConsumersOnly(): void {
		$this->authorization->expects($this->once())->method('authorizeApiKey')->with('k3y-of-the-supplier', []);
		$this->authorization->expects($this->never())->method('authorizeJwt');

		$this->middleware(headers: ['X-Api-Key' => ' k3y-of-the-supplier '])->beforeController(new \stdClass(), 'index');
	}//end testAnApiKeyIsCheckedAgainstTheConsumersOnly()

	public function testAJwtWinsOverAnApiKeyOnTheSameCall(): void {
		$this->authorization->expects($this->once())->method('authorizeJwt');
		$this->authorization->expects($this->never())->method('authorizeApiKey');

		$this->middleware(headers: ['Authorization' => 'bearer '.self::JWT, 'X-Api-Key' => 'k'])->beforeController(new \stdClass(), 'index');
	}//end testAJwtWinsOverAnApiKeyOnTheSameCall()

	/**
	 * @return array<string, array{0: string, 1: array<string, string>, 2: bool}>
	 */
	public static function untouchedCalls(): array {
		return [
			'no credential'               => ['/apps/openregister/api/objects/r/s', [], false],
			'a Nextcloud app token'       => ['/apps/openregister/api/objects/r/s', ['Authorization' => 'Bearer 4pp-t0ken-without-dots'], false],
			'Basic auth'                  => ['/apps/openregister/api/objects/r/s', ['Authorization' => 'Basic dXNlcjpwdw=='], false],
			'a page, not the API'         => ['/apps/openregister/registers', ['Authorization' => 'Bearer '.self::JWT], false],
			'a user Nextcloud signed in'  => ['/apps/openregister/api/objects/r/s', ['Authorization' => 'Bearer '.self::JWT, 'X-Api-Key' => 'k'], true],
		];
	}//end untouchedCalls()

	/**
	 * A call without a consumer credential, or with a user, is left alone.
	 *
	 * @param string                $path     The request path.
	 * @param array<string, string> $headers  The request headers.
	 * @param bool                  $signedIn Whether Nextcloud signed a user in.
	 *
	 * @return void
	 */
	#[DataProvider('untouchedCalls')]
	public function testACallWithoutAConsumerCredentialPassesUntouched(string $path, array $headers, bool $signedIn): void {
		$this->authorization->expects($this->never())->method('authorizeJwt');
		$this->authorization->expects($this->never())->method('authorizeApiKey');
		$this->throttler->expects($this->never())->method('sleepDelayOrThrowOnMax');

		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
		}

		$middleware = $this->middleware(path: $path, headers: $headers, user: $user);
		$middleware->beforeController(new \stdClass(), 'index');

		// Nothing was raised here, so a later AuthenticationException is not ours.
		$this->expectException(AuthenticationException::class);
		$middleware->afterException(new \stdClass(), 'index', new AuthenticationException(message: 'controller', details: []));
	}//end testACallWithoutAConsumerCredentialPassesUntouched()

	public function testARefusedCredentialIsCountedAndAnsweredWithAUniform401(): void {
		$refusal = new AuthenticationException(message: 'The issuer was not found', details: ['iss' => 'zaaksysteem']);
		$this->authorization->method('authorizeJwt')->willThrowException($refusal);
		$this->throttler->expects($this->once())->method('registerAttempt')
			->with(ConsumerCredentialThrottle::ACTION, '10.0.1.7');

		$middleware = $this->middleware(headers: ['Authorization' => 'Bearer '.self::JWT]);
		try {
			$middleware->beforeController(new \stdClass(), 'index');
			$this->fail('A refused credential reached the controller');
		} catch (AuthenticationException $thrown) {
			$this->assertSame($refusal, $thrown);
		}

		$response = $middleware->afterException(new \stdClass(), 'index', $refusal);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Unauthorized'], $response->getData());
		$this->assertSame('Bearer', $response->getHeaders()['WWW-Authenticate']);
	}//end testARefusedCredentialIsCountedAndAnsweredWithAUniform401()

	public function testAnUnknownApiKeyGetsTheSame401(): void {
		$refusal = new AuthenticationException(message: 'Invalid API key', details: []);
		$this->authorization->method('authorizeApiKey')->willThrowException($refusal);

		$middleware = $this->middleware(headers: ['X-Api-Key' => 'guess']);
		try {
			$middleware->beforeController(new \stdClass(), 'index');
		} catch (AuthenticationException) {
			// Expected.
		}

		$response = $middleware->afterException(new \stdClass(), 'index', $refusal);
		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Unauthorized'], $response->getData());
	}//end testAnUnknownApiKeyGetsTheSame401()

	public function testAConsumerOverItsGrantLimitGets429AndIsNotCountedAsAGuess(): void {
		$overLimit = new TokenRateLimitExceededException(limit: 5, window: 60, retryAfter: 12);
		$this->authorization->method('authorizeJwt')->willThrowException($overLimit);
		$this->throttler->expects($this->never())->method('registerAttempt');

		$middleware = $this->middleware(headers: ['Authorization' => 'Bearer '.self::JWT]);
		try {
			$middleware->beforeController(new \stdClass(), 'index');
			$this->fail('A call over the limit reached the controller');
		} catch (TokenRateLimitExceededException) {
			// Expected.
		}

		$response = $middleware->afterException(new \stdClass(), 'index', $overLimit);
		$this->assertSame(429, $response->getStatus());
		$this->assertSame('12', $response->getHeaders()['Retry-After']);
		$this->assertSame(5, $response->getData()['details']['limit']);
	}//end testAConsumerOverItsGrantLimitGets429AndIsNotCountedAsAGuess()

	public function testAnAddressThatGuessedTooOftenGets429BeforeAnyCheck(): void {
		$maxDelay = new MaxDelayReached('Reached maximum delay');
		$this->throttler->method('sleepDelayOrThrowOnMax')->willThrowException($maxDelay);
		$this->authorization->expects($this->never())->method('authorizeApiKey');

		$middleware = $this->middleware(headers: ['X-Api-Key' => 'guess']);
		try {
			$middleware->beforeController(new \stdClass(), 'index');
			$this->fail('A throttled address reached the controller');
		} catch (MaxDelayReached) {
			// Expected.
		}

		$response = $middleware->afterException(new \stdClass(), 'index', $maxDelay);
		$this->assertSame(429, $response->getStatus());
	}//end testAnAddressThatGuessedTooOftenGets429BeforeAnyCheck()

	public function testAFailingThrottlerIsLoggedAndTheRefusalStands(): void {
		$this->authorization->method('authorizeApiKey')->willThrowException(new AuthenticationException(message: 'Invalid API key', details: []));
		$this->throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache down'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ConsumerCredentialThrottle] registerAttempt failed: cache down');

		$this->expectException(AuthenticationException::class);
		$this->middleware(headers: ['X-Api-Key' => 'guess'])->beforeController(new \stdClass(), 'index');
	}//end testAFailingThrottlerIsLoggedAndTheRefusalStands()

	public function testAnAcceptedCredentialLeavesLaterExceptionsToOthers(): void {
		$middleware = $this->middleware(headers: ['X-Api-Key' => 'k3y']);
		$middleware->beforeController(new \stdClass(), 'index');

		$this->expectException(RuntimeException::class);
		$middleware->afterException(new \stdClass(), 'index', new RuntimeException('controller failure'));
	}//end testAnAcceptedCredentialLeavesLaterExceptionsToOthers()

	public function testAnUnexpectedFailureDuringTheCheckIsRethrown(): void {
		$failure = new RuntimeException('database gone');
		$this->authorization->method('authorizeApiKey')->willThrowException($failure);

		$middleware = $this->middleware(headers: ['X-Api-Key' => 'k3y']);
		try {
			$middleware->beforeController(new \stdClass(), 'index');
		} catch (RuntimeException) {
			// Expected.
		}

		$this->expectException(RuntimeException::class);
		$middleware->afterException(new \stdClass(), 'index', $failure);
	}//end testAnUnexpectedFailureDuringTheCheckIsRethrown()
}//end class
