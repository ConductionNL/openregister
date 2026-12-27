<?php

/**
 * NoteReading lists an object's notes under the visibility the caller may see, and hides a version history it may not.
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
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Notifications\Controller\Support\NoteReading;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoteReading::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(NotesControllerServices::class)]
#[UsesClass(ObjectNotesQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class NoteReadingTest extends TestCase {

	private NoteServiceInterface&MockObject $notes;

	private TimelineVisibilityService&MockObject $visibility;

	private function reading(): NoteReading {
		$this->notes = $this->createMock(NoteServiceInterface::class);
		$this->visibility = $this->createMock(TimelineVisibilityService::class);

		return new NoteReading(
			new NotesControllerServices(
				$this->notes,
				$this->createMock(ObjectOperationsInterface::class),
				$this->visibility,
				$this->createMock(TimelineWriteService::class)
			)
		);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return $object;
	}

	public function testTheListCarriesTheEffectiveFilterThePageAndTheCallersRightToSetVisibility(): void {
		$reading = $this->reading();
		$this->visibility->method('mayManage')->willReturn(true);
		$this->visibility->expects($this->once())->method('effectiveFilter')->with($this->anything(), 'internal')->willReturn('internal');
		$this->notes->expects($this->once())->method('listNotes')->with(
			$this->callback(
				static fn (ObjectNotesQuery $q): bool => $q->objectUuid === 'obj-1' && $q->visibility === 'internal' && $q->page->limit === 10 && $q->page->offset === 20
			)
		)->willReturn([['id' => 1], ['id' => 2]]);

		$response = $reading->list($this->object(), ['visibility' => 'internal', 'limit' => '10', 'offset' => '20']);

		$this->assertSame(
			['results' => [['id' => 1], ['id' => 2]], 'total' => 2, 'visibility' => 'internal', 'canSetVisibility' => true],
			$response->getData()
		);
	}

	public function testANonTextVisibilityRequestIsTreatedAsNoRequestAndThePageDefaults(): void {
		$reading = $this->reading();
		$this->visibility->method('mayManage')->willReturn(false);
		$this->visibility->expects($this->once())->method('effectiveFilter')->with($this->anything(), null)->willReturn('public');
		$this->notes->expects($this->once())->method('listNotes')->with(
			$this->callback(static fn (ObjectNotesQuery $q): bool => $q->page->limit === 50 && $q->page->offset === 0)
		)->willReturn([]);

		$data = $reading->list($this->object(), ['visibility' => ['internal']])->getData();

		$this->assertSame('public', $data['visibility']);
		$this->assertFalse($data['canSetVisibility']);
	}

	public function testTheVersionsOfAVisibleNoteAreListed(): void {
		$reading = $this->reading();
		$this->notes->method('getNote')->willReturn(['id' => 4]);
		$this->visibility->method('effectiveFilter')->willReturn('public');
		$this->visibility->method('filterRows')->willReturn([['id' => 4]]);
		$this->notes->method('noteVersions')->with(4)->willReturn([['v' => 1], ['v' => 2]]);

		$response = $reading->versions($this->object(), 4);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['v' => 1], ['v' => 2]], 'total' => 2], $response->getData());
	}

	public function testTheVersionsOfANoteTheCallerMaySeeNothingOfLookLikeAMissingNote(): void {
		$reading = $this->reading();
		$this->notes->method('getNote')->willReturn(['id' => 4]);
		$this->visibility->method('effectiveFilter')->willReturn('public');
		$this->visibility->method('filterRows')->willReturn([]);
		$this->notes->expects($this->never())->method('noteVersions');

		$response = $reading->versions($this->object(), 4);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Note not found'], $response->getData());
	}

	public function testANoteOfAnotherObjectAnswers404(): void {
		$reading = $this->reading();
		$this->notes->method('requireNoteOf')->willThrowException(new Exception('not this object\'s note'));
		$this->notes->expects($this->never())->method('noteVersions');

		$this->assertSame(404, $reading->versions($this->object(), 9)->getStatus());
	}
}
