<?php

/**
 * NoteJournalDownload: an object's note journal as a Markdown or PDF download.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the note journal download.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\TablePdfRendererInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Notifications\Controller\Support\NoteJournalDownload;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NotesOptionalServices;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Tests for NoteJournalDownload.
 */
class NoteJournalDownloadTest extends TestCase {

	/**
	 * The note service.
	 *
	 * @var NoteServiceInterface&MockObject
	 */
	private NoteServiceInterface&MockObject $notes;

	/**
	 * The visibility service.
	 *
	 * @var TimelineVisibilityService&MockObject
	 */
	private TimelineVisibilityService&MockObject $visibility;

	/**
	 * The queries listNotes() received.
	 *
	 * @var ObjectNotesQuery[]
	 */
	private array $queries = [];

	/**
	 * Mock the note and visibility services; the visibility filter is 'internal'.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->notes      = $this->createMock(NoteServiceInterface::class);
		$this->visibility = $this->createMock(TimelineVisibilityService::class);
		$this->visibility->method('effectiveFilter')->willReturn('internal');
		$this->notes->method('listNotes')->willReturnCallback(
			function (ObjectNotesQuery $query): array {
				$this->queries[] = $query;
				if ($query->page->offset === 0) {
					return [['createdAt' => '2026-01-01T10:00:00Z', 'message' => 'First note', 'actorDisplayName' => 'Alice']];
				}
				return [];
			}
		);
	}

	/**
	 * The download over this PDF renderer.
	 *
	 * @param TablePdfRendererInterface|null $export The PDF renderer.
	 *
	 * @return NoteJournalDownload
	 */
	private function download(?TablePdfRendererInterface $export=null): NoteJournalDownload {
		return new NoteJournalDownload(
			services: new NotesControllerServices(
				noteService: $this->notes,
				objectService: $this->createMock(ObjectOperationsInterface::class),
				visibility: $this->visibility,
				timeline: $this->createMock(TimelineWriteService::class),
				optional: new NotesOptionalServices(export: $export)
			)
		);
	}

	/**
	 * Object obj-1 with this name.
	 *
	 * @param string|null $name The object name.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setName($name);
		return $object;
	}

	/**
	 * The headers the response itself set (getHeaders() also asks the server for a request id).
	 *
	 * @param Response $response The response.
	 *
	 * @return array
	 */
	private static function ownHeaders(Response $response): array {
		return (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}

	/**
	 * The default download is Markdown titled by the object's name.
	 *
	 * @return void
	 */
	public function testMarkdownJournal(): void {
		$this->notes->method('countNotesForObject')->with('obj-1')->willReturn(1);
		$response = $this->download()->of($this->object(' Dossier 7 '), null);
		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('text/markdown; charset=utf-8', self::ownHeaders($response)['Content-Type']);
		$this->assertStringContainsString('journal-obj-1.md', self::ownHeaders($response)['Content-Disposition']);
		$this->assertStringStartsWith('# Journal: Dossier 7', $response->render());
		$this->assertStringContainsString('First note', $response->render());
		$this->assertSame('internal', $this->queries[0]->visibility);
		$this->assertSame('obj-1', $this->queries[0]->objectUuid);
	}

	/**
	 * Without a name the uuid titles the journal.
	 *
	 * @return void
	 */
	public function testAnUnnamedObjectIsTitledByUuid(): void {
		$this->notes->method('countNotesForObject')->willReturn(0);
		$response = $this->download()->of($this->object('  '), 'md');
		$this->assertStringStartsWith('# Journal: obj-1', $response->render());
		$this->assertSame([], $this->queries);
	}

	/**
	 * Notes are read in pages of 100, up to 5000.
	 *
	 * @return void
	 */
	public function testNotesArePagedAndCapped(): void {
		$this->notes->method('countNotesForObject')->willReturnOnConsecutiveCalls(250, 99999);
		$this->download()->of($this->object('x'), null);
		$this->assertSame([0, 100, 200], array_map(static fn (ObjectNotesQuery $q): ?int => $q->page->offset, $this->queries));
		$this->assertSame(100, $this->queries[0]->page->limit);
		$this->queries = [];
		$this->download()->of($this->object('x'), null);
		$this->assertCount(50, $this->queries);
	}

	/**
	 * A PDF without an office server, or without a renderer, is a 501.
	 *
	 * @return void
	 */
	public function testPdfWithoutAnOfficeServerIs501(): void {
		$export = $this->createMock(TablePdfRendererInterface::class);
		$export->method('isPdfAvailable')->willReturn(false);
		$export->expects($this->never())->method('renderRowsToPdf');
		$this->assertSame(OfficeServerRequiredException::HTTP_STATUS, $this->download($export)->of($this->object('x'), 'pdf')->getStatus());
		$this->assertSame(OfficeServerRequiredException::HTTP_STATUS, $this->download()->of($this->object('x'), 'pdf')->getStatus());
	}

	/**
	 * A PDF journal renders the note table.
	 *
	 * @return void
	 */
	public function testPdfJournal(): void {
		$this->notes->method('countNotesForObject')->willReturn(1);
		$export = $this->createMock(TablePdfRendererInterface::class);
		$export->method('isPdfAvailable')->willReturn(true);
		$export->expects($this->once())->method('renderRowsToPdf')
			->with('Journal: Dossier', $this->isType('array'), $this->callback(static fn (array $rows): bool => count($rows) === 1))
			->willReturn('%PDF-1.7');
		$response = $this->download($export)->of($this->object('Dossier'), 'pdf');
		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('application/pdf', self::ownHeaders($response)['Content-Type']);
		$this->assertStringContainsString('journal-obj-1.pdf', self::ownHeaders($response)['Content-Disposition']);
		$this->assertSame('%PDF-1.7', $response->render());
	}

	/**
	 * A renderer refusal is answered: too large with the counts, office loss as 501.
	 *
	 * @return void
	 */
	public function testPdfRendererRefusals(): void {
		$this->notes->method('countNotesForObject')->willReturn(1);
		$export = $this->createMock(TablePdfRendererInterface::class);
		$export->method('isPdfAvailable')->willReturn(true);
		$export->method('renderRowsToPdf')->willReturnOnConsecutiveCalls(
			$this->throwException(new ExportTooLargeException(rowCount: 9000, maxRows: 5000)),
			$this->throwException(new OfficeServerRequiredException())
		);
		$tooLarge = $this->download($export)->of($this->object('x'), 'pdf');
		$this->assertInstanceOf(JSONResponse::class, $tooLarge);
		$this->assertSame(ExportTooLargeException::HTTP_STATUS, $tooLarge->getStatus());
		$this->assertSame('export_too_large', $tooLarge->getData()['error']);
		$this->assertSame([9000, 5000], [$tooLarge->getData()['rowCount'], $tooLarge->getData()['maxRows']]);
		$this->assertSame(OfficeServerRequiredException::HTTP_STATUS, $this->download($export)->of($this->object('x'), 'pdf')->getStatus());
	}
}
