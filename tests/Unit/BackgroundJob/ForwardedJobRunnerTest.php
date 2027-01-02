<?php

/**
 * ForwardedJobRunner: the actor-forwarding run offered to jobs outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ActorForwardedJob;
use OCA\OpenRegister\BackgroundJob\ForwardedJobRunner;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\BackgroundJob\ForwardedJobRunner::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\ActorForwardedJob::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deferral\DeferredListenerContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deferral\DeferredEntryStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\BackgroundJob\Support\OrganisationDriftLog::class)]
class ForwardedJobRunnerTest extends TestCase {
	private IUserSession&MockObject $userSession;
	private IUserManager&MockObject $userManager;
	private LoggerInterface&MockObject $logger;
	private ForwardedJobRunner $runner;

	protected function setUp(): void {
		parent::setUp();
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->runner = new ForwardedJobRunner(
			time: $this->createMock(ITimeFactory::class),
			actor: new ActorForwardingServices(
				users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $this->userSession, manager: $this->userManager),
				organisation: $this->createMock(OrganisationService::class),
				logger: $this->logger
			)
		);
	}

	public function testItIsTheActorForwardedJobBoundAsTheCorePort(): void {
		$this->assertInstanceOf(ActorForwardedJob::class, $this->runner);
		$this->assertInstanceOf(ActorForwardedRunInterface::class, $this->runner);
		$this->assertSame(ForwardedJobRunner::class, CoreServiceBindings::BINDINGS[ActorForwardedRunInterface::class] ?? null);
	}

	public function testTheWorkGetsTheEntriesWhileTheCapturedUserIsImpersonatedAndTheSessionIsRestored(): void {
		$alice = $this->createMock(IUser::class);
		$previous = $this->createMock(IUser::class);
		$this->userManager->method('get')->with('alice')->willReturn($alice);
		$this->userSession->method('getUser')->willReturn($previous);
		$current = $previous;
		$this->userSession->method('setUser')->willReturnCallback(function ($user) use (&$current): void {
			$current = $user;
		});

		$seen = [];
		$argument = (new DeferredListenerContext(userId: 'alice', orgUuid: null, entries: [['uuid' => 'a'], ['uuid' => 'b']]))->toJobArguments();
		$this->runner->runForwarded(
			argument: $argument,
			job: 'Some\\Job',
			work: function (array $entries) use (&$seen, &$current, $alice): void {
				$seen = [$entries, $current === $alice];
			}
		);

		$this->assertSame([[['uuid' => 'a'], ['uuid' => 'b']], true], $seen);
		$this->assertSame($previous, $current);
	}

	public function testAnArgumentWithoutEntriesRunsNoWorkAndNamesTheCallingJob(): void {
		$this->logger->expects($this->once())->method('info')
			->with($this->stringContains('carried no entries'), $this->callback(
				fn (array $context): bool => $context['job'] === 'Some\\Job'
			));

		$ran = false;
		$this->runner->runForwarded(argument: [], job: 'Some\\Job', work: function () use (&$ran): void {
			$ran = true;
		});

		$this->assertFalse($ran);
	}

	public function testAThrowingWorkStillRestoresTheSession(): void {
		$this->userManager->method('get')->willReturn($this->createMock(IUser::class));
		$restored = [];
		$this->userSession->method('setUser')->willReturnCallback(function ($user) use (&$restored): void {
			$restored[] = $user;
		});

		$argument = (new DeferredListenerContext(userId: 'alice', orgUuid: null, entries: [['uuid' => 'a']]))->toJobArguments();
		try {
			$this->runner->runForwarded(argument: $argument, job: 'Some\\Job', work: function (): void {
				throw new \RuntimeException('boom');
			});
			$this->fail('The work\'s exception propagates');
		} catch (\RuntimeException $e) {
			$this->assertSame('boom', $e->getMessage());
		}

		$this->assertNull(end($restored));
	}
}
