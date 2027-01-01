<?php

/**
 * Tests for LifecycleProviderMove: a provider's refusal passes through, any other failure
 * becomes a LifecycleProviderException, and the object is read back afterwards.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LifecycleProviderException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionProviderInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
final class LifecycleProviderMoveTest extends TestCase {
	private function request(bool $asSystem = false): TransitionRequest {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['status' => 'open']);

		return new TransitionRequest(object: $object, action: 'close', data: ['reason' => 'done'], asSystem: $asSystem);
	}

	private function move(LifecycleActionProviderInterface $provider, ?ObjectOperationsInterface $objects = null, ?LoggerInterface $logger = null): LifecycleProviderMove {
		$registry = $this->createMock(type: LifecycleActionProviderRegistry::class);
		$registry->method('resolve')->with('zaak')->willReturn($provider);
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new LifecycleProviderMove(
			registry: $registry,
			objectService: ($objects ?? $this->createMock(type: ObjectOperationsInterface::class)),
			userSession: $session,
			logger: ($logger ?? $this->createMock(type: LoggerInterface::class))
		);
	}

	public function testTheProviderRunsAsTheActingUserAndItsReportIsReturned(): void {
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->expects($this->once())->method('execute')
			->with(self::callback(callback: static fn (array $object): bool => ($object['status'] ?? null) === 'open'), 'anna', 'close', ['reason' => 'done'])
			->willReturn(['to' => 'closed']);

		self::assertSame(expected: ['to' => 'closed'], actual: $this->move(provider: $provider)->execute(tag: 'zaak', request: $this->request()));
	}

	public function testARefusalPassesThroughUnwrapped(): void {
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->method('execute')->willThrowException(new RuntimeException('The deadline has passed'));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The deadline has passed');
		$this->move(provider: $provider)->execute(tag: 'zaak', request: $this->request());
	}

	public function testAnyOtherFailureIsLoggedAndBecomesAProviderException(): void {
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->method('execute')->willThrowException(new Error('broken'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Lifecycle provider "zaak" failed to apply action "close" to object "u-1": broken');

		try {
			$this->move(provider: $provider, logger: $logger)->execute(tag: 'zaak', request: $this->request());
			self::fail(message: 'A provider exception was expected');
		} catch (LifecycleProviderException $e) {
			self::assertSame(expected: 'Lifecycle provider "zaak" could not apply action "close".', actual: $e->getMessage());
			self::assertInstanceOf(expected: Error::class, actual: $e->getPrevious());
		}
	}

	public function testTheObjectIsReadBackUnderTheCallersFilters(): void {
		$stored = new ObjectEntity();
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')
			->with('u-1', null, true, true)
			->willReturn($stored);

		$move = $this->move(provider: $this->createMock(type: LifecycleActionProviderInterface::class), objects: $objects);

		self::assertSame(expected: $stored, actual: $move->reRead(tag: 'zaak', request: $this->request()));
	}

	public function testAnObjectThatCannotBeReadBackIsAProviderException(): void {
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		$move = $this->move(provider: $this->createMock(type: LifecycleActionProviderInterface::class), objects: $objects);

		$this->expectException(exception: LifecycleProviderException::class);
		$this->expectExceptionMessage(message: 'Lifecycle provider "zaak" applied action "close" but the object could not be read back.');
		$move->reRead(tag: 'zaak', request: $this->request(asSystem: true));
	}

	public function testTheProvidersOfferedActionsAreListedForTheActingUser(): void {
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->expects($this->once())->method('availableActions')
			->with(self::callback(callback: static fn (array $object): bool => ($object['status'] ?? null) === 'open'), 'anna')
			->willReturn([['action' => 'close']]);

		self::assertSame(expected: [['action' => 'close']], actual: $this->move(provider: $provider)->listActions(object: $this->request()->object, tag: 'zaak'));
	}

	public function testAProviderThatCannotListIsLoggedAndBecomesAProviderException(): void {
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->method('availableActions')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Lifecycle provider "zaak" failed to list actions for object "u-1": down');

		$this->expectException(exception: LifecycleProviderException::class);
		$this->expectExceptionMessage(message: 'Lifecycle provider "zaak" could not list available actions.');
		$this->move(provider: $provider, logger: $logger)->listActions(object: $this->request()->object, tag: 'zaak');
	}
}
