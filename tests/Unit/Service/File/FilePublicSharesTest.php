<?php

/**
 * FilePublicSharesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use DateTime;
use DateTimeZone;
use Exception;
use OCA\OpenRegister\Files\Db\File as FileRow;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Files\Db\PublicationWindow;
use OCA\OpenRegister\Files\Db\PublicShareRequest;
use OCA\OpenRegister\Service\File\FilePublicShares;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The public share of a file and its publication window.
 *
 * @spec openspec/specs/file-publication-window/spec.md#requirement-publishing-records-the-window-req-fpw-104
 */
final class FilePublicSharesTest extends TestCase {

	/** @var list<string> */
	private array $calls = [];

	private function shares(FileMapper $mapper): FilePublicShares {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('openregister');
		$fileService = $this->createMock(FileHandlerSupportInterface::class);
		$fileService->method('getUser')->willReturn($user);
		return new FilePublicShares($mapper, $this->createMock(LoggerInterface::class), $fileService);
	}

	private function node(int $id): File {
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn($id);
		$node->method('getName')->willReturn('besluit.pdf');
		return $node;
	}

	public function testAWindowWithoutAnEndIsPublishedNow(): void {
		$before = new DateTime();
		$window = $this->shares($this->createMock(FileMapper::class))->window(null);
		$this->assertNull($window->depublished);
		$this->assertGreaterThanOrEqual($before, $window->published);
		$this->assertLessThanOrEqual(new DateTime(), $window->published);
	}

	public function testAnEndInThePastIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('A depublication date must lie in the future');
		$this->shares($this->createMock(FileMapper::class))->window(new DateTime('-1 minute'));
	}

	public function testTheEndIsStoredInUtcAtTheSameInstant(): void {
		$end    = new DateTime('+2 days', new DateTimeZone('Europe/Amsterdam'));
		$window = $this->shares($this->createMock(FileMapper::class))->window($end);
		$this->assertSame('UTC', $window->depublished->getTimezone()->getName());
		$this->assertSame($end->getTimestamp(), $window->depublished->getTimestamp());
		$this->assertSame('Europe/Amsterdam', $end->getTimezone()->getName(), 'the caller\'s date is not changed');
	}

	public function testOpenWritesTheWindowBeforeTheShareThatReadsIt(): void {
		$end = new DateTime('2030-01-01 00:00:00', new DateTimeZone('UTC'));
		$row = new FileRow();
		$row->setDepublished($end);
		$mapper = $this->createMock(FileMapper::class);
		$mapper->method('setPublicationWindowForFile')->willReturnCallback(function (int $fileId) use ($row): FileRow {
			$this->calls[] = 'window:' . $fileId;
			return $row;
		});
		$mapper->method('findByFileId')->willReturn($row);
		$mapper->method('publishFile')->willReturnCallback(function (PublicShareRequest $request): array {
			$this->calls[] = 'share:' . $request->fileId . ':' . $request->sharedBy . ':' . $request->depublished?->format('Y-m-d');
			return ['id' => 1, 'token' => 't', 'accessUrl' => 'u'];
		});

		$this->shares($mapper)->open($this->node(7), new PublicationWindow(published: new DateTime(), depublished: $end));
		$this->assertSame(['window:7', 'share:7:openregister:2030-01-01'], $this->calls);
	}

	public function testAShareThatCannotBeCreatedFailsThePublication(): void {
		$mapper = $this->createMock(FileMapper::class);
		$mapper->method('publishFile')->willThrowException(new Exception('db down'));
		$this->expectExceptionMessage('Failed to create share link: db down');
		$this->shares($mapper)->open($this->node(7), new PublicationWindow(published: new DateTime(), depublished: null));
	}

	public function testClosingTheWindowKeepsThePublicationMomentAndEndsItNow(): void {
		$published = new DateTime('2026-01-01 10:00:00');
		$row       = new FileRow();
		$row->setPublished($published);
		$mapper = $this->createMock(FileMapper::class);
		$mapper->method('findByFileId')->with(9)->willReturn($row);
		$mapper->expects($this->once())->method('setPublicationWindowForFile')->with(
			9,
			$this->callback(
				fn (PublicationWindow $window): bool => $window->published == $published
					&& $window->depublished !== null
					&& $window->depublished >= new DateTime('-1 minute')
			)
		)->willReturn($row);
		$this->shares($mapper)->closeWindow(9);
	}

	public function testAFileThatWasNeverPublishedHasNoWindowToClose(): void {
		$mapper = $this->createMock(FileMapper::class);
		$mapper->method('findByFileId')->willReturn(null);
		$mapper->expects($this->never())->method('setPublicationWindowForFile');
		$this->shares($mapper)->closeWindow(9);
	}

	public function testSharesThatCannotBeRemovedFailTheUnpublication(): void {
		$mapper = $this->createMock(FileMapper::class);
		$mapper->method('depublishFile')->willThrowException(new Exception('locked'));
		$this->expectExceptionMessage('Failed to remove share links: locked');
		$this->shares($mapper)->removePublicShares($this->node(3));
	}

	public function testRemovingSharesAsksTheMapperForTheFile(): void {
		$mapper = $this->createMock(FileMapper::class);
		$mapper->expects($this->once())->method('depublishFile')->with(3)->willReturn(['deleted_shares' => 0, 'file_id' => 3]);
		$this->shares($mapper)->removePublicShares($this->node(3));
	}
}
