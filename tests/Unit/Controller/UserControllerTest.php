<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Tests\Unit\Controller\Support\UserControllerFactory;
use OCA\OpenRegister\Controller\UserController;
use OCA\OpenRegister\Service\FailedAttempt;
use OCA\OpenRegister\Service\SecurityService;
use OCA\OpenRegister\Service\UserService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UserControllerTest extends TestCase {
	/**
	 * The controller under test.
	 *
	 * @var UserController
	 */
	private UserController $controller;

	/**
	 * The mocked HTTP request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The mocked user service.
	 *
	 * @var UserService&MockObject
	 */
	private UserService&MockObject $userService;

	/**
	 * The mocked security-header service.
	 *
	 * @var SecurityService&MockObject
	 */
	private SecurityService&MockObject $securityService;

	/**
	 * The mocked user manager.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $userManager;

	/**
	 * The mocked user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The mocked translation layer.
	 *
	 * @var IL10N&MockObject
	 */
	private IL10N&MockObject $l10n;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->userService = $this->createMock(UserService::class);
		$this->securityService = $this->createMock(SecurityService::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnArgument(0);

		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);

		$this->controller = UserControllerFactory::create(
			'openregister',
			$this->request,
			$this->userService,
			$this->securityService,
			$this->userManager,
			$this->userSession,
			$this->logger,
			$this->l10n
		);
	}

	public function testMeSuccess(): void {
		$user = $this->createMock(IUser::class);
		$userData = ['uid' => 'testuser', 'displayName' => 'Test User'];

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('buildUserDataArray')->willReturn($userData);

		$result = $this->controller->me();

		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals($userData, $result->getData());
	}

	public function testMeNotAuthenticated(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);

		$result = $this->controller->me();

		$this->assertEquals(401, $result->getStatus());
		$this->assertEquals('Not authenticated', $result->getData()['error']);
	}

	public function testMeException(): void {
		$this->userService->method('getCurrentUser')
			->willThrowException(new \Exception('DB error'));

		$result = $this->controller->me();

		$this->assertEquals(500, $result->getStatus());
		$this->assertEquals('Failed to retrieve user profile', $result->getData()['error']);
	}

	public function testUpdateMeSuccess(): void {
		$user = $this->createMock(IUser::class);
		$updatedProfile = ['uid' => 'testuser', 'displayName' => 'Updated'];

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->request->method('getParams')->willReturn(['displayName' => 'Updated']);
		$this->securityService->method('sanitizeInput')->willReturnArgument(0);
		$this->userService->method('updateUserProperties')->willReturn($updatedProfile);

		$result = $this->controller->updateMe();

		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals($updatedProfile, $result->getData());
	}

	public function testUpdateMeNotAuthenticated(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);

		$result = $this->controller->updateMe();

		$this->assertEquals(401, $result->getStatus());
	}

	public function testUpdateMeStripsInternalAndImmutableFields(): void {
		$user = $this->createMock(IUser::class);

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->request->method('getParams')->willReturn([
			'_route' => 'test',
			'id' => '123',
			'uid' => 'admin',
			'created' => '2024-01-01',
			'displayName' => 'Valid',
		]);
		$this->securityService->method('sanitizeInput')->willReturnArgument(0);

		$this->userService
			->expects($this->once())
			->method('updateUserProperties')
			->with($this->anything(), $this->callback(function ($data) {
				return isset($data['displayName'])
					&& !isset($data['_route'])
					&& !isset($data['id'])
					&& !isset($data['uid'])
					&& !isset($data['created']);
			}))
			->willReturn(['displayName' => 'Valid']);

		$this->controller->updateMe();
	}

	public function testLogoutSuccess(): void {
		$this->userSession->expects($this->once())->method('logout');

		$response = $this->createMock(JSONResponse::class);
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);

		$result = $this->controller->logout();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertTrue($result->getData()['logout']);
	}

	public function testLoginInvalidCredentials(): void {
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([
			'username' => 'testuser',
			'password' => 'wrongpass',
		]);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'wrongpass'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->userManager->method('checkPassword')->willReturn(false);

		$result = $this->controller->login();

		$this->assertEquals(401, $result->getStatus());
		$this->assertEquals('Invalid username or password', $result->getData()['error']);
		$this->assertTrue($result->isThrottled());
		$this->assertSame(['action' => 'openregister_login'], $result->getThrottleMetadata());
	}

	public function testLoginValidationFails(): void {
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([]);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => false,
			'error' => 'Username is required',
		]);

		$result = $this->controller->login();

		$this->assertEquals(400, $result->getStatus());
	}

	public function testLoginRateLimited(): void {
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([
			'username' => 'testuser',
			'password' => 'pass',
		]);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'pass'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn([
			'allowed' => false,
			'reason' => 'Too many attempts',
		]);

		$result = $this->controller->login();

		$this->assertEquals(429, $result->getStatus());
	}

	public function testLoginDisabledAccount(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(false);

		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([
			'username' => 'testuser',
			'password' => 'pass',
		]);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'pass'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->userManager->method('checkPassword')->willReturn($user);

		$this->securityService->expects($this->once())->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('testuser', '127.0.0.1', 'account_disabled'));
		$this->userSession->expects($this->never())->method('setUser');

		$result = $this->controller->login();

		// Answered exactly like a wrong password, and throttled like one.
		$this->assertEquals(401, $result->getStatus());
		$this->assertSame(['error' => 'Invalid username or password'], $result->getData());
		$this->assertTrue($result->isThrottled());
		$this->assertSame(['action' => 'openregister_login'], $result->getThrottleMetadata());
	}

	public function testLoginSuccess(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$user->method('getUID')->willReturn('testuser');

		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([
			'username' => 'testuser',
			'password' => 'correctpass',
		]);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'correctpass'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->userManager->method('checkPassword')->willReturn($user);
		$this->userService->method('buildUserDataArray')->willReturn(['uid' => 'testuser']);

		$result = $this->controller->login();

		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals('Login successful', $result->getData()['message']);
		$this->assertTrue($result->getData()['session_created']);
	}

	// ── updateMe() exception path ──

	/**
	 * A failure while updating the profile must become a 500.
	 *
	 * @return void
	 */
	public function testUpdateMeException(): void {
		$user = $this->createMock(IUser::class);

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->request->method('getParams')->willReturn(['displayName' => 'Test']);
		$this->securityService->method('sanitizeInput')->willReturnArgument(0);
		$this->userService->method('updateUserProperties')
			->willThrowException(new \Exception('Update failed'));

		$result = $this->controller->updateMe();

		$this->assertEquals(500, $result->getStatus());
		$this->assertEquals('Update failed', $result->getData()['error']);
	}

	// ── login() — rate limit with delay ──

	/**
	 * A throttled login must be delayed and refused.
	 *
	 * @return void
	 */
	public function testLoginRateLimitedWithDelay(): void {
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([
			'username' => 'testuser',
			'password' => 'pass',
		]);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'pass'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn([
			'allowed' => false,
			'reason' => 'Too many attempts',
			'delay' => 0,
			'lockout_until' => null,
		]);

		$result = $this->controller->login();

		$this->assertEquals(429, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('Too many attempts', $data['error']);
	}

	// ── login() — exception path ──

	/**
	 * An unexpected failure during login must become a 500.
	 *
	 * @return void
	 */
	public function testLoginException(): void {
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn(['username' => 'testuser', 'password' => 'pass']);
		$this->securityService->method('validateLoginCredentials')
			->willThrowException(new \Exception('Unexpected error'));

		$result = $this->controller->login();

		$this->assertEquals(500, $result->getStatus());
		$this->assertEquals('Login failed due to a system error', $result->getData()['error']);
	}

	// ── login() — failed auth records attempt ──

	/**
	 * Invalid credentials must be recorded so the throttle can see them.
	 *
	 * @return void
	 */
	public function testLoginRecordsFailedAttemptOnInvalidCredentials(): void {
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn(['username' => 'testuser', 'password' => 'wrong']);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'wrong'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->userManager->method('checkPassword')->willReturn(false);

		$this->securityService->expects($this->once())
			->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('testuser', '127.0.0.1', 'invalid_credentials'));

		$result = $this->controller->login();

		$this->assertEquals(401, $result->getStatus());
	}

	// ── login() — disabled account records attempt ──

	/**
	 * A disabled account is a failed attempt too, and must be recorded.
	 *
	 * @return void
	 */
	public function testLoginRecordsFailedAttemptForDisabledAccount(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(false);
		$user->method('getUID')->willReturn('testuser');

		$this->securityService->method('getClientIpAddress')->willReturn('10.0.0.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn(['username' => 'testuser', 'password' => 'pass']);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'pass'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->userManager->method('checkPassword')->willReturn($user);

		$this->securityService->expects($this->once())
			->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('testuser', '10.0.0.1', 'account_disabled'));

		$result = $this->controller->login();

		$this->assertEquals(401, $result->getStatus());
	}

	// ── login() — success records successful login ──

	/**
	 * A successful login must clear the failure counter.
	 *
	 * @return void
	 */
	public function testLoginSuccessCallsRecordSuccessfulLogin(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$user->method('getUID')->willReturn('testuser');

		$this->securityService->method('getClientIpAddress')->willReturn('192.168.1.1');
		$this->securityService->method('addSecurityHeaders')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn(['username' => 'testuser', 'password' => 'pass']);
		$this->securityService->method('validateLoginCredentials')->willReturn([
			'valid' => true,
			'credentials' => ['username' => 'testuser', 'password' => 'pass'],
		]);
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->userManager->method('checkPassword')->willReturn($user);
		$this->userService->method('buildUserDataArray')->willReturn(['uid' => 'testuser']);

		$this->securityService->expects($this->once())
			->method('recordSuccessfulLogin')
			->with('testuser', '192.168.1.1');

		$result = $this->controller->login();

		$this->assertEquals(200, $result->getStatus());
	}

	// ── Profile Action: changePassword() ──

	/**
	 * Changing a password requires a session.
	 *
	 * @return void
	 */
	public function testChangePasswordNotAuthenticated(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);
		$result = $this->controller->changePassword();
		$this->assertEquals(401, $result->getStatus());
	}

	public function testChangePasswordSuccess(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->securityService->method('sanitizeInput')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([
			'currentPassword' => 'OldPass1234!',
			'newPassword' => 'NewSecure2026!',
		]);
		$this->userService->method('applyPasswordChange')->willReturn([
			'success' => true,
			'message' => 'Password updated successfully',
		]);

		$result = $this->controller->changePassword();
		$this->assertEquals(200, $result->getStatus());
		$this->assertTrue($result->getData()['success']);
	}

	public function testChangePasswordIncorrectCurrent(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->securityService->method('sanitizeInput')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn([
			'currentPassword' => 'wrong',
			'newPassword' => 'NewSecure2026!',
		]);
		$this->userService->method('applyPasswordChange')
			->willThrowException(new \RuntimeException('Current password is incorrect', 403));

		$result = $this->controller->changePassword();
		$this->assertEquals(403, $result->getStatus());
	}

	public function testChangePasswordRateLimited(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('checkLoginRateLimit')->willReturn([
			'allowed' => false,
			'reason' => 'Too many attempts',
			'delay' => 60,
		]);

		$result = $this->controller->changePassword();
		$this->assertEquals(429, $result->getStatus());
	}

	// ── Profile Action: Notification Preferences ──

	/**
	 * Reading notification preferences requires a session.
	 *
	 * @return void
	 */
	public function testGetNotificationPreferencesNotAuthenticated(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);
		$result = $this->controller->getNotificationPreferences();
		$this->assertEquals(401, $result->getStatus());
	}

	public function testGetNotificationPreferencesSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('getNotificationPreferences')->willReturn([
			'objectChanges' => true,
			'emailDigest' => 'daily',
		]);

		$result = $this->controller->getNotificationPreferences();
		$this->assertEquals(200, $result->getStatus());
		$this->assertTrue($result->getData()['objectChanges']);
	}

	public function testUpdateNotificationPreferencesSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->request->method('getParams')->willReturn(['objectChanges' => false]);
		$this->userService->method('setNotificationPreferences')->willReturn([
			'objectChanges' => false,
			'emailDigest' => 'daily',
		]);

		$result = $this->controller->updateNotificationPreferences();
		$this->assertEquals(200, $result->getStatus());
		$this->assertFalse($result->getData()['objectChanges']);
	}

	public function testUpdateNotificationPreferencesInvalidDigest(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->request->method('getParams')->willReturn(['emailDigest' => 'hourly']);
		$this->userService->method('setNotificationPreferences')
			->willThrowException(new \InvalidArgumentException('Invalid emailDigest value. Allowed: none, daily, weekly'));

		$result = $this->controller->updateNotificationPreferences();
		$this->assertEquals(400, $result->getStatus());
	}

	// ── Profile Action: Activity ──

	/**
	 * Reading the activity feed requires a session.
	 *
	 * @return void
	 */
	public function testGetActivityNotAuthenticated(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);
		$result = $this->controller->getActivity();
		$this->assertEquals(401, $result->getStatus());
	}

	public function testGetActivitySuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->request->method('getParam')
			->willReturnMap([
				['_limit', '25', '25'],
				['_offset', '0', '0'],
				['type', null, null],
				['_from', null, null],
				['_to', null, null],
			]);
		$this->userService->method('activity')->willReturn([
			'results' => [['id' => 1, 'type' => 'create']],
			'total' => 1,
		]);

		$result = $this->controller->getActivity();
		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals(1, $result->getData()['total']);
	}

	// ── Profile Action: Tokens ──

	/**
	 * Listing app tokens requires a session.
	 *
	 * @return void
	 */
	public function testListTokensNotAuthenticated(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);
		$result = $this->controller->listTokens();
		$this->assertEquals(401, $result->getStatus());
	}

	public function testListTokensSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('listApiTokens')->willReturn([
			['id' => 'abc', 'name' => 'CI', 'preview' => '****1234'],
		]);

		$result = $this->controller->listTokens();
		$this->assertEquals(200, $result->getStatus());
		$this->assertCount(1, $result->getData());
	}

	public function testCreateTokenSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->securityService->method('sanitizeInput')->willReturnArgument(0);
		$this->request->method('getParams')->willReturn(['name' => 'CI Pipeline']);
		$this->userService->method('issueApiToken')->willReturn([
			'id' => 'abc',
			'name' => 'CI Pipeline',
			'token' => 'full-token-value',
		]);

		$result = $this->controller->createToken();
		$this->assertEquals(201, $result->getStatus());
		$this->assertEquals('CI Pipeline', $result->getData()['name']);
	}

	public function testCreateTokenMissingName(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->securityService->method('sanitizeInput')->willReturn('');
		$this->request->method('getParams')->willReturn([]);

		$result = $this->controller->createToken();
		$this->assertEquals(400, $result->getStatus());
	}

	public function testRevokeTokenSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('revokeApiToken')->willReturn([
			'success' => true,
			'message' => 'Token revoked',
		]);

		$result = $this->controller->revokeToken('abc123');
		$this->assertEquals(200, $result->getStatus());
		$this->assertTrue($result->getData()['success']);
	}

	public function testRevokeTokenNotFound(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('revokeApiToken')
			->willThrowException(new \RuntimeException('Token not found', 404));

		$result = $this->controller->revokeToken('nonexistent');
		$this->assertEquals(404, $result->getStatus());
	}

	// ── Profile Action: Deactivation ──

	/**
	 * Requesting account deactivation requires a session.
	 *
	 * @return void
	 */
	public function testRequestDeactivationNotAuthenticated(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);
		$result = $this->controller->requestDeactivation();
		$this->assertEquals(401, $result->getStatus());
	}

	public function testRequestDeactivationSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->securityService->method('sanitizeInput')->willReturn('Leaving');
		$this->request->method('getParams')->willReturn(['reason' => 'Leaving']);
		$this->userService->method('requestDeactivation')->willReturn([
			'success' => true,
			'status' => 'pending',
		]);

		$result = $this->controller->requestDeactivation();
		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals('pending', $result->getData()['status']);
	}

	public function testGetDeactivationStatusSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('getDeactivationStatus')->willReturn([
			'status' => 'active',
			'pendingRequest' => null,
		]);

		$result = $this->controller->getDeactivationStatus();
		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals('active', $result->getData()['status']);
	}

	public function testCancelDeactivationSuccess(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('cancelDeactivation')->willReturn([
			'success' => true,
			'status' => 'active',
		]);

		$result = $this->controller->cancelDeactivation();
		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals('active', $result->getData()['status']);
	}

	public function testCancelDeactivationNoPending(): void {
		$user = $this->createMock(IUser::class);
		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('cancelDeactivation')
			->willThrowException(new \RuntimeException('No pending deactivation request', 404));

		$result = $this->controller->cancelDeactivation();
		$this->assertEquals(404, $result->getStatus());
	}

	// ── GET /api/user/me/export — GDPR personal-data export ────────────────

	/**
	 * The export is a FILE download, not a JSON envelope: the browser must be
	 * handed an attachment whose name carries the exporting uid and the export
	 * date, and whose body is the pretty-printed personal-data document.
	 *
	 * @return void
	 */
	public function testExportDataReturnsADownloadableJsonDocument(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');
		$exportData = [
			'profile' => ['uid' => 'testuser', 'displayName' => 'Test User'],
			'objects' => [],
		];

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService
			->expects($this->once())
			->method('exportPersonalData')
			->with($user)
			->willReturn($exportData);

		$result = $this->controller->exportData();

		$this->assertInstanceOf(DataDownloadResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());
		$this->assertSame($exportData, json_decode($result->render(), true));
		$this->assertStringContainsString(
			'openregister-export-testuser-' . date('Y-m-d') . '.json',
			$result->getHeaders()['Content-Disposition']
		);
	}

	/**
	 * Unicode must survive the export unescaped — an export that mangles a
	 * name is not a lawful copy of the subject's data.
	 *
	 * @return void
	 */
	public function testExportDataPreservesUnicodeUnescaped(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('exportPersonalData')
			->willReturn(['displayName' => 'Renée Müller']);

		$result = $this->controller->exportData();

		$this->assertStringContainsString('Renée Müller', $result->render());
	}

	/**
	 * No session, no export — the endpoint must never fall back to exporting
	 * "some" user's data.
	 *
	 * @return void
	 */
	public function testExportDataRejectsAnonymousSession(): void {
		$this->userService->method('getCurrentUser')->willReturn(null);
		$this->userService->expects($this->never())->method('exportPersonalData');

		$result = $this->controller->exportData();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(401, $result->getStatus());
		$this->assertEquals('Not authenticated', $result->getData()['error']);
	}

	/**
	 * The export is rate-limited. A throttled caller must get a 429 carrying
	 * the service's own structured payload, not a flattened 500.
	 *
	 * @return void
	 */
	public function testExportDataSurfacesTheThrottlePayloadAs429(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('exportPersonalData')
			->willThrowException(
				new \RuntimeException(json_encode(['error' => 'Too many exports', 'retryAfter' => 3600]), 429)
			);

		$result = $this->controller->exportData();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(429, $result->getStatus());
		$this->assertEquals(3600, $result->getData()['retryAfter']);
	}

	public function testExportDataMapsARuntimeExceptionCodeToTheStatus(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('exportPersonalData')
			->willThrowException(new \RuntimeException('Export not permitted', 403));

		$result = $this->controller->exportData();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(403, $result->getStatus());
	}

	/**
	 * An unexpected failure must become a generic 500 — the raw exception text
	 * can name internal storage paths and must not reach the wire.
	 *
	 * @return void
	 */
	public function testExportDataHidesUnexpectedFailuresBehindA500(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');

		$this->userService->method('getCurrentUser')->willReturn($user);
		$this->userService->method('exportPersonalData')
			->willThrowException(new \Exception('/var/www/html/data/testuser is unreadable'));

		$result = $this->controller->exportData();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(500, $result->getStatus());
		$this->assertEquals('Failed to export data', $result->getData()['error']);
		$this->assertStringNotContainsString('/var/www', $result->getData()['error']);
	}

	// ── login() — second factor (platform-provided-capabilities REQ-PPC-002, REQ-PPC-004) ──

	/**
	 * A controller whose second-factor registry answers $states, or throws.
	 *
	 * @param array<string, bool>|\Throwable $states  The provider states.
	 * @param array<string, mixed>           $system  The system config values (two-factor enforcement).
	 * @param list<string>                   $groups  The groups the user is in.
	 * @param \OCP\ISession|null             $session The session, or an inert one.
	 *
	 * @return \OCA\OpenRegister\Controller\UserController
	 */
	private function controllerWithSecondFactor(
		array|\Throwable $states,
		array $system = [],
		array $groups = [],
		?\OCP\ISession $session = null,
	): \OCA\OpenRegister\Controller\UserController {
		$config = $this->createMock(\OCP\IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = '') => array_key_exists($key, $system) ? $system[$key] : $default
		);
		$groupManager = $this->createMock(\OCP\IGroupManager::class);
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => in_array($group, $groups, true)
		);

		$registry = $this->createMock(\OCP\Authentication\TwoFactorAuth\IRegistry::class);
		if ($states instanceof \Throwable) {
			$registry->method('getProviderStates')->willThrowException($states);
		} else {
			$registry->method('getProviderStates')->willReturn($states);
		}

		return UserControllerFactory::create(
			'openregister',
			$this->request,
			$this->userService,
			$this->securityService,
			$this->userManager,
			$this->userSession,
			$this->logger,
			$this->l10n,
			$registry,
			$config,
			$groupManager,
			($session ?? $this->createMock(\OCP\ISession::class))
		);
	}

	/**
	 * Assert the refusal answers exactly like a wrong password, throttled.
	 *
	 * @param JSONResponse $result The login response.
	 *
	 * @return void
	 */
	private function assertRefusedLikeAWrongPassword(JSONResponse $result): void {
		$this->assertSame(401, $result->getStatus());
		$this->assertSame(['error' => 'Invalid username or password'], $result->getData());
		$this->assertTrue($result->isThrottled());
		$this->assertSame(['action' => 'openregister_login'], $result->getThrottleMetadata());
	}

	/**
	 * A valid password, checked through IUserManager, with the user and request set up.
	 *
	 * @return IUser
	 */
	private function validPassword(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$user->method('getUID')->willReturn('anna');
		$this->securityService->method('getClientIpAddress')->willReturn('127.0.0.1');
		$this->securityService->method('validateLoginCredentials')->willReturn(
			['valid' => true, 'credentials' => ['username' => 'anna', 'password' => 'correct']]
		);
		$this->securityService->method('checkLoginRateLimit')->willReturn(['allowed' => true]);
		$this->userManager->expects($this->once())->method('checkPassword')->with('anna', 'correct')->willReturn($user);
		$this->userService->method('buildUserDataArray')->willReturn(['uid' => 'anna']);

		return $user;
	}

	/**
	 * A password alone does not sign in a user with a second factor: no
	 * session, no recorded success, a recorded failed attempt, and an answer
	 * identical to a wrong password so it does not confirm the password.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-004
	 */
	public function testAPasswordAloneDoesNotPassASecondFactor(): void {
		$this->validPassword();
		$this->userSession->expects($this->never())->method('setUser');
		$this->securityService->expects($this->never())->method('recordSuccessfulLogin');
		$this->securityService->expects($this->once())->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('anna', '127.0.0.1', 'second_factor_required'));

		$result = $this->controllerWithSecondFactor(['totp' => true, 'backup_codes' => false])->login();

		$this->assertRefusedLikeAWrongPassword($result);
	}

	/**
	 * A user whose factors are all switched off signs in with the password,
	 * checked through Nextcloud's user manager.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-002
	 */
	public function testWithoutAnEnabledFactorThePasswordSignsIn(): void {
		$user = $this->validPassword();
		$this->userSession->expects($this->once())->method('setUser')->with($user);

		$result = $this->controllerWithSecondFactor(['totp' => false])->login();

		$this->assertSame(200, $result->getStatus());
		$this->assertTrue($result->getData()['session_created']);
	}

	/**
	 * When the factor states cannot be read the login is refused, never let through.
	 *
	 * @return void
	 */
	public function testAnUnreadableFactorRegistryRefusesTheLogin(): void {
		$this->validPassword();
		$this->userSession->expects($this->never())->method('setUser');

		$this->securityService->expects($this->once())->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('anna', '127.0.0.1', 'second_factor_required'));

		$result = $this->controllerWithSecondFactor(new \RuntimeException('db down'))->login();

		$this->assertRefusedLikeAWrongPassword($result);
	}

	/**
	 * The two spellings of an enforced `twofactor_enforced`: core writes the
	 * string, a hand-edited config.php may hold a boolean.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function enforcedFlags(): array {
		return ['string true' => ['true'], 'boolean true' => [true]];
	}

	/**
	 * A user the instance requires two-factor for, but who has no factor set
	 * up yet, is not signed in with a password alone.
	 *
	 * @param mixed $flag The `twofactor_enforced` value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-004
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('enforcedFlags')]
	public function testEnforcedTwoFactorWithoutAProviderRefusesTheLogin(mixed $flag): void {
		$this->validPassword();
		$this->userSession->expects($this->never())->method('setUser');
		$this->securityService->expects($this->never())->method('recordSuccessfulLogin');
		$this->securityService->expects($this->once())->method('recordFailedLoginAttempt')
			->with(new FailedAttempt('anna', '127.0.0.1', 'second_factor_required'));

		$result = $this->controllerWithSecondFactor([], ['twofactor_enforced' => $flag])->login();

		$this->assertRefusedLikeAWrongPassword($result);
	}

	/**
	 * Enforcement limited to groups refuses a member of an enforced group.
	 *
	 * @return void
	 */
	public function testEnforcedForAGroupRefusesAMember(): void {
		$this->validPassword();
		$this->userSession->expects($this->never())->method('setUser');

		$result = $this->controllerWithSecondFactor(
			[],
			['twofactor_enforced' => 'true', 'twofactor_enforced_groups' => ['finance']],
			['finance']
		)->login();

		$this->assertRefusedLikeAWrongPassword($result);
	}

	/**
	 * Enforcement limited to groups lets a user outside them sign in.
	 *
	 * @return void
	 */
	public function testEnforcedForAGroupLetsANonMemberSignIn(): void {
		$user = $this->validPassword();
		$this->userSession->expects($this->once())->method('setUser')->with($user);

		$result = $this->controllerWithSecondFactor(
			[],
			['twofactor_enforced' => 'true', 'twofactor_enforced_groups' => ['finance']],
			['staff']
		)->login();

		$this->assertSame(200, $result->getStatus());
	}

	/**
	 * Enforcement for everyone does not cover a member of an excluded group.
	 *
	 * @return void
	 */
	public function testEnforcedButExcludedGroupSignsIn(): void {
		$user = $this->validPassword();
		$this->userSession->expects($this->once())->method('setUser')->with($user);

		$result = $this->controllerWithSecondFactor(
			[],
			['twofactor_enforced' => true, 'twofactor_enforced_excluded_groups' => ['service']],
			['service']
		)->login();

		$this->assertSame(200, $result->getStatus());
	}

	/**
	 * Enforcement switched off (core's default string 'false') leaves a user
	 * without a factor signing in with the password.
	 *
	 * @return void
	 */
	public function testEnforcementOffSignsIn(): void {
		$user = $this->validPassword();
		$this->userSession->expects($this->once())->method('setUser')->with($user);

		$result = $this->controllerWithSecondFactor([], ['twofactor_enforced' => 'false'])->login();

		$this->assertSame(200, $result->getStatus());
		$this->assertFalse($result->isThrottled());
	}

	/**
	 * The session id is regenerated before the user is set, so an id planted
	 * before the login does not become an authenticated one.
	 *
	 * @return void
	 */
	public function testTheSessionIdIsRegeneratedBeforeTheUserIsSet(): void {
		$user    = $this->validPassword();
		$calls   = [];
		$session = $this->createMock(\OCP\ISession::class);
		$session->expects($this->once())->method('regenerateId')->with(true, false)
			->willReturnCallback(function () use (&$calls): void {
				$calls[] = 'regenerateId';
			});
		$this->userSession->expects($this->once())->method('setUser')->with($user)
			->willReturnCallback(function () use (&$calls): void {
				$calls[] = 'setUser';
			});

		$result = $this->controllerWithSecondFactor([], [], [], $session)->login();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(['regenerateId', 'setUser'], $calls);
	}

	/**
	 * A refused login never regenerates or sets the session.
	 *
	 * @return void
	 */
	public function testARefusedLoginLeavesTheSessionAlone(): void {
		$this->validPassword();
		$session = $this->createMock(\OCP\ISession::class);
		$session->expects($this->never())->method('regenerateId');
		$this->userSession->expects($this->never())->method('setUser');

		$this->controllerWithSecondFactor(['totp' => true], [], [], $session)->login();
	}

	/**
	 * login() feeds core's brute-force throttler under the app's own action.
	 *
	 * @return void
	 */
	public function testLoginCarriesBruteForceProtection(): void {
		$attributes = (new \ReflectionMethod(UserController::class, 'login'))
			->getAttributes(\OCP\AppFramework\Http\Attribute\BruteForceProtection::class);

		$this->assertCount(1, $attributes);
		$this->assertSame(['action' => 'openregister_login'], $attributes[0]->getArguments());
	}
}
