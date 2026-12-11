<?php

/**
 * Golden outcomes of the user API.
 *
 * Pins, for every UserController endpoint, the allowed and the refused outcome
 * (status, body, whether the security headers were applied) plus the side
 * effects the authentication paths record, so a restructuring of the
 * controller cannot silently change what is allowed or refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Controller\UserController;
use OCA\OpenRegister\Service\FailedAttempt;
use OCA\OpenRegister\Service\SecurityService;
use OCA\OpenRegister\Service\UserService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\UserControllerFactory;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Golden allowed/refused outcomes of UserController.
 */
class UserControllerA24GoldenTest extends TestCase {
	private const SECURED = 'X-A24-Secured';

	/** @var UserController */
	private UserController $controller;

	/** @var IRequest&MockObject */
	private IRequest&MockObject $request;

	/** @var UserService&MockObject */
	private UserService&MockObject $userService;

	/** @var SecurityService&MockObject */
	private SecurityService&MockObject $securityService;

	/** @var IUserManager&MockObject */
	private IUserManager&MockObject $userManager;

	/** @var IUserSession&MockObject */
	private IUserSession&MockObject $userSession;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface&MockObject $logger;

	/**
	 * Logged error calls: [message, context].
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $errors = [];

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->userService = $this->createMock(UserService::class);
		$this->securityService = $this->createMock(SecurityService::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->logger->method('error')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->errors[] = [$message, $context];
			}
		);
		$this->securityService->method('addSecurityHeaders')->willReturnCallback(
			static fn (JSONResponse $response): JSONResponse => $response->addHeader(self::SECURED, '1')
		);
		$this->securityService->method('sanitizeInput')->willReturnCallback([self::class, 'sanitized']);
		$this->securityService->method('getClientIpAddress')->willReturn('10.0.0.1');

		$this->controller = UserControllerFactory::create(
			'openregister',
			$this->request,
			$this->userService,
			$this->securityService,
			$this->userManager,
			$this->userSession,
			$this->logger,
			$this->createMock(IL10N::class)
		);
	}

	/**
	 * The stand-in sanitizer: marks non-empty strings so the tests see what was sanitized.
	 *
	 * @param mixed $input The raw input.
	 *
	 * @return mixed The marked input.
	 */
	public static function sanitized(mixed $input): mixed {
		if (is_string($input) === false || $input === '') {
			return $input;
		}

		return 'clean:' . $input;
	}

