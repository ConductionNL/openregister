<?php

/**
 * Tests for TransitionSystemRun: a transition run as the system on behalf of
 * an app is logged and its write runs inside the system frame.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use OCA\OpenRegister\Service\Lifecycle\TransitionRun;
use OCA\OpenRegister\Service\Lifecycle\TransitionSystemRun;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSystemRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRun::class)]
final class TransitionSystemRunTest extends TestCase {
	private function transitionRun(): TransitionRun {
		$object = new ObjectEntity();
		$object->setUuid('u-1');

		return new TransitionRun(
			request: new TransitionRequest(object: $object, action: 'close', data: [], asSystem: true),
			annotation: ['field' => 'status']
		);
	}

	private function session(): IUserSession {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}

	public function testTheWriteRunsAsTheSystemForTheAppAndIsLogged(): void {
		$context = new LifecycleActionContext();
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			self::stringContains(string: 'Transition run as the system on behalf of an app'),
			['app' => 'openregister', 'onBehalfOfApp' => 'learniq', 'caller' => 'anna', 'uuid' => 'u-1', 'action' => 'close']
		);
		$saved = new ObjectEntity();
		$seen = null;

		$systemRun = new TransitionSystemRun(writeBoundary: new LifecycleWriteBoundary(actions: $context), logger: $logger, userSession: $this->session());
		$result = $systemRun->run(
			run: $this->transitionRun(),
			app: 'learniq',
			write: static function () use ($context, $saved, &$seen): ObjectEntity {
				$seen = $context->systemAppFor(uuid: 'u-1');
				return $saved;
			}
		);

		self::assertSame(expected: $saved, actual: $result);
		self::assertSame(expected: 'learniq', actual: $seen);
		self::assertNull(actual: $context->systemAppFor(uuid: 'u-1'));
	}

	public function testTheSystemFrameIsReleasedWhenTheWriteIsRefused(): void {
		$context = new LifecycleActionContext();
		$systemRun = new TransitionSystemRun(writeBoundary: new LifecycleWriteBoundary(actions: $context), logger: $this->createMock(type: LoggerInterface::class), userSession: $this->session());

		try {
			$systemRun->run(run: $this->transitionRun(), app: 'learniq', write: static fn (): ObjectEntity => throw new RuntimeException('refused'));
			self::fail(message: 'The refusal must pass through.');
		} catch (RuntimeException $exception) {
			self::assertSame(expected: 'refused', actual: $exception->getMessage());
		}

		self::assertNull(actual: $context->systemAppFor(uuid: 'u-1'));
	}
}
