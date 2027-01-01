<?php

/**
 * Tail tests for NotesController: a note the service refuses as an invalid argument.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Notifications\Controller\NotesController;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\NotesControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The service's own refusal reaches the caller as a 400 with its message.
 */
#[CoversClass(NotesController::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\AddressedObject::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NotePath::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteStep::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteAudienceCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteCreation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteEditing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteFailures::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteObjectRoute::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteSteps::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteVisibilityGuard::class)]
final class NotesControllerTailTest extends TestCase {

	/**
	 * An InvalidArgumentException from createNote is a 400 carrying its message.
	 *
	 * @return void
	 */
	public function testAnInvalidArgumentFromTheServiceIsA400(): void {
		$object = new ObjectEntity();
		$object->setId(1);
		$object->setUuid('uuid-123');
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['message' => 'Hallo']);
		$noteService = $this->createMock(NoteService::class);
		$noteService->expects($this->once())->method('createNote')
			->willThrowException(new InvalidArgumentException('The message is too long'));
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('getObject')->willReturn($object);
		$visibility = $this->createMock(TimelineVisibilityService::class);
		$visibility->method('isKnownValue')->willReturn(true);
		$visibility->method('normalise')->willReturn('internal');

		$controller = NotesControllerFactory::create(
			$request,
			$noteService,
			$objectService,
			$visibility,
			$this->createMock(TimelineWriteService::class)
		);
		$response = $controller->create('reg', 'schema', 'obj-id');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'The message is too long'], $response->getData());
	}//end testAnInvalidArgumentFromTheServiceIsA400()
}//end class
