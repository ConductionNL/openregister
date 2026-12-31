<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Listener\MailAppScriptListener;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for MailAppScriptListener.
 */
class MailAppScriptListenerTest extends TestCase {
	private IAppManager&MockObject $appManager;
	private IUserSession&MockObject $userSession;
	private RegisterMapper&MockObject $registerMapper;
	private LoggerInterface&MockObject $logger;
	private MailAppScriptListener $listener;

	protected function setUp(): void {
		$this->appManager = $this->createMock(IAppManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->listener = new MailAppScriptListener(
			$this->appManager,
			$this->userSession,
			$this->registerMapper,
			$this->logger
		);
	}

	public function testIgnoresNonMailEvents(): void {
		$event = $this->createMock(Event::class);

		// Should not throw or call any services
		$this->appManager->expects($this->never())->method('isEnabledForUser');

		$this->listener->handle($event);
		$this->assertTrue(true);
	}

	public function testIgnoresWhenNoUserIsLoggedIn(): void {
		$event = $this->createMailEvent();

		$this->userSession->method('getUser')->willReturn(null);
		$this->appManager->expects($this->never())->method('isEnabledForUser');

		$this->listener->handle($event);
		$this->assertTrue(true);
	}

	/**
	 * Without the Mail app for this user, no register is looked up, nothing is injected and nothing is logged.
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md#scenario-script-is-not-injected-when-mail-app-is-not-installed
	 *
	 * @return void
	 */
	public function testIgnoresWhenMailAppNotEnabled(): void {
		$event = $this->createMailEvent();

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');
		$this->userSession->method('getUser')->willReturn($user);

		$this->appManager->expects($this->once())
			->method('isEnabledForUser')
			->with('mail', $user)
			->willReturn(false);

		$this->registerMapper->expects($this->never())->method('findListed');
		$this->logger->expects($this->never())->method('debug');
		$this->logger->expects($this->never())->method('warning');
		$this->logger->expects($this->never())->method('error');

		$this->listener->handle($event);
	}

	/**
	 * A Mail user who can reach no register gets no sidebar: the injection and its log line never happen.
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md#scenario-script-is-not-injected-for-users-without-openregister-access
	 *
	 * @return void
	 */
	public function testIgnoresWhenUserHasNoRegisters(): void {
		$event = $this->createMailEvent();

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');
		$this->userSession->method('getUser')->willReturn($user);

		$this->appManager->method('isEnabledForUser')
			->with('mail', $user)
			->willReturn(true);

		$this->registerMapper->expects($this->once())
			->method('findListed')
			->with(new RegisterListing(query: new ListQuery(limit: 1, offset: 0)))
			->willReturn([]);
		$this->logger->expects($this->never())->method('debug');
		$this->logger->expects($this->never())->method('warning');

		$this->listener->handle($event);
	}

	/**
	 * Create a mock BeforeTemplateRenderedEvent that looks like a Mail app event.
	 *
	 * The listener checks for BeforeTemplateRenderedEvent and then
	 * verifies $event->getResponse()->getApp() === 'mail'.
	 *
	 * @return BeforeTemplateRenderedEvent&MockObject
	 */
	/**
	 * A register lookup that fails is a warning, and no sidebar is injected.
	 *
	 * @return void
	 */
	public function testARegisterLookupThatFailsIsAWarningAndInjectsNothing(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');
		$this->userSession->method('getUser')->willReturn($user);
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->registerMapper->method('findListed')->willThrowException(new \RuntimeException('registers table missing'));

		$this->logger->expects($this->once())->method('warning')
			->with('Could not check register access for mail sidebar: {error}', ['error' => 'registers table missing']);
		$this->logger->expects($this->never())->method('debug');

		$this->listener->handle($this->createMailEvent());
	}

	/**
	 * A mail user who can reach a register gets the sidebar.
	 *
	 * @return void
	 */
	public function testAUserWithARegisterGetsTheSidebar(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('testuser');
		$this->userSession->method('getUser')->willReturn($user);
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->registerMapper->method('findListed')->willReturn([new \OCA\OpenRegister\Db\Register()]);

		$this->logger->expects($this->once())->method('debug')
			->with('Mail sidebar script injected for user {user}', ['user' => 'testuser']);

		$this->listener->handle($this->createMailEvent());
	}

	/**
	 * Another app's page is left alone.
	 *
	 * @return void
	 */
	public function testAnotherAppsPageIsLeftAlone(): void {
		$response = $this->createMock(TemplateResponse::class);
		$response->method('getApp')->willReturn('files');
		$event = $this->createMock(BeforeTemplateRenderedEvent::class);
		$event->method('getResponse')->willReturn($response);
		$this->userSession->expects($this->never())->method('getUser');

		$this->listener->handle($event);
	}

	private function createMailEvent(): BeforeTemplateRenderedEvent&MockObject {
		$response = $this->createMock(TemplateResponse::class);
		$response->method('getApp')->willReturn('mail');

		$event = $this->createMock(BeforeTemplateRenderedEvent::class);
		$event->method('getResponse')->willReturn($response);

		return $event;
	}
}
