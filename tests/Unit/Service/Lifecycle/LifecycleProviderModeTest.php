<?php

/**
 * Tests for LifecycleProviderMode: a provider's actions published on the
 * action contract, and its move announced with the right target state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionProviderInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMode;
use OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove;
use OCA\OpenRegister\Service\Lifecycle\TransitionInputs;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use OCA\OpenRegister\Service\Lifecycle\TransitionRun;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMode::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRun::class)]
final class LifecycleProviderModeTest extends TestCase {
	/** @var list<TransitionMove> */
	private array $announced = [];

	private function mode(LifecycleActionProviderInterface $provider, ?ObjectOperationsInterface $objects = null): LifecycleProviderMode {
		$registry = $this->createMock(type: LifecycleActionProviderRegistry::class);
		$registry->method('resolve')->with('zaak')->willReturn($provider);
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new LifecycleProviderMode(
			move: new LifecycleProviderMove(
				registry: $registry,
				objectService: ($objects ?? $this->createMock(type: ObjectOperationsInterface::class)),
				userSession: $session,
				logger: $this->createMock(type: LoggerInterface::class)
			),
			inputs: new TransitionInputs(),
			announce: function (ObjectEntity $object, TransitionMove $move): void {
				$this->announced[] = $move;
			}
		);
	}

	private static function object(string $status): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['status' => $status]);

		return $object;
	}

	public function testEntriesAreDroppedOrPublishedOnTheContract(): void {
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->method('availableActions')->willReturn([
			'junk',
			['to' => 'x'],
			['action' => 'go', 'to' => 'done'],
			['action' => 'close', 'to' => 'closed', 'requires' => 'manage', 'label' => 'Close', 'blocked' => 1, 'inputs' => [['field' => 'reason', 'required' => true]]],
		]);

		self::assertSame(
			expected: [
				['action' => 'go', 'to' => 'done', 'requires' => null, 'description' => null, 'inputs' => []],
				[
					'action' => 'close',
					'to' => 'closed',
					'requires' => 'manage',
					'description' => null,
					'inputs' => [['field' => 'reason', 'required' => true]],
					'label' => 'Close',
					'blocked' => true,
				],
			],
			actual: $this->mode(provider: $provider)->actions(object: self::object(status: 'open'), tag: 'zaak')
		);
	}

	public function testTheMoveIsAnnouncedWithTheReportedTarget(): void {
		$this->announced = [];
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->expects($this->once())->method('execute')->willReturn(['to' => 'archived']);
		$reRead = self::object(status: 'closed');
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($reRead);
		$run = new TransitionRun(
			request: new TransitionRequest(object: self::object(status: 'open'), action: 'close', data: [], asSystem: false),
			annotation: ['field' => 'status']
		);

		self::assertSame(expected: $reRead, actual: $this->mode(provider: $provider, objects: $objects)->apply(run: $run, tag: 'zaak'));
		self::assertCount(expectedCount: 1, haystack: $this->announced);
		self::assertSame(expected: ['close', 'open', 'archived'], actual: [$this->announced[0]->action, $this->announced[0]->from, $this->announced[0]->to]);
	}

	public function testWithoutAReportedTargetTheStoredStateIsAnnounced(): void {
		$this->announced = [];
		$provider = $this->createMock(type: LifecycleActionProviderInterface::class);
		$provider->method('execute')->willReturn(['status' => 'whatever']);
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(self::object(status: 'closed'));
		$run = new TransitionRun(
			request: new TransitionRequest(object: self::object(status: 'open'), action: 'close', data: [], asSystem: true),
			annotation: ['field' => 'status']
		);

		$this->mode(provider: $provider, objects: $objects)->apply(run: $run, tag: 'zaak');
		self::assertSame(expected: 'closed', actual: $this->announced[0]->to);
	}
}
