<?php

/**
 * MailThreadService: a filed mail is read with the mails of its thread around it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Mail;

use DateTimeImmutable;
use OCA\OpenRegister\Files\Db\MailHeader;
use OCA\OpenRegister\Files\Db\MailHeaderMapper;
use OCA\OpenRegister\Service\Mail\MailThreadAssembler;
use OCA\OpenRegister\Service\Mail\MailThreadService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * REQ-RTH-011: the thread is built from the `.eml` files in the asked file's
 * folder that the caller may read; the asked file's place in it is returned.
 */
#[CoversClass(\OCA\OpenRegister\Service\Mail\MailThreadService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Mail\MailThreadAssembler::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\MailHeader::class)]
final class MailThreadServiceTest extends TestCase {

	private MailHeaderMapper&MockObject $headers;

	private IRootFolder&MockObject $root;

	/** @var list<list<int>> The file ids each header lookup was asked for. */
	private array $asked = [];

	protected function setUp(): void {
		$this->headers = $this->createMock(MailHeaderMapper::class);
		$this->root = $this->createMock(IRootFolder::class);
		$this->asked = [];
	}//end setUp()

	private function service(): MailThreadService {
		return new MailThreadService(headers: $this->headers, rootFolder: $this->root, assembler: new MailThreadAssembler());
	}//end service()

	private function file(int $id, string $name): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);

		return $file;
	}//end file()

	/**
	 * The asked file in a folder with these siblings.
	 *
	 * @param list<\OCP\Files\Node> $siblings
	 */
	private function folderWith(File&MockObject $asked, array $siblings): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn(array_merge([$asked], $siblings));
		$asked->method('getParent')->willReturn($folder);
		$this->root->method('getById')->with($asked->getId())->willReturn([$asked]);
	}//end folderWith()

	/**
	 * Header rows per file id; the lookup answers the rows of the ids it is asked for.
	 *
	 * @param array<int, MailHeader> $rows
	 */
	private function rows(array $rows): void {
		$this->headers->method('findByFileIds')->willReturnCallback(function (array $fileIds) use ($rows): array {
			$this->asked[] = $fileIds;

			return array_values(array_intersect_key($rows, array_flip($fileIds)));
		});
	}//end rows()

	private static function row(int $fileId, string $messageId, string $inReplyTo = '', array $references = [], ?string $date = null): MailHeader {
		$headers = ['messageId' => $messageId, 'inReplyTo' => $inReplyTo, 'references' => $references];
		if ($date !== null) {
			$headers['date'] = new DateTimeImmutable($date);
		}

		return MailHeader::fromHeaders(fileId: $fileId, headers: $headers);
	}//end row()

	public function testTheAskedMailIsPlacedInItsThreadInDateOrder(): void {
		$asked = $this->file(2, 'Re: Vergunning.eml');
		$this->folderWith($asked, [
			$this->file(1, 'Vergunning.EML'),
			$this->file(3, 'Re: Re: Vergunning.eml'),
			$this->file(4, 'Ander onderwerp.eml'),
		]);
		$this->rows([
			1 => self::row(1, 'a@x', date: '2026-12-01T09:00:00+00:00'),
			2 => self::row(2, 'b@x', inReplyTo: 'a@x', date: '2026-12-02T09:00:00+00:00'),
			3 => self::row(3, 'c@x', references: ['a@x', 'b@x'], date: '2026-12-03T09:00:00+00:00'),
			4 => self::row(4, 'd@x', date: '2026-12-02T10:00:00+00:00'),
		]);

		$out = $this->service()->threadOf(2, static fn (int $id): bool => true);

		$this->assertSame([2, 1, 3, 4], $this->asked[0], 'the asked file first, then its readable .eml siblings');
		$this->assertSame(1, $out['position']);
		$this->assertSame([1, 2, 3], array_column($out['thread'], 'fileId'));
		$this->assertSame(['Vergunning', 'Re: Vergunning', 'Re: Re: Vergunning'], array_column($out['thread'], 'subject'), 'the subject is the file name without .eml, any case');
		$this->assertSame('2026-12-02T09:00:00+00:00', $out['thread'][1]['sentAt']);
		$this->assertSame('', $out['thread'][1]['from'], 'the table holds no sender');
	}//end testTheAskedMailIsPlacedInItsThreadInDateOrder()

	public function testOnlyReadableMailFilesBesideTheAskedOneAreRead(): void {
		$asked = $this->file(10, 'Vraag.eml');
		$subfolder = $this->createMock(Folder::class);
		$subfolder->method('getId')->willReturn(11);
		$subfolder->method('getName')->willReturn('Bijlagen.eml');
		$this->folderWith($asked, [
			$subfolder,
			$this->file(12, 'Antwoord.eml'),
			$this->file(13, 'Geheim.eml'),
			$this->file(14, 'notitie.txt'),
			$this->file(15, 'eml'),
			$this->file(16, 'Doorgestuurd.eml.txt'),
		]);
		$this->rows([]);
		$checked = [];

		$out = $this->service()->threadOf(10, static function (int $id) use (&$checked): bool {
			$checked[] = $id;

			return $id !== 13;
		});

		$this->assertSame([12, 13], $checked, 'only .eml files other than the asked one are checked; never a folder');
		$this->assertSame([10, 12], $this->asked[0]);
		$this->assertSame(['thread' => [], 'position' => null], $out, 'no thread headers stored: no thread');
	}//end testOnlyReadableMailFilesBesideTheAskedOneAreRead()

	public function testAFileThatCannotBeFoundHasNoThread(): void {
		$this->root->method('getById')->willReturn([]);
		$this->rows([5 => self::row(5, 'e@x')]);

		$out = $this->service()->threadOf(5, static fn (int $id): bool => true);

		$this->assertSame([[]], $this->asked);
		$this->assertSame(['thread' => [], 'position' => null], $out);
	}//end testAFileThatCannotBeFoundHasNoThread()

	public function testAFolderThatCannotBeListedLeavesTheAskedMailAlone(): void {
		$asked = $this->file(7, 'Alleen.eml');
		$asked->method('getParent')->willThrowException(new NotFoundException('gone'));
		$this->root->method('getById')->willReturn([$asked]);
		$this->rows([7 => self::row(7, 'g@x', inReplyTo: 'missing@x')]);

		$out = $this->service()->threadOf(7, static fn (int $id): bool => true);

		$this->assertSame([[7]], $this->asked);
		$this->assertCount(2, $out['thread'], 'the mail and the gap of its absent parent');
		$this->assertSame(7, $out['thread'][$out['position']]['fileId']);
		$this->assertNull($out['thread'][$out['position']]['sentAt'], 'no date stored');
		$gaps = array_values(array_filter($out['thread'], static fn (array $node): bool => $node['gap'] === true));
		$this->assertSame('missing@x', $gaps[0]['messageId']);
	}//end testAFolderThatCannotBeListedLeavesTheAskedMailAlone()
}//end class
