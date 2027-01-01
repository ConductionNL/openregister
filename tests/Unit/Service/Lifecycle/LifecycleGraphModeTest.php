<?php

/**
 * Tests for LifecycleGraphMode: a graph-mode lifecycle's action listing and
 * apply path read the same candidates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMode;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionInputs;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use OCA\OpenRegister\Service\Lifecycle\TransitionSave;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMode::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSave::class)]
final class LifecycleGraphModeTest extends TestCase {
	private const GRAPH = ['schema' => 'step', 'parentField' => 'case', 'orderField' => 'pos', 'parentFrom' => 'case', 'allowedMoves' => 'forward'];

	/** @var list<TransitionMove> */
	private array $announced = [];

	private ObjectOperationsInterface&MockObject $objects;

	protected function setUp(): void {
		$this->announced = [];
		$this->objects = $this->createMock(type: ObjectOperationsInterface::class);
		$this->objects->method('findAll')->willReturn([self::step(uuid: 'c', order: 3), self::step(uuid: 'a', order: 1), self::step(uuid: 'b', order: 2)]);
	}

	private static function step(string $uuid, int $order): ObjectEntity {
		$step = new ObjectEntity();
		$step->setUuid($uuid);
		$step->setObject(['pos' => $order, 'name' => 'Step ' . $uuid]);

		return $step;
	}

	private static function subject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setObject(['case' => 'p-1', 'step' => 'b', 'title' => 'Case']);

		return $object;
	}

	private function mode(): LifecycleGraphMode {
		$session = $this->createMock(type: IUserSession::class);

		return new LifecycleGraphMode(
			candidates: new LifecycleGraphCandidates(
				objectService: $this->objects,
				permission: new LifecycleCallerPermission(permissionHandler: $this->createMock(type: ObjectAccessInterface::class), userSession: $session),
				loadSchema: static fn (ObjectEntity $object): mixed => null
			),
			inputs: new TransitionInputs(),
			save: new TransitionSave(writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()), objectService: $this->objects, userSession: $session),
			announce: function (ObjectEntity $object, TransitionMove $move): void {
				$this->announced[] = $move;
			}
		);
	}

	public function testTheListingOffersTheNextSibling(): void {
		$actions = $this->mode()->actions(object: self::subject(), graph: self::GRAPH, field: 'step');

		self::assertSame(expected: ['move-to-c'], actual: array_column($actions, 'action'));
	}

	public function testAnOfferedMoveIsSavedAndAnnounced(): void {
		$saved = new ObjectEntity();
		$this->objects->expects($this->once())->method('saveObject')
			->with(self::callback(callback: static fn (array $data): bool => $data['step'] === 'c' && $data['title'] === 'Case'))
			->willReturn($saved);

		$request = new TransitionRequest(object: self::subject(), action: 'move-to-c', data: [], asSystem: false);

		self::assertSame(expected: $saved, actual: $this->mode()->apply(request: $request, graph: self::GRAPH, field: 'step'));
		self::assertCount(expectedCount: 1, haystack: $this->announced);
		self::assertSame(expected: 'move-to-c', actual: $this->announced[0]->action);
		self::assertSame(expected: 'b', actual: $this->announced[0]->from);
		self::assertSame(expected: 'c', actual: $this->announced[0]->to);
	}

	public function testAMoveThatIsNotOfferedIsRefusedWithoutASave(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Transition "move-to-a" is not allowed from the current state.');

		$request = new TransitionRequest(object: self::subject(), action: 'move-to-a', data: [], asSystem: false);
		$this->mode()->apply(request: $request, graph: self::GRAPH, field: 'step');
	}

	public function testAGraphWithoutFormsRefusesAnyPayload(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: InvalidTransitionInputException::class);

		$request = new TransitionRequest(object: self::subject(), action: 'move-to-c', data: ['note' => 'x'], asSystem: false);
		$this->mode()->apply(request: $request, graph: self::GRAPH, field: 'step');
	}
}
