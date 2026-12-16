<?php

/**
 * The record import, sync record and note bundles keep the services they are built with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\RecordImportControllerServices;
use OCA\OpenRegister\Controller\Support\RecordImportOutcome;
use OCA\OpenRegister\Controller\Support\RecordImportReading;
use OCA\OpenRegister\Controller\Support\RecordImportTargets;
use OCA\OpenRegister\Controller\Support\SyncRecordsCaller;
use OCA\OpenRegister\Controller\Support\SyncRecordsControllerServices;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Files\Service\NoteTimeline;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper;
use OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport;
use OCA\OpenRegister\Service\Import\RecordImport\ImportProgress;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportService;
use OCA\OpenRegister\Service\Sync\SyncRecordResolver;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(RecordImportControllerServices::class)]
#[CoversClass(RecordImportReading::class)]
#[CoversClass(RecordImportOutcome::class)]
#[CoversClass(SyncRecordsControllerServices::class)]
#[CoversClass(NoteTimeline::class)]
#[UsesClass(RecordImportTargets::class)]
#[CoversClass(SyncRecordsCaller::class)]
#[UsesClass(ColumnMapper::class)]
#[UsesClass(FailedRowExport::class)]
#[UsesClass(RecordFileReader::class)]
final class RecordImportSyncNoteBundlesTest extends TestCase {

	public function testRecordImportServicesKeepTargetsReadingOutcomeAndSession(): void {
		$targets  = new RecordImportTargets($this->createMock(RegisterMapperInterface::class), $this->createMock(SchemaMapperInterface::class));
		$reader   = new RecordFileReader();
		$mapper   = new ColumnMapper();
		$importer = $this->createMock(RecordImportService::class);
		$failures = new FailedRowExport($reader);
		$progress = $this->createMock(ImportProgress::class);
		$session  = $this->createMock(IUserSession::class);

		$services = new RecordImportControllerServices(
			$targets,
			new RecordImportReading($reader, $mapper),
			new RecordImportOutcome($importer, $failures, $progress),
			$session
		);

		$this->assertSame($targets, $services->targets);
		$this->assertSame($reader, $services->reading->reader);
		$this->assertSame($mapper, $services->reading->mapper);
		$this->assertSame($importer, $services->outcome->importer);
		$this->assertSame($failures, $services->outcome->failures);
		$this->assertSame($progress, $services->outcome->progress);
		$this->assertSame($session, $services->userSession);
	}

	public function testSyncRecordsServicesKeepMappersResolverAndSession(): void {
		$sources  = $this->createMock(SourceMapperInterface::class);
		$records  = $this->createMock(SyncRecordMapperInterface::class);
		$resolver = $this->createMock(SyncRecordResolver::class);
		$session  = new SyncRecordsCaller($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(LoggerInterface::class));

		$services = new SyncRecordsControllerServices($sources, $records, $resolver, $session);

		$this->assertSame($sources, $services->sources);
		$this->assertSame($records, $services->records);
		$this->assertSame($resolver, $services->resolver);
		$this->assertSame($session, $services->session);
	}

	public function testASyncRecordsCallerWithoutAUserIsNoAdministrator(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$caller = new SyncRecordsCaller($this->createMock(IUserSession::class), $groups, $this->createMock(LoggerInterface::class));

		$this->assertFalse($caller->isAdmin());
	}

	public function testASyncRecordsCallerAsksTheGroupManagerAboutTheUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->with('alice')->willReturn(true);

		$caller = new SyncRecordsCaller($session, $groups, $this->createMock(LoggerInterface::class));

		$this->assertTrue($caller->isAdmin());
	}

	public function testANoteTimelineLeavesTheOptionalCollaboratorsOut(): void {
		$visibility = $this->createMock(ObjectTimelineInterface::class);

		$timeline = new NoteTimeline($visibility);

		$this->assertSame($visibility, $timeline->visibility);
		$this->assertNull($timeline->events);
		$this->assertNull($timeline->closures);
		$this->assertNull($timeline->audience);
	}

	public function testANoteTimelineKeepsEveryCollaborator(): void {
		$visibility = $this->createMock(ObjectTimelineInterface::class);
		$events     = $this->createMock(IEventDispatcher::class);
		$closures   = $this->createMock(EntryClosureCheckInterface::class);
		$audience   = $this->createMock(AudienceGroupCheckInterface::class);

		$timeline = new NoteTimeline($visibility, $events, $closures, $audience);

		$this->assertSame($events, $timeline->events);
		$this->assertSame($closures, $timeline->closures);
		$this->assertSame($audience, $timeline->audience);
	}
}//end class
