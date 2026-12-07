<?php

/**
 * Branches of the destruction scope that no other test entered.
 *
 * A member whose store cannot be counted reads as zero and is logged, the
 * preview still offers the destruction; the files member deletes the object's
 * bound folder and reports what the preview promised, and reports nothing when
 * the object has no folder; the timeline member destroys the links and reports
 * the promised count; a member that fails is reported and the others still go.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTimelineLinksInterface;
use OCA\OpenRegister\Service\Deletion\DestructionCompanions;
use OCA\OpenRegister\Service\Deletion\DestructionScope;
use OCA\OpenRegister\Service\Deletion\DestructionScopeReader;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use RuntimeException;
use Stringable;

final class DestructionScopeMemberBranchesTest extends TestCase {
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('zaak-200');

		return $object;
	}//end object()

	private function schema(array $scope): Schema {
		$schema = new Schema();
		$schema->setArchive([DestructionScope::SCHEMA_KEY => $scope]);

		return $schema;
	}//end schema()

	private function service(DestructionCompanions $companions, ?AbstractLogger $logger = null): DestructionScopeService {
		$logger ??= new NullLogger();

		return new DestructionScopeService(
			new AuditRecording($this->createMock(AuditTrailMapper::class), $logger),
			new DestructionScopeReader(),
			$companions
		);
	}//end service()

	private function recordingLogger(): AbstractLogger {
		return new class extends AbstractLogger {
			/** @var array<int, array{level: string, message: string, context: array}> */
			public array $records = [];

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->records[] = ['level' => (string)$level, 'message' => (string)$message, 'context' => $context];
			}//end log()
		};
	}//end recordingLogger()

	public function testAMemberThatCannotBeCountedReadsAsZeroAndIsLogged(): void {
		$notes = $this->createMock(NoteService::class);
		$notes->method('countNotesForObject')->willThrowException(new RuntimeException('notes table gone'));

		$relations = $this->createMock(ObjectTimelineLinksInterface::class);
		$relations->method('countTimelineLinks')->willReturn(3);

		$logger  = $this->recordingLogger();
		$preview = $this->service(new DestructionCompanions($notes, null, null, $relations), $logger)->preview(
			$this->object(),
			$this->schema([DestructionScope::NOTES, DestructionScope::TIMELINE])
		);

		self::assertSame(0, $preview['counts'][DestructionScope::NOTES]);
		self::assertSame(3, $preview['counts'][DestructionScope::TIMELINE]);
		self::assertSame(3, $preview['total']);
		self::assertTrue($preview['destroyable'], 'a count that failed does not make the scope unclear');

		$warnings = array_values(array_filter($logger->records, static fn (array $r): bool => $r['level'] === 'warning'));
		self::assertCount(1, $warnings);
		self::assertSame('[DestructionScope] Could not count scope member', $warnings[0]['message']);
		self::assertSame(DestructionScope::NOTES, $warnings[0]['context']['member']);
		self::assertSame('zaak-200', $warnings[0]['context']['uuid']);
		self::assertSame('notes table gone', $warnings[0]['context']['error']);
	}//end testAMemberThatCannotBeCountedReadsAsZeroAndIsLogged()

	public function testTheFilesMemberDeletesTheBoundFolderAndReportsThePromisedCount(): void {
		$files = $this->createMock(FileService::class);
		$files->method('getFiles')->willReturn([['id' => 1], ['id' => 2], ['id' => 3]]);

		$folder = $this->createMock(Folder::class);
		$folder->expects(self::once())->method('delete');

		$folders = $this->createMock(ObjectFolderLookupInterface::class);
		$folders->expects(self::once())
			->method('getObjectFolder')
			->with(self::callback(static fn ($object): bool => $object instanceof ObjectEntity && $object->getUuid() === 'zaak-200'))
			->willReturn($folder);

		$report = $this->service(new DestructionCompanions(null, $files, null, null, $folders))->destroy(
			$this->object(),
			$this->schema([DestructionScope::FILES])
		);

		self::assertSame([DestructionScope::FILES => 3], $report['destroyed']);
		self::assertSame(3, $report['total']);
		self::assertSame([], $report['failed']);
	}//end testTheFilesMemberDeletesTheBoundFolderAndReportsThePromisedCount()

	public function testAnObjectWithoutAFolderDestroysNoFiles(): void {
		$files = $this->createMock(FileService::class);
		$files->method('getFiles')->willReturn([['id' => 1]]);

		$folders = $this->createMock(ObjectFolderLookupInterface::class);
		$folders->method('getObjectFolder')->willReturn(null);

		$report = $this->service(new DestructionCompanions(null, $files, null, null, $folders))->destroy(
			$this->object(),
			$this->schema([DestructionScope::FILES])
		);

		self::assertSame([DestructionScope::FILES => 0], $report['destroyed'], 'no folder, nothing went, whatever the preview counted');
		self::assertSame(0, $report['total']);
	}//end testAnObjectWithoutAFolderDestroysNoFiles()

	public function testTheTimelineMemberDestroysTheLinksAndReportsThePromisedCount(): void {
		$relations = $this->createMock(ObjectTimelineLinksInterface::class);
		$relations->method('countTimelineLinks')->willReturn(5);
		$relations->expects(self::once())->method('destroyTimelineLinks')->with('zaak-200');

		$report = $this->service(new DestructionCompanions(null, null, null, $relations))->destroy(
			$this->object(),
			$this->schema([DestructionScope::TIMELINE])
		);

		self::assertSame([DestructionScope::TIMELINE => 5], $report['destroyed']);
		self::assertSame(5, $report['total']);
	}//end testTheTimelineMemberDestroysTheLinksAndReportsThePromisedCount()

	public function testAFailingMemberIsReportedAndTheOthersStillGo(): void {
		$files = $this->createMock(FileService::class);
		$files->method('getFiles')->willReturn([['id' => 1], ['id' => 2]]);

		$folder = $this->createMock(Folder::class);
		$folder->method('delete')->willThrowException(new RuntimeException('storage offline'));

		$folders = $this->createMock(ObjectFolderLookupInterface::class);
		$folders->method('getObjectFolder')->willReturn($folder);

		$relations = $this->createMock(ObjectTimelineLinksInterface::class);
		$relations->method('countTimelineLinks')->willReturn(4);
		$relations->expects(self::once())->method('destroyTimelineLinks');

		$logger = $this->recordingLogger();
		$report = $this->service(new DestructionCompanions(null, $files, null, $relations, $folders), $logger)->destroy(
			$this->object(),
			$this->schema([DestructionScope::FILES, DestructionScope::TIMELINE])
		);

		self::assertSame([DestructionScope::FILES => 'storage offline'], $report['failed']);
		self::assertSame([DestructionScope::TIMELINE => 4], $report['destroyed']);
		self::assertSame(4, $report['total'], 'the failed member counts for nothing');

		$errors = array_values(array_filter($logger->records, static fn (array $r): bool => $r['level'] === 'error'));
		self::assertCount(1, $errors);
		self::assertSame(DestructionScope::FILES, $errors[0]['context']['member']);
	}//end testAFailingMemberIsReportedAndTheOthersStillGo()
}//end class
