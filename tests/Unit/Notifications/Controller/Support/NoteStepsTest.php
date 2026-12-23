<?php

/**
 * NoteSteps answers each notes route's failure with the status that route owes.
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
use OCA\OpenRegister\Exception\NoteLockedException;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Controller\Support\NoteFailures;
use OCA\OpenRegister\Notifications\Controller\Support\NotePath;
use OCA\OpenRegister\Notifications\Controller\Support\NoteStep;
use OCA\OpenRegister\Notifications\Controller\Support\NoteSteps;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NoteCreation;
use OCA\OpenRegister\Notifications\Controller\Support\NoteEditing;
use OCA\OpenRegister\Notifications\Controller\Support\NoteReading;
use OCA\OpenRegister\Notifications\Controller\Support\NoteVisibilityGuard;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoteSteps::class)]
#[UsesClass(NoteStep::class)]
#[UsesClass(NotePath::class)]
#[UsesClass(NoteFailures::class)]
#[UsesClass(NoteCreation::class)]
#[UsesClass(NoteEditing::class)]
#[UsesClass(NoteReading::class)]
#[UsesClass(NoteVisibilityGuard::class)]
#[UsesClass(NotesControllerServices::class)]
#[UsesClass(NoteLockedException::class)]
class NoteStepsTest extends TestCase {

	private function steps(): NoteSteps {
		return new NoteSteps(
			new NotesControllerServices(
				$this->createMock(NoteServiceInterface::class),
				$this->createMock(ObjectOperationsInterface::class),
				$this->createMock(TimelineVisibilityService::class),
				$this->createMock(TimelineWriteService::class)
			)
		);
	}

	public function testAReadingFailureIs500AndACreationOrVersionsFailureIs400(): void {
		$steps = $this->steps();

		$this->assertSame(500, ($steps->list([])->failure)(new Exception('x'))->getStatus());
		$this->assertSame(400, ($steps->create(new NotePath('r', 's', 'o'), [])->failure)(new Exception('x'))->getStatus());
		$this->assertSame(400, ($steps->versions(3)->failure)(new Exception('x'))->getStatus());
	}

	public function testAWriteRouteAnswersALockedNoteWith423AndAnythingElseWith400(): void {
		$steps = $this->steps();

		foreach ([$steps->update(3, []), $steps->destroy(3), $steps->lock(3)] as $step) {
			$this->assertSame(423, ($step->failure)(new NoteLockedException(noteId: 3))->getStatus());
			$this->assertSame(400, ($step->failure)(new Exception('bad'))->getStatus());
		}
	}
}