	private function user(string $uid = 'alice', bool $enabled = true): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('isEnabled')->willReturn($enabled);
		return $user;
	}

	private function signedIn(): IUser&MockObject {
		$user = $this->user();
		$this->userService->method('getCurrentUser')->willReturn($user);
		return $user;
	}

	private function assertOutcome(int $status, mixed $body, bool $secured, mixed $response): void {
		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame($status, $response->getStatus());
		$this->assertSame($body, $response->getData());
		$this->assertSame($secured, isset($response->getHeaders()[self::SECURED]));
	}

	private function assertLoggedError(string $message, string $error, int $code): void {
		$this->assertCount(1, $this->errors);
		$this->assertSame($message, $this->errors[0][0]);
		$context = $this->errors[0][1];
		$this->assertSame(['file', 'line', 'error_message', 'error_code'], array_keys($context));
		$this->assertStringEndsWith('UserController.php', $context['file']);
		$this->assertSame($error, $context['error_message']);
		$this->assertSame($code, $context['error_code']);
	}

	public function testProfileEndpointsRefuseNoSessionWithoutSecurityHeaders(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);
		$this->userService->expects($this->never())->method('updateUserProperties');

		$this->assertOutcome(401, ['error' => 'Not authenticated'], false, $this->controller->me());
		$this->assertOutcome(401, ['error' => 'Not authenticated'], false, $this->controller->updateMe());
	}

	public function testMeReturnsTheProfileWithoutSecurityHeaders(): void {
		$user = $this->signedIn();
		$this->userService->method('buildUserDataArray')->with($user)->willReturn(['uid' => 'alice']);

		$this->assertOutcome(200, ['uid' => 'alice'], false, $this->controller->me());
	}

	public function testMeFailureIsLoggedAndGeneric(): void {
		$this->userService->method('getCurrentUser')->willThrowException(new RuntimeException('db down', 3));

		$this->assertOutcome(500, ['error' => 'Failed to retrieve user profile'], false, $this->controller->me());
		$this->assertLoggedError('[UserController] Failed to get user profile', 'db down', 3);
	}

	public function testUpdateMeStripsInternalAndImmutableFieldsAndSanitizes(): void {
		$user = $this->signedIn();
		$this->request->method('getParams')->willReturn(
			['_route' => 'x', 'id' => 1, 'uid' => 'u', 'created' => 'c', 'displayName' => 'Al', 'quota' => 5]
		);
		$this->userService->expects($this->once())->method('updateUserProperties')
			->with($user, ['displayName' => 'clean:Al', 'quota' => 5])->willReturn(['ok' => true]);

		$this->assertOutcome(200, ['ok' => true], false, $this->controller->updateMe());
	}

	public function testUpdateMeFailureExposesTheMessage(): void {
		$this->signedIn();
		$this->request->method('getParams')->willReturn([]);
		$this->userService->method('updateUserProperties')->willThrowException(new Exception('Bad email', 2));

		$this->assertOutcome(500, ['error' => 'Bad email'], false, $this->controller->updateMe());
		$this->assertLoggedError('[UserController] Failed to update user profile', 'Bad email', 2);
	}


	private function loginWith(array $validation, array $rateLimit = ['allowed' => true]): void {
		$this->request->method('getParams')->willReturn(['username' => 'alice', 'password' => 'pw']);
		$this->securityService->method('validateLoginCredentials')
			->with(['username' => 'alice', 'password' => 'pw'])->willReturn($validation);
		$this->securityService->method('checkLoginRateLimit')->with('alice', '10.0.0.1')->willReturn($rateLimit);
	}

	private static function valid(): array {
		return ['valid' => true, 'credentials' => ['username' => 'alice', 'password' => 'pw']];
	}

	public function testLoginRefusesInvalidInputWith400BeforeRateLimiting(): void {
		$this->loginWith(['valid' => false, 'error' => 'Username is required']);
		$this->securityService->expects($this->never())->method('checkLoginRateLimit');
		$this->userManager->expects($this->never())->method('checkPassword');

		$this->assertOutcome(400, ['error' => 'Username is required'], true, $this->controller->login());
	}

	public function testRateLimitedLoginIsRefusedWith429BeforeCheckingThePassword(): void {
		$this->loginWith(self::valid(), ['allowed' => false, 'reason' => 'Too many attempts', 'lockout_until' => 99]);
		$this->userManager->expects($this->never())->method('checkPassword');
		$this->securityService->expects($this->never())->method('recordFailedLoginAttempt');
		$this->userSession->expects($this->never())->method('setUser');

		$this->assertOutcome(
			429,
			['error' => 'Too many attempts', 'retry_after' => null, 'lockout_until' => 99],
			true,
			$this->controller->login()
		);
	}

	public function testRateLimitedLoginReportsTheDelay(): void {
		$this->loginWith(self::valid(), ['allowed' => false, 'reason' => 'Slow down', 'delay' => 0]);

		$this->assertOutcome(
			429,
			['error' => 'Slow down', 'retry_after' => 0, 'lockout_until' => null],
			true,
			$this->controller->login()
		);
	}

	public function testWrongPasswordIsRefusedWith401AndRecorded(): void {
		$this->loginWith(self::valid());
		$this->userManager->expects($this->once())->method('checkPassword')->with('alice', 'pw')->willReturn(false);
		$this->securityService->expects($this->once())->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('alice', '10.0.0.1', 'invalid_credentials'));
		$this->securityService->expects($this->never())->method('recordSuccessfulLogin');
		$this->userSession->expects($this->never())->method('setUser');

		$response = $this->controller->login();
		$this->assertOutcome(401, ['error' => 'Invalid username or password'], true, $response);
		$this->assertTrue($response->isThrottled());
		$this->assertSame(['action' => 'openregister_login'], $response->getThrottleMetadata());
	}

	/**
	 * Re-recorded deliberately (stable2.1 3bc4424689f78d3885acac73a3f286dca69add43):
	 * a disabled account now answers exactly like a wrong password, throttled;
	 * the reason stays in the failed-attempt record.
	 */
	public function testDisabledAccountIsRefusedWith401AndRecorded(): void {
		$this->loginWith(self::valid());
		$this->userManager->method('checkPassword')->willReturn($this->user('alice', false));
		$this->securityService->expects($this->once())->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('alice', '10.0.0.1', 'account_disabled'));
		$this->userSession->expects($this->never())->method('setUser');

		$response = $this->controller->login();
		$this->assertOutcome(401, ['error' => 'Invalid username or password'], true, $response);
		$this->assertTrue($response->isThrottled());
		$this->assertSame(['action' => 'openregister_login'], $response->getThrottleMetadata());
	}

	public function testValidLoginRecordsSuccessThenCreatesTheSession(): void {
		$user = $this->user();
		$calls = [];
		$this->loginWith(self::valid());
		$this->userManager->method('checkPassword')->willReturn($user);
		$this->securityService->expects($this->once())->method('recordSuccessfulLogin')->with('alice', '10.0.0.1')
			->willReturnCallback(function () use (&$calls): void {
				$calls[] = 'recordSuccessfulLogin';
			});
		$this->userSession->expects($this->once())->method('setUser')->with($user)
			->willReturnCallback(function () use (&$calls): void {
				$calls[] = 'setUser';
			});
		$this->userService->method('buildUserDataArray')->with($user)->willReturn(['uid' => 'alice']);
		$this->securityService->expects($this->never())->method('recordFailedLoginAttempt');

		$this->assertOutcome(
			200,
			['message' => 'Login successful', 'user' => ['uid' => 'alice'], 'session_created' => true],
			true,
			$this->controller->login()
		);
		$this->assertSame(['recordSuccessfulLogin', 'setUser'], $calls);
	}

	public function testLoginSystemErrorIsLoggedWithoutTheErrorCode(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->securityService->method('validateLoginCredentials')->willThrowException(new Exception('kaput', 5));

		$this->assertOutcome(500, ['error' => 'Login failed due to a system error'], true, $this->controller->login());
		$this->assertCount(1, $this->errors);
		$this->assertSame('[UserController] Login failed due to system error', $this->errors[0][0]);
		$this->assertSame(['file', 'line', 'error_message'], array_keys($this->errors[0][1]));
		$this->assertSame('kaput', $this->errors[0][1]['error_message']);
	}

	public function testLogoutEndsTheSession(): void {
		$this->userSession->expects($this->once())->method('logout');

		$this->assertOutcome(200, ['logout' => true], true, $this->controller->logout());
	}

	/**
	 * Memory limit strings and their byte values.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function memoryLimits(): array {
		return [
			'unlimited' => ['-1', 0],
			'gigabytes' => ['2G', 2147483648],
			'megabytes' => ['128M', 134217728],
			'lowercase' => ['128m', 134217728],
			'kilobytes' => ['512K', 524288],
			'bytes'     => ['1024', 1024],
			'padded'    => [' 64M ', 67108864],
		];
	}

	/**
	 * Golden outcome per provided case.
	 *
	 * @param string $limit The ini value.
	 * @param int    $bytes The expected bytes.
	 *
	 * @return void
	 */
	#[DataProvider('memoryLimits')]
	public function testMemoryLimitConversion(string $limit, int $bytes): void {
		$method = new ReflectionMethod(UserController::class, 'convertToBytes');

		$this->assertSame($bytes, $method->invoke($this->controller, $limit));
	}
}
