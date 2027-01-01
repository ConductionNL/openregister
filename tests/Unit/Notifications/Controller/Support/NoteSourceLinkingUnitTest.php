<?php

/**
 * NoteSourceLinking: only an administrator links a note to its external source, and only with an externalId.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NoteSourceLinking;
use OCA\OpenRegister\Notifications\Controller\Support\ObjectNote;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteSourceLinking::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\ObjectNote::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteSource::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class NoteSourceLinkingUnitTest extends TestCase {

	/** @var NoteServiceInterface&MockObject */
	private NoteServiceInterface $notes;

	/**
	 * A fresh note service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->notes = $this->createMock(NoteServiceInterface::class);
	}//end setUp()

	/**
	 * The linking, for a reader who is or is not an administrator, or with no audience at all.
	 *
	 * @param bool|null $admin Whether the reader is an administrator; null for no audience.
	 *
	 * @return NoteSourceLinking
	 */
	private function linking(?bool $admin): NoteSourceLinking {
		$audience = null;
		if ($admin !== null) {
			$audience = $this->createMock(TimelineAudience::class);
			$audience->method('readerIsAdministrator')->willReturn($admin);
		}

		return new NoteSourceLinking(new NotesControllerServices(
			noteService: $this->notes,
			objectService: $this->createMock(ObjectOperationsInterface::class),
			visibility: $this->createMock(TimelineVisibilityService::class),
			timeline: $this->createMock(TimelineWriteService::class),
			audience: $audience
		));
	}//end linking()

	/**
	 * Note 12 on an object.
	 *
	 * @return ObjectNote
	 */
	private function target(): ObjectNote {
		return new ObjectNote(object: new ObjectEntity(), noteId: 12);
	}//end target()

	/**
	 * A reader who is not an administrator, or an unknown audience, is refused.
	 *
	 * @return void
	 */
	public function testOnlyAnAdministratorMayLink(): void {
		$this->notes->expects($this->never())->method('linkNote');

		foreach ([false, null] as $admin) {
			$response = $this->linking($admin)->link($this->target(), ['externalId' => 'x-1']);
			$this->assertSame(403, $response->getStatus());
			$this->assertSame(['error' => 'Only an administrator may link a note to its source'], $response->getData());
		}
	}//end testOnlyAnAdministratorMayLink()

	/**
	 * A body that is not an object, or names no externalId, is a 400.
	 *
	 * @return void
	 */
	public function testASourceWithoutAnExternalIdIsRefused(): void {
		$this->notes->expects($this->never())->method('linkNote');

		foreach (['x-1', [], ['system' => 'zaaksysteem'], ['externalId' => '  ']] as $raw) {
			$response = $this->linking(true)->link($this->target(), $raw);
			$this->assertSame(400, $response->getStatus());
			$this->assertSame(['error' => 'A source link needs an externalId'], $response->getData());
		}
	}//end testASourceWithoutAnExternalIdIsRefused()

	/**
	 * An administrator's link with an externalId is stored on the note and its result returned.
	 *
	 * @return void
	 */
	public function testAnAdministratorLinksTheNote(): void {
		$this->notes->expects($this->once())->method('linkNote')->with(
			12,
			$this->callback(static fn (NoteSource $source): bool => $source->externalId() === 'x-1')
		)->willReturn(['id' => 12, 'source' => ['externalId' => 'x-1']]);

		$response = $this->linking(true)->link($this->target(), ['externalId' => 'x-1', 'system' => 'zaaksysteem']);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['id' => 12, 'source' => ['externalId' => 'x-1']], $response->getData());
	}//end testAnAdministratorLinksTheNote()
}//end class
