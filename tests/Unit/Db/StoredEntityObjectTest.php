<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\StoredEntity;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\NoteAccounts;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\Comments\ICommentsManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Contracts name the interfaces; the implementations get the stored row back or refuse.
 */
#[CoversClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[CoversClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\NoteService::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteTimeline::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteLockService::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteCommentView::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteMetadata::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NotePoster::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteReplies::class)]
class StoredEntityObjectTest extends TestCase
{
    public function testAStoredRowComesBackAsItself(): void
    {
        $object = new ObjectEntity();

        $this->assertSame($object, StoredEntity::object(object: $object));
    }//end testAStoredRowComesBackAsItself()

    public function testNullStaysNull(): void
    {
        $this->assertNull(StoredEntity::object(object: null));
    }//end testNullStaysNull()

    public function testAForeignImplementationIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        StoredEntity::object(object: $this->createMock(ObjectEntityInterface::class));
    }//end testAForeignImplementationIsRefused()

    public function testTheLinkAnswersItsSubjectThroughTheContract(): void
    {
        $link = new AccessLink();
        $link->setSubjectType(AccessLink::SUBJECT_FILE);
        $link->setSubjectId('object-uuid:12');

        $this->assertInstanceOf(AccessLinkInterface::class, $link);
        $this->assertSame(AccessLink::SUBJECT_FILE, $link->getSubjectType());
        $this->assertSame('object-uuid:12', $link->getSubjectId());
    }//end testTheLinkAnswersItsSubjectThroughTheContract()

    public function testANoteEditIsAuditedOnTheStoredRow(): void
    {
        $object   = new ObjectEntity();
        $versions = $this->createMock(NoteVersionService::class);
        $versions->expects($this->once())->method('auditEdit')->with($object, ['id' => 7, 'versionCount' => 2])->willReturn(true);

        $this->assertTrue($this->noteService(versions: $versions)->auditEdit(object: $object, note: ['id' => 7, 'versionCount' => 2]));
    }//end testANoteEditIsAuditedOnTheStoredRow()

    public function testANoteCreationIsAuditedOnTheStoredRow(): void
    {
        $object   = new ObjectEntity();
        $versions = $this->createMock(NoteVersionService::class);
        $versions->expects($this->once())->method('auditCreate')->with($object, ['id' => 7, 'message' => 'Hello'])->willReturn(true);

        $this->assertTrue($this->noteService(versions: $versions)->auditCreate(object: $object, note: ['id' => 7, 'message' => 'Hello']));
    }//end testANoteCreationIsAuditedOnTheStoredRow()

    public function testANoteEditOnAForeignObjectWritesNoAuditEntry(): void
    {
        $versions = $this->createMock(NoteVersionService::class);
        $versions->expects($this->never())->method('auditEdit');

        $this->expectException(InvalidArgumentException::class);

        $this->noteService(versions: $versions)->auditEdit(
            object: $this->createMock(ObjectEntityInterface::class),
            note: ['id' => 7, 'versionCount' => 2]
        );
    }//end testANoteEditOnAForeignObjectWritesNoAuditEntry()

    private function noteService(NoteVersionService $versions): NoteService
    {
        return new NoteService(
            commentsManager: $this->createMock(ICommentsManager::class),
            accounts: new NoteAccounts(
                userSession: $this->createMock(IUserSession::class),
                userManager: $this->createMock(IUserManager::class)
            ),
            versions: $versions,
            timeline: new \OCA\OpenRegister\Files\Service\NoteTimeline(
                visibility: $this->createMock(ObjectTimelineInterface::class)
            )
        );
    }//end noteService()
}//end class
