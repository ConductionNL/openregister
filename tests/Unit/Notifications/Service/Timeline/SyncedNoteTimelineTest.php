<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Service\Timeline\LanguageDetector;
use OCA\OpenRegister\Notifications\Service\Timeline\NoteByline;
use OCA\OpenRegister\Notifications\Service\Timeline\SyncedNoteParts;
use OCA\OpenRegister\Notifications\Service\Timeline\SyncedNoteTimeline;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryRecords;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryGuards;

/**
 * A note a flow wrote is on its object's timeline under the note's own author and time.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
 */
final class SyncedNoteTimelineTest extends TestCase {

	/**
	 * Records the mapper inserted or updated.
	 *
	 * @var list<array{0: string, 1: TimelineEntry}>
	 */
	private array $written = [];

	private ?TimelineEntry $existing = null;

	private const EXTERNAL = [
		'id' => 7,
		'message' => 'Looks good to me',
		'actorType' => 'external',
		'actorId' => 'jira-5b10',
		'actorDisplayName' => 'Jane Jira',
		'createdAt' => '2024-03-01T09:30:00+00:00',
		'visibility' => 'internal',
	];

	private function service(): TimelineEntryService {
		$mapper = $this->createMock(TimelineEntryMapper::class);
		$mapper->method('findByComment')->willReturnCallback(fn (): ?TimelineEntry => $this->existing);
		$mapper->method('insert')->willReturnCallback(function (TimelineEntry $e): TimelineEntry {
			$this->written[] = ['insert', $e];
			return $e;
		});
		$mapper->method('update')->willReturnCallback(function (TimelineEntry $e): TimelineEntry {
			$this->written[] = ['update', $e];
			return $e;
		});
		$visibility = $this->createMock(TimelineVisibilityService::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $v): string => ($v === 'public' ? 'public' : 'internal'));

		// The run's caller is someone else: the record must never be credited to them.
		$caller = $this->createMock(IUser::class);
		$caller->method('getUID')->willReturn('run-owner');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($caller);

		return new TimelineEntryService(
			new TimelineEntryRecords(entryMapper: $mapper, kinds: $this->createMock(TimelineKindService::class), languages: new LanguageDetector()),
			$visibility,
			new TimelineEntryGuards(
				audience: new TimelineAudience(userSession: $session, groups: null)
			),
			$this->createMock(LoggerInterface::class)
		);
	}

	private function timeline(array $note, ?LoggerInterface $logger = null): SyncedNoteTimeline {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('getNote')->willReturn($note);

		return new SyncedNoteTimeline(new SyncedNoteParts($notes, $this->service()), $logger ?? $this->createMock(LoggerInterface::class));
	}

	public function testAnExternalAuthorsNoteGetsARecordUnderTheirNameAndTheSourcesTime(): void {
		$this->timeline(self::EXTERNAL)->recordSyncedNote('case-1', 7);

		$this->assertCount(1, $this->written);
		[$how, $entry] = $this->written[0];
		$this->assertSame('insert', $how);
		$this->assertSame('case-1', $entry->getObjectUuid());
		$this->assertSame(7, $entry->getCommentId());
		$this->assertSame('external:Jane Jira', $entry->getAuthor());
		$this->assertSame('2024-03-01T09:30:00+00:00', $entry->getCreated()->format(DATE_ATOM));
		$this->assertSame('Looks good to me', $entry->getMessage());
	}

	public function testTheRecordOfAnExternalAuthorReadsAsExternal(): void {
		$this->timeline(self::EXTERNAL)->recordSyncedNote('case-1', 7);

		$json = $this->written[0][1]->jsonSerialize();

		$this->assertTrue($json['authorExternal']);
		$this->assertSame('Jane Jira', $json['authorDisplayName']);
	}

	public function testAnAccountsNoteIsFiledUnderTheAccountNotTheRunOwner(): void {
		$this->timeline(['actorType' => 'users', 'actorId' => 'anna'] + self::EXTERNAL)->recordSyncedNote('case-1', 7);

		$entry = $this->written[0][1];
		$this->assertSame('anna', $entry->getAuthor());
		$this->assertArrayNotHasKey('authorExternal', $entry->jsonSerialize());
	}

	public function testAnExistingRecordIsBroughtInLineInsteadOfDoubled(): void {
		$this->existing = new TimelineEntry();
		$this->existing->setCommentId(7);
		$this->existing->setAuthor('run-owner');
		$this->existing->setMessage('Old text');

		$this->timeline(['message' => 'New text'] + self::EXTERNAL)->recordSyncedNote('case-1', 7);

		$this->assertSame('update', $this->written[0][0]);
		$this->assertSame($this->existing, $this->written[0][1]);
		$this->assertSame('New text', $this->existing->getMessage());
		$this->assertSame('external:Jane Jira', $this->existing->getAuthor());
	}

	public function testAFailingRecordIsLoggedAndNeverThrown(): void {
		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('getNote')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new SyncedNoteTimeline(new SyncedNoteParts($notes, $this->service()), $logger))->recordSyncedNote('case-1', 7);

		$this->assertSame([], $this->written);
	}

	public function testAnActorThatIsNeitherAnAccountNorExternalHasNoAuthor(): void {
		$byline = new NoteByline('case-1', ['actorType' => 'openregister_links', 'actorId' => 'link-1']);

		$this->assertNull($byline->author());
	}

	public function testALongExternalNameIsCutToTheColumn(): void {
		$byline = new NoteByline('case-1', ['actorDisplayName' => str_repeat('n', 100)] + self::EXTERNAL);

		$this->assertSame(64, mb_strlen((string)$byline->author()));
	}

	public function testAnUnreadableTimeFallsBackToNow(): void {
		$byline = new NoteByline('case-1', ['createdAt' => 'not a time'] + self::EXTERNAL);

		$this->assertEqualsWithDelta((new DateTime())->getTimestamp(), $byline->created()->getTimestamp(), 5);
	}

	public function testTheAudienceIsCarriedOnlyWhenTheNoteHasOne(): void {
		$this->assertArrayNotHasKey('audienceGroups', (new NoteByline('case-1', self::EXTERNAL))->data());
		$this->assertSame(['hr'], (new NoteByline('case-1', ['audienceGroups' => ['hr']] + self::EXTERNAL))->data()['audienceGroups']);
	}
}
