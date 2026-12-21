<?php

/**
 * How the notes endpoints answer a refused write or a visibility they will not set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Controller\Support\NoteFailures;
use OCA\OpenRegister\Notifications\Controller\Support\NoteVisibilityGuard;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoteFailures::class)]
#[UsesClass(ObjectEntity::class)]
#[CoversClass(NoteVisibilityGuard::class)]
#[UsesClass(NotesControllerServices::class)]
#[UsesClass(NoteLockedException::class)]
#[UsesClass(NoteEditForbiddenException::class)]
class NoteFailuresAndVisibilityGuardTest extends TestCase {

	public function testALockedNoteAnswers423AndAForbiddenEditAnswers403(): void {
		$answer = (new NoteFailures())->ofWrite();

		$locked = $answer(new NoteLockedException(noteId: 5));
		$forbidden = $answer(new NoteEditForbiddenException());

		$this->assertSame(423, $locked->getStatus());
		$this->assertSame(['error' => 'This note is locked and can no longer be changed'], $locked->getData());
		$this->assertSame(403, $forbidden->getStatus());
	}

	public function testAnyOtherWriteFailureIs404WhenItSaysSoAndElse400(): void {
		$answer = (new NoteFailures())->ofWrite();

		$this->assertSame(404, $answer(new Exception('no such note', 404))->getStatus());
		$this->assertSame(400, $answer(new Exception('bad input', 0))->getStatus());
		$this->assertSame(['error' => 'bad input'], $answer(new Exception('bad input'))->getData());
	}

	public function testWithAnswersEveryFailureUnderTheGivenStatus(): void {
		$response = (new NoteFailures())->with(409)(new Exception('conflict'));

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'conflict'], $response->getData());
	}

	private function guard(bool $known, bool $mayManage): NoteVisibilityGuard {
		$visibility = $this->createMock(TimelineVisibilityService::class);
		$visibility->method('isKnownValue')->willReturn($known);
		$visibility->method('mayManage')->willReturn($mayManage);

		return new NoteVisibilityGuard(
			new NotesControllerServices(
				$this->createMock(NoteServiceInterface::class),
				$this->createMock(ObjectOperationsInterface::class),
				$visibility,
				$this->createMock(TimelineWriteService::class)
			)
		);
	}

	public function testAMisspeltVisibilityIsRefusedWith400BeforeAnyRightIsAsked(): void {
		$refusal = $this->guard(known: false, mayManage: true)->refusal(new ObjectEntity(), 'secret');

		$this->assertSame(400, $refusal->getStatus());
		$this->assertSame(['error' => 'Visibility must be either internal or public'], $refusal->getData());
		$this->assertSame(400, $this->guard(known: false, mayManage: true)->refusal(new ObjectEntity(), ['internal'])->getStatus(), 'a non-string value counts as unspelled');
	}

	public function testACallerWithoutTheManageRightIsRefusedWith403(): void {
		$refusal = $this->guard(known: true, mayManage: false)->refusal(new ObjectEntity(), 'public');

		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame(['error' => 'You do not have permission to set the visibility of this note'], $refusal->getData());
	}

	public function testAKnownVisibilityFromAManagerProceeds(): void {
		$this->assertNull($this->guard(known: true, mayManage: true)->refusal(new ObjectEntity(), 'internal'));
	}
}
