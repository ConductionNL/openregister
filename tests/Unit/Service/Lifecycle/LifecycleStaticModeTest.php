<?php

/**
 * Tests for LifecycleStaticMode: a static `transitions` map's action listing, its declared inputs, and the move
 * it applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStaticMode;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionInputs;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use OCA\OpenRegister\Service\Lifecycle\TransitionRun;
use OCA\OpenRegister\Service\Lifecycle\TransitionSave;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleStaticMode::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSave::class)]
final class LifecycleStaticModeTest extends TestCase {
	private const ANNOTATION = [
		'field'       => 'status',
		'transitions' => [
			'take-up' => ['from' => ['new'], 'to' => 'open', 'label' => 'Take up', 'inputs' => [['field' => 'note', 'required' => true]]],
			'close'   => ['from' => ['new', 'open'], 'to' => 'closed', 'requires' => 'canClose', 'description' => 'Close it'],
			'reopen'  => ['from' => ['closed'], 'to' => 'open'],
			'broken'  => 'not a declaration',
		],
	];

	/** @var list<TransitionMove> */
	private array $announced = [];

	private ObjectOperationsInterface&MockObject $objects;

	protected function setUp(): void {
		$this->announced = [];
		$this->objects   = $this->createMock(type: ObjectOperationsInterface::class);
	}

	private function mode(?StringTypedValuesRestorerInterface $restorer = null): LifecycleStaticMode {
		$schema = new Schema();
		$schema->setProperties(['status' => ['type' => 'string'], 'note' => ['type' => 'string'], 'meta' => ['type' => 'string']]);

		return new LifecycleStaticMode(
			words: new LifecycleActionWords(l10nFactory: null),
			inputs: new TransitionInputs(),
			save: new TransitionSave(
				writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()),
				objectService: $this->objects,
				userSession: $this->createMock(type: IUserSession::class)
			),
			announce: function (ObjectEntity $object, TransitionMove $move): void {
				$this->announced[] = $move;
			},
			loadSchema: static fn (ObjectEntity $object): Schema => $schema,
			stringTypes: $restorer
		);
	}

	private static function moveRun(string $action, array $data = [], string $status = 'new'): TransitionRun {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setObject(['status' => $status, 'title' => 'Case', 'meta' => ['a' => 1]]);

		return new TransitionRun(
			request: new TransitionRequest(object: $object, action: $action, data: $data, asSystem: false),
			annotation: self::ANNOTATION
		);
	}

	public function testTheListingOffersOnlyTheActionsThatLeaveTheCurrentState(): void {
		$actions = $this->mode()->actions(transitions: self::ANNOTATION['transitions'], current: 'new');

		self::assertSame(expected: ['take-up', 'close'], actual: array_column($actions, 'action'));
		self::assertSame(expected: 'open', actual: $actions[0]['to']);
		self::assertNull(actual: $actions[0]['requires']);
		self::assertNull(actual: $actions[0]['description']);
		self::assertSame(expected: 'Take up', actual: $actions[0]['label']);
		self::assertSame(expected: [['field' => 'note', 'required' => true]], actual: $actions[0]['inputs']);
		self::assertSame(expected: 'canClose', actual: $actions[1]['requires']);
		self::assertSame(expected: 'Close it', actual: $actions[1]['description']);
		self::assertSame(expected: [], actual: $actions[1]['inputs']);
		self::assertArrayNotHasKey(key: 'label', array: $actions[1]);
	}

	public function testTheListingIsEmptyWhenNoActionLeavesTheState(): void {
		self::assertSame(expected: [], actual: $this->mode()->actions(transitions: self::ANNOTATION['transitions'], current: 'archived'));
	}

	public function testDeclaredInputsArePublishedOrNullForAnUndeclaredAction(): void {
		$mode = $this->mode();

		self::assertSame(expected: [['field' => 'note', 'required' => true]], actual: $mode->declaredInputs(annotation: self::ANNOTATION, action: 'take-up'));
		self::assertSame(expected: [], actual: $mode->declaredInputs(annotation: self::ANNOTATION, action: 'reopen'));
		self::assertNull(actual: $mode->declaredInputs(annotation: self::ANNOTATION, action: 'broken'));
		self::assertNull(actual: $mode->declaredInputs(annotation: self::ANNOTATION, action: 'missing'));
	}

	public function testAMoveSavesTheInputsAndTheTargetStateThroughTheRestorerAndAnnouncesIt(): void {
		$saved = new ObjectEntity();
		$this->objects->expects($this->once())->method('saveObject')
			->with(self::callback(callback: static fn (array $data): bool => $data['status'] === 'open'
				&& $data['note'] === 'Taken'
				&& $data['meta'] === '{"a":1}'
				&& $data['title'] === 'Case'))
			->willReturn($saved);

		// Only the keys the move did not write go to the restorer: not the input, not the lifecycle field.
		$restorer = $this->createMock(type: StringTypedValuesRestorerInterface::class);
		$restorer->expects($this->once())->method('restoreStringTypedValues')
			->with(self::anything(), ['meta' => ['type' => 'string']])
			->willReturnCallback(static function (array $data, array $properties): array {
				$data['meta'] = json_encode($data['meta']);
				return $data;
			});

		self::assertSame(expected: $saved, actual: $this->mode(restorer: $restorer)->apply(run: self::moveRun(action: 'take-up', data: ['note' => 'Taken'])));
		self::assertCount(expectedCount: 1, haystack: $this->announced);
		self::assertSame(expected: 'take-up', actual: $this->announced[0]->action);
		self::assertSame(expected: 'new', actual: $this->announced[0]->from);
		self::assertSame(expected: 'open', actual: $this->announced[0]->to);
	}

	public function testTheStatusWriteWinsOverAnInputOfTheSameName(): void {
		$annotation                                  = self::ANNOTATION;
		$annotation['transitions']['reopen']['inputs'] = [['field' => 'status', 'required' => false]];
		$object                                      = new ObjectEntity();
		$object->setObject(['status' => 'closed']);
		$run = new TransitionRun(
			request: new TransitionRequest(object: $object, action: 'reopen', data: ['status' => 'new'], asSystem: false),
			annotation: $annotation
		);

		$this->objects->expects($this->once())->method('saveObject')
			->with(self::callback(callback: static fn (array $data): bool => $data['status'] === 'open'))
			->willReturn(new ObjectEntity());

		$this->mode()->apply(run: $run);
	}

	public function testAnUndeclaredActionIsRefusedWithoutASave(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Transition "broken" is not declared on this schema.');

		$this->mode()->apply(run: self::moveRun(action: 'broken'));
	}

	public function testAnActionThatDoesNotLeaveTheCurrentStateIsRefusedWithoutASave(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Transition "reopen" is not allowed from current state "new".');

		$this->mode()->apply(run: self::moveRun(action: 'reopen'));
	}

	public function testAnUndeclaredInputIsRefusedWithoutASave(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(exception: InvalidTransitionInputException::class);

		$this->mode()->apply(run: self::moveRun(action: 'close', data: ['note' => 'x']));
	}

	public function testAcceptedInputsAreTheDeclaredOnesAndAnUndeclaredKeyIsRefused(): void {
		$inputs = [['field' => 'note', 'required' => true]];

		self::assertSame(expected: ['note' => 'Taken'], actual: $this->mode()->acceptInputs(inputs: $inputs, data: ['note' => 'Taken'], action: 'take-up'));
		$this->expectException(exception: InvalidTransitionInputException::class);
		$this->mode()->acceptInputs(inputs: $inputs, data: ['note' => 'Taken', 'other' => 'x'], action: 'take-up');
	}
}
