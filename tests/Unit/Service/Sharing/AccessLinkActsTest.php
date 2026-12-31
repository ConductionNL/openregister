<?php

/**
 * Tests for AccessLinkActs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkActs;
use OCA\OpenRegister\Service\Sharing\LinkAct;
use OCA\OpenRegister\Service\Sharing\LinkFile;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The comment and the upload a link makes.
 */
#[CoversClass(\OCA\OpenRegister\Service\Sharing\AccessLinkActs::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\LinkAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileUpload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\LinkFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\MalwareScanRefusal::class)]
class AccessLinkActsTest extends TestCase {

	/**
	 * A comment is written as the link, publicly visible, on the object's uuid.
	 *
	 * @return void
	 */
	public function testCommentIsWrittenAsTheLink(): void {
		$link = new AccessLink();
		$link->setUuid('l-1');
		$object = new ObjectEntity();
		$object->setUuid('o-1');

		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->once())->method('postNote')
			->with(
				new NoteDraft(objectUuid: 'o-1', message: 'hello', visibility: 'public'),
				new NoteAuthor(type: 'openregister_links', id: 'link:l-1')
			)
			->willReturn(['id' => 9]);
		$files = $this->createMock(ObjectFilesInterface::class);
		$files->expects($this->never())->method('addFile');

		$acts = new AccessLinkActs(notes: $notes, files: $files, malwareCheck: new \OCA\OpenRegister\Tests\Unit\Service\File\PassingUploadMalwareCheck());

		$this->assertSame(['id' => 9], $acts->comment(act: new LinkAct(link: $link, object: $object), message: 'hello'));
	}//end testCommentIsWrittenAsTheLink()

	/**
	 * An upload is stored unshared and returned formatted.
	 *
	 * @return void
	 */
	public function testUploadIsStoredWithoutSharing(): void {
		$object = new ObjectEntity();
		$stored = $this->createMock(File::class);

		$files = $this->createMock(ObjectFilesInterface::class);
		$files->expects($this->once())->method('addFile')
			->with(
				$this->callback(fn (FileTarget $target): bool => $target->object === $object),
				$this->callback(fn (FileUpload $upload): bool => $upload->fileName === 'a.pdf' && $upload->content === 'bytes' && $upload->share === false)
			)
			->willReturn($stored);
		$files->expects($this->once())->method('formatFile')->with($stored)->willReturn(['name' => 'a.pdf', 'shared' => false]);
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->expects($this->never())->method('postNote');

		$acts = new AccessLinkActs(notes: $notes, files: $files, malwareCheck: new \OCA\OpenRegister\Tests\Unit\Service\File\PassingUploadMalwareCheck());

		$this->assertSame(
			['name' => 'a.pdf', 'shared' => false, 'metadata' => ['malwareScan' => \OCA\OpenRegister\Tests\Unit\Service\File\PassingUploadMalwareCheck::VERDICT]],
			$acts->upload(act: new LinkAct(link: new AccessLink(), object: $object), file: new LinkFile(fileName: 'a.pdf', content: 'bytes'))
		);
	}//end testUploadIsStoredWithoutSharing()

	/**
	 * An infected link upload is refused and nothing is stored (REQ-UMS-001).
	 *
	 * @return void
	 */
	public function testAnInfectedUploadIsRefusedAndNotStored(): void {
		$files = $this->createMock(ObjectFilesInterface::class);
		$files->expects($this->never())->method('addFile');
		$acts = new AccessLinkActs(notes: $this->createMock(NoteServiceInterface::class), files: $files, malwareCheck: \OCA\OpenRegister\Tests\Unit\Service\File\PassingUploadMalwareCheck::refusing('eicar.com'));

		$this->expectException(\OCA\OpenRegister\Service\File\MalwareScanRefusal::class);
		$acts->upload(act: new LinkAct(link: new AccessLink(), object: new ObjectEntity()), file: new LinkFile(fileName: 'eicar.com', content: 'X5O!P'));
	}//end testAnInfectedUploadIsRefusedAndNotStored()
}//end class
