<?php

/**
 * The object-note node: notes as the run identity, dedupe by source id or text, authors.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\SyncedNoteTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAttribution;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteSource;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\FlowRunActor;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectStepRights;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteWriters;
use OCA\OpenRegister\Service\Object\ObjectNoteAsRights;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 * @spec openspec/changes/note-as-another-author-right/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNoteNodeTest extends TestCase {

	/**
	 * Notes stored per object uuid, as the reader lists them.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $stored = [];

	/**
	 * Every note posted, with its author.
	 *
	 * @var list<array{draft: NoteDraft, author: NoteAuthor}>
	 */
	private array $posted = [];

	/**
	 * Note id => source link, for every note an adopting step linked.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $linked = [];

	/**
	 * Note id => new text, for every note a syncing step rewrote.
	 *
	 * @var array<int, string>
	 */
	private array $synced = [];

	/**
	 * Note id => attribution, for every adopted note filed under the step's author.
	 *
	 * @var array<int, NoteAttribution>
	 */
	private array $attributed = [];

	/**
	 * Object uuid and note id of every note put on the timeline.
	 *
	 * @var list<array{0: string, 1: int}>
	 */
	private array $onTimeline = [];

	private ?SyncedNoteTimelineInterface $timeline = null;

	private bool $mayUpdate = true;

	private bool $isAdmin = false;

	/**
	 * The object's resolved authorization block, as the rules answer it.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $block = null;

	/**
	 * Whether the rules grant the asked verb.
	 */
	private bool $granted = false;

	/**
	 * Verb and account of every question asked of the rules.
	 *
	 * @var list<array{0: string, 1: string|null}>
	 */
	private array $asked = [];

	/**
	 * The account ids the user manager knows, enabled.
	 *
	 * @var array<int, string>
	 */
	private array $accounts = ['sync-bot', 'anna'];

	/**
	 * The uid the work ran as.
	 */
	private ?string $ranAs = null;

	protected function setUp(): void {
		parent::setUp();
		$this->timeline = new class ($this->onTimeline) implements SyncedNoteTimelineInterface {
			/** @param list<array{0: string, 1: int}> $seen */
			public function __construct(private array &$seen) {
			}

			public function recordSyncedNote(string $objectUuid, int $noteId): void {
				$this->seen[] = [$objectUuid, $noteId];
			}
		};
	}

	private function node(): ObjectNoteNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $t, array $p = []): string => vsprintf($t, $p));

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(function (IUser $user, callable $operation) {
			$this->ranAs = $user->getUID();
			return $operation();
		});

		$rights = $this->createMock(ObjectUpdateRightsInterface::class);
		$rights->method('mayUpdateObject')->willReturnCallback(fn (): bool => $this->mayUpdate);

		$notes = $this->createMock(NoteServiceInterface::class);
		$notes->method('listNotes')->willReturnCallback(
			fn (ObjectNotesQuery $query): array => array_slice($this->stored[$query->objectUuid] ?? [], (int)$query->page->offset, $query->page->limit)
		);

		$notes->method('postNote')->willReturnCallback(function (NoteDraft $draft, NoteAuthor $author): array {
			$this->posted[] = ['draft' => $draft, 'author' => $author];
			$note = ['id' => count($this->posted), 'message' => $draft->message];
			if ($draft->externalId() !== null) {
				$note['externalId'] = $draft->externalId();
			}

			$this->stored[$draft->objectUuid][] = $note;
			return $note;
		});

		$notes->method('linkNote')->willReturnCallback(function (int $noteId, NoteSource $source): array {
			$this->linked[$noteId] = $source->toArray();
			foreach ($this->stored as $uuid => $list) {
				foreach ($list as $i => $stored) {
					if ($stored['id'] === $noteId && $source->externalId() !== null) {
						$this->stored[$uuid][$i]['externalId'] = $source->externalId();
					}
				}
			}

			return ['id' => $noteId];
		});

		$notes->method('attributeNote')->willReturnCallback(function (int $noteId, NoteAttribution $attribution): array {
			$this->attributed[$noteId] = $attribution;
			return ['id' => $noteId];
		});

		$notes->method('syncNote')->willReturnCallback(function (int $noteId, NoteDraft $draft): array {
			$current = array_values(array_filter($this->stored[$draft->objectUuid] ?? [], static fn (array $n): bool => $n['id'] === $noteId))[0];
			// As NoteSyncGuard::assertSyncable(): only a note whose stored id matches the draft's is rewritten.
			if (($current['externalId'] ?? null) === null || $current['externalId'] !== $draft->externalId()) {
				throw new \RuntimeException('Note is not linked to this source');
			}

			$changed = ($current['message'] !== $draft->message);
			if ($changed === true) {
				$this->synced[$noteId] = $draft->message;
			}

			return ['id' => $noteId, 'synced' => $changed];
		});

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => $this->user($uid));

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(fn (): bool => $this->isAdmin);

		$objects->method('find')->willReturnCallback(static function (string $id): ObjectEntity {
			$object = new ObjectEntity();
			$object->setUuid($id);
			$object->setSchema('7');
			$object->setOwner('sync-bot');
			return $object;
		});

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());

		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('resolveAuthorization')->willReturnCallback(fn (): ?array => $this->block);
		$permissions->method('hasPermission')->willReturnCallback(function (PermissionAsk $ask): bool {
			$this->asked[] = [$ask->action, $ask->check()->userId];
			return $this->granted;
		});

		return new ObjectNoteNode(
			new ObjectStepRights($objects, $rights, $this->createMock(ObjectReadRightsInterface::class), $schemas, new ObjectNoteAsRights($objects, $schemas, $permissions)),
			new FlowRunActor($users, $groups),
			new ObjectNoteWriters($notes, $this->timeline),
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}

	private function user(string $uid): ?IUser {
		if (in_array($uid, $this->accounts, true) === false) {
			return null;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('isEnabled')->willReturn(true);

		return $user;
	}

	/**
	 * @param list<array<string, mixed>> $records
	 *
	 * @return list<array<string, mixed>>
	 */
	private function note(array $records, array $config, array $context = ['runAs' => 'sync-bot']): array {
		$items = array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
		$out   = $this->node()->execute(new FlowNodeCall(items: $items, config: $config, context: $context));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	private static function comments(): array {
		return [
			['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => 'First']],
			['case' => 'case-1', 'comment' => ['id' => 'c-2', 'body' => 'Second']],
		];
	}

	private const BY_SOURCE_ID = ['uuid' => '{{case}}', 'message' => '{{comment.body}}', 'externalId' => '{{comment.id}}', 'dedupe' => 'externalId'];

	private const SYNC_DELETES = ['sync' => true, 'deleted' => '{{comment.deleted}}'] + self::BY_SOURCE_ID;

	public function testNotesAreWrittenAsTheRunIdentityWithTheirSourceId(): void {
		$out = $this->note(self::comments(), self::BY_SOURCE_ID);

		$this->assertSame('sync-bot', $this->ranAs);
		$this->assertSame(['First', 'Second'], array_map(static fn (array $p): string => $p['draft']->message, $this->posted));
		$this->assertSame('c-1', $this->posted[0]['draft']->externalId());
		$this->assertSame('sync-bot', $this->posted[0]['author']->id);
		$this->assertSame([['outcome' => 'created', 'noteId' => 1], ['outcome' => 'created', 'noteId' => 2]], array_column($out, '_note'));
	}

	public function testEveryWrittenNoteIsPutOnItsObjectsTimeline(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);

		$this->assertSame([['case-1', 1], ['case-1', 2]], $this->onTimeline);
	}

	public function testASkippedNoteIsNotPutOnTheTimelineAgain(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);
		$this->onTimeline = [];

		$this->note(self::comments(), self::BY_SOURCE_ID);

		$this->assertSame([], $this->onTimeline);
	}

	public function testASyncedTextAndAnAdoptedNoteRefreshTheirRecord(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);
		$this->onTimeline = [];
		$edited = [['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => 'First, edited']], self::comments()[1]];
		$this->note($edited, ['sync' => true] + self::BY_SOURCE_ID);
		$this->stored['case-2'] = [['id' => 40, 'message' => 'Two words']];
		$this->note([['case' => 'case-2', 'c' => ['id' => 'c-7', 'body' => 'Two words']]], self::ADOPT);

		$this->assertSame([['case-1', 1], ['case-2', 40]], $this->onTimeline);
	}

	public function testADryRunPutsNothingOnTheTimeline(): void {
		$this->simulated(self::comments(), self::BY_SOURCE_ID);

		$this->assertSame([], $this->onTimeline);
	}

	public function testWithoutATimelineTheNotesAreWrittenAsBefore(): void {
		$this->timeline = null;

		$out = $this->note(self::comments(), self::BY_SOURCE_ID);

		$this->assertSame(['created', 'created'], array_column(array_column($out, '_note'), 'outcome'));
	}

	public function testASecondRunSkipsNotesWhoseSourceIdIsThere(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);
		$out = $this->note([...self::comments(), ['case' => 'case-1', 'comment' => ['id' => 'c-3', 'body' => 'Third']]], self::BY_SOURCE_ID);

		$this->assertSame(['present', 'present', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertCount(3, $this->posted);
	}

	public function testASyncingStepRewritesANoteWhoseSourceTextChanged(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);
		$edited = [['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => 'First, edited']], self::comments()[1]];

		$out = $this->note($edited, ['sync' => true] + self::BY_SOURCE_ID);

		$this->assertSame([['outcome' => 'updated', 'noteId' => 1], ['outcome' => 'present', 'noteId' => 2]], array_column($out, '_note'));
		$this->assertSame([1 => 'First, edited'], $this->synced);
		$this->assertCount(2, $this->posted, 'a sync writes no new note');
	}

	public function testASyncingStepMarksANoteWhoseSourceCommentWasDeleted(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);
		$gone = [
			['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => '', 'deleted' => true]],
			['case' => 'case-1', 'comment' => ['id' => 'c-9', 'body' => 'Never copied', 'deleted' => 'true']],
		];

		$out = $this->note($gone, self::SYNC_DELETES);

		$this->assertSame([['outcome' => 'deleted', 'noteId' => 1], ['outcome' => 'absent', 'noteId' => null]], array_column($out, '_note'));
		$this->assertSame(['externalId' => 'c-1', 'metadata' => ['sourceDeleted' => 'true']], $this->linked[1]);
		$this->assertCount(2, $this->posted, 'a deleted comment never writes a note');
		$this->assertSame([], $this->synced, 'the note keeps its text');
	}

	public function testANoteAlreadyMarkedDeletedStaysPresent(): void {
		$this->stored['case-1'] = [['id' => 1, 'message' => 'First', 'externalId' => 'c-1', 'sourceLink' => ['externalId' => 'c-1', 'metadata' => ['sourceDeleted' => 'true']]]];

		$out = $this->note([['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => '', 'deleted' => true]]], self::SYNC_DELETES);

		$this->assertSame('present', $out[0]['_note']['outcome']);
		$this->assertSame([], $this->linked);
	}

	private const BY_NOTE_ID = ['uuid' => '{{case}}', 'message' => '{{comment.body}}', 'noteId' => '{{comment.note}}', 'dedupe' => 'noteId'];

	public function testAStepThatNamesANoteOnTheObjectSkipsIt(): void {
		$this->stored['case-1'] = [['id' => 5, 'message' => 'First', 'externalId' => 'note:5']];

		$out = $this->note([['case' => 'case-1', 'comment' => ['note' => '5', 'body' => 'First']]], self::BY_NOTE_ID);

		$this->assertSame(['outcome' => 'present', 'noteId' => 5], $out[0]['_note']);
		$this->assertSame([], $this->posted);
	}

	public function testANamedNoteIsSyncedWhenItsTextChanged(): void {
		$this->stored['case-1'] = [['id' => 5, 'message' => 'First', 'externalId' => 'note:5']];

		$out = $this->note([['case' => 'case-1', 'comment' => ['note' => '5', 'body' => 'First, edited']]], ['sync' => true] + self::BY_NOTE_ID);

		$this->assertSame(['outcome' => 'updated', 'noteId' => 5], $out[0]['_note']);
		$this->assertSame([5 => 'First, edited'], $this->synced);
		$this->assertSame([], $this->posted);
	}

	public function testANamedNoteIsRetiredWhenItsCommentWasDeleted(): void {
		$this->stored['case-1'] = [['id' => 5, 'message' => 'First', 'externalId' => 'note:5']];
		$gone = [['case' => 'case-1', 'comment' => ['note' => '5', 'body' => '', 'deleted' => true]]];

		$withSync = $this->note($gone, ['sync' => true, 'deleted' => '{{comment.deleted}}'] + self::BY_NOTE_ID);
		$without  = $this->note($gone, ['deleted' => '{{comment.deleted}}'] + self::BY_NOTE_ID);

		$this->assertSame(['outcome' => 'deleted', 'noteId' => 5], $withSync[0]['_note']);
		$this->assertSame(['outcome' => 'present', 'noteId' => 5], $without[0]['_note']);
		$this->assertSame([], $this->posted, 'a deleted comment never writes a note');
	}

	public function testAnEmptyOrUnknownNoteIdCreatesTheNote(): void {
		$this->stored['case-1'] = [['id' => 5, 'message' => 'Other']];
		$items = [
			['case' => 'case-1', 'comment' => ['note' => '', 'body' => 'New']],
			['case' => 'case-1', 'comment' => ['note' => '99', 'body' => 'Also new']],
		];

		$out = $this->note($items, self::BY_NOTE_ID);

		$this->assertSame([['outcome' => 'created', 'noteId' => 1], ['outcome' => 'created', 'noteId' => 2]], array_column($out, '_note'));
		$this->assertSame(['New', 'Also new'], array_map(static fn (array $p): string => $p['draft']->message, $this->posted));
		$this->assertNull($this->posted[0]['draft']->externalId(), 'the note carries no outside id');
		$this->assertSame([1 => ['externalId' => 'note:1'], 2 => ['externalId' => 'note:2']], $this->linked, 'each new note is marked with its own id');
	}

	public function testANoteCreatedByIdIsSyncedOnTheNextRun(): void {
		$out = $this->note([['case' => 'case-1', 'comment' => ['note' => '', 'body' => 'First']]], self::BY_NOTE_ID);
		$noteId = $out[0]['_note']['noteId'];

		$next = $this->note([['case' => 'case-1', 'comment' => ['note' => (string)$noteId, 'body' => 'First, edited']]], ['sync' => true] + self::BY_NOTE_ID);

		$this->assertSame(['outcome' => 'updated', 'noteId' => $noteId], $next[0]['_note']);
		$this->assertSame([$noteId => 'First, edited'], $this->synced);
	}

	public function testANamedNoteWrittenByHandIsNotRewritten(): void {
		$this->stored['case-1'] = [['id' => 5, 'message' => 'Typed by a person']];

		$out = $this->note([['case' => 'case-1', 'comment' => ['note' => '5', 'body' => 'Overwritten']]], ['sync' => true] + self::BY_NOTE_ID);

		$this->assertSame('failed', $out[0]['_note']['outcome']);
		$this->assertSame([], $this->synced, 'the sync guard keeps a note the flow did not write');
	}

	public function testAdoptionWithoutAnOutsideIdStampsNothing(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Two words']];

		$out = $this->note([['case' => 'case-1', 'comment' => ['note' => '', 'body' => 'Two words']]], ['adopt' => true] + self::BY_NOTE_ID);

		$this->assertSame(['outcome' => 'adopted', 'noteId' => 40], $out[0]['_note']);
		$this->assertSame([40 => ['externalId' => 'note:40']], $this->linked, 'the note is marked with its own id, never an outside id');
		$this->assertSame([], $this->posted);
	}

	public function testNoteIdDedupeAcceptsSyncAndAdopt(): void {
		$this->expectNotToPerformAssertions();

		$this->node()->validateConfig(['sync' => true, 'adopt' => 'only'] + self::BY_NOTE_ID);
	}

	public function testWithoutSyncADeletedCommentChangesNothing(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);

		$out = $this->note([['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => '', 'deleted' => true]]], ['deleted' => '{{comment.deleted}}'] + self::BY_SOURCE_ID);

		$this->assertSame('present', $out[0]['_note']['outcome']);
		$this->assertSame([], $this->linked);
	}

	public function testADryRunReportsADeleteWithoutMarkingTheNote(): void {
		$this->stored['case-1'] = [['id' => 1, 'message' => 'First', 'externalId' => 'c-1']];

		$out = $this->simulated([['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => '', 'deleted' => true]]], self::SYNC_DELETES);

		$this->assertSame('deleted', $out[0]['_note']['outcome']);
		$this->assertSame('deleted', $out[0]['_write']['outcome']);
		$this->assertSame([], $this->linked);
	}

	public function testWithoutSyncAChangedSourceTextStaysPresent(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);

		$out = $this->note([['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => 'First, edited']]], self::BY_SOURCE_ID);

		$this->assertSame('present', $out[0]['_note']['outcome']);
		$this->assertSame([], $this->synced);
	}

	public function testDedupeByMessageCountsRepeatedText(): void {
		$this->stored['case-1'] = [['id' => 90, 'message' => 'Same']];
		$records = [['case' => 'case-1', 'text' => 'Same'], ['case' => 'case-1', 'text' => 'Same'], ['case' => 'case-1', 'text' => 'New']];

		$out = $this->note($records, ['uuid' => '{{case}}', 'message' => '{{text}}', 'dedupe' => 'message']);

		$this->assertSame(['present', 'created', 'created'], array_column(array_column($out, '_note'), 'outcome'));
	}

	public function testWithoutDedupeEveryNoteIsWritten(): void {
		$this->stored['case-1'] = [['id' => 90, 'message' => 'Same']];

		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Same']);

		$this->assertCount(1, $this->posted);
	}

	public function testTheObjectDefaultsToTheItemsOwnObject(): void {
		$this->note([['@self' => ['id' => 'case-9'], 'title' => 'x']], ['message' => 'Hello {{title}}', 'visibility' => 'public']);

		$this->assertSame('case-9', $this->posted[0]['draft']->objectUuid);
		$this->assertSame('Hello x', $this->posted[0]['draft']->message);
		$this->assertSame('public', $this->posted[0]['draft']->visibility);
	}

	public function testAnAdministratorRunFilesTheNoteUnderTheAuthor(): void {
		$this->isAdmin = true;

		$this->note([['case' => 'case-1', 'by' => 'anna']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => '{{by}}']);

		$this->assertSame('anna', $this->posted[0]['author']->id);
		$this->assertSame('users', $this->posted[0]['author']->type);
	}

	public function testAnEmptyAuthorFallsBackToTheRunIdentity(): void {
		$this->note([['case' => 'case-1', 'by' => '']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => '{{by}}']);

		$this->assertSame('sync-bot', $this->posted[0]['author']->id);
	}

	public function testAnOrdinaryRunMayNotFileUnderAnotherAccount(): void {
		$out = $this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'anna']);

		$this->assertSame('failed', $out[0]['_note']['outcome']);
		$this->assertStringContainsString('administrator', $out[0]['_note']['reason']);
		$this->assertSame([], $this->posted);
	}

	public function testAHolderOfNoteAsFilesTheNoteUnderTheAuthor(): void {
		$this->block   = ['update' => ['integriq-sync'], 'noteAs' => ['integriq-sync']];
		$this->granted = true;

		$out = $this->note([['case' => 'case-1', 'by' => 'anna']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => '{{by}}']);

		$this->assertSame('created', $out[0]['_note']['outcome']);
		$this->assertSame('anna', $this->posted[0]['author']->id);
		$this->assertSame([['noteAs', 'sync-bot']], $this->asked);
	}

	public function testARunWithoutNoteAsOnADeclaringSchemaIsRefused(): void {
		$this->block   = ['update' => ['integriq-sync'], 'noteAs' => ['integriq-sync']];
		$this->granted = false;

		$out = $this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'anna']);

		$this->assertSame('failed', $out[0]['_note']['outcome']);
		$this->assertStringContainsString('noteAs', $out[0]['_note']['reason']);
		$this->assertSame([], $this->posted);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function blocksWithoutNoteAs(): array {
		return [
			'no block'         => [null],
			'no noteAs key'    => [['update' => ['integriq-sync']]],
			'an empty noteAs'  => [['update' => ['integriq-sync'], 'noteAs' => []]],
		];
	}

	#[DataProvider('blocksWithoutNoteAs')]
	public function testAnUndeclaredNoteAsStaysWithAdministrators(?array $block): void {
		$this->block   = $block;
		$this->granted = true;

		$out = $this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'anna']);

		$this->assertSame('failed', $out[0]['_note']['outcome']);
		$this->assertSame([], $this->asked, 'an undeclared verb is never put to the rules, which treat an absent block as open');
		$this->assertSame([], $this->posted);
	}

	public function testAnAdministratorRunNeedsNoNoteAs(): void {
		$this->isAdmin = true;

		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'anna']);

		$this->assertSame('anna', $this->posted[0]['author']->id);
		$this->assertSame([], $this->asked);
	}

	public function testNoteAsDoesNotGrantTheWrite(): void {
		$this->block     = ['noteAs' => ['integriq-sync']];
		$this->granted   = true;
		$this->mayUpdate = false;

		$this->expectException(RuntimeException::class);
		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'anna']);
	}

	public function testARulesFailureIsARefusal(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(new ObjectEntity());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('resolveAuthorization')->willThrowException(new RuntimeException('down'));
		$rights = new ObjectStepRights(
			$objects,
			$this->createMock(ObjectUpdateRightsInterface::class),
			$this->createMock(ObjectReadRightsInterface::class),
			$schemas,
			new ObjectNoteAsRights($objects, $schemas, $permissions)
		);

		$this->assertFalse($rights->mayNoteAs(uuid: 'case-1', actor: $this->user('sync-bot')));
	}

	public function testWithoutTheNoteAsCheckNobodyHoldsIt(): void {
		$rights = new ObjectStepRights(
			$this->createMock(ObjectOperationsInterface::class),
			$this->createMock(ObjectUpdateRightsInterface::class),
			$this->createMock(ObjectReadRightsInterface::class),
			$this->createMock(SchemaMapperInterface::class)
		);

		$this->assertFalse($rights->mayNoteAs(uuid: 'case-1', actor: $this->user('sync-bot')));
	}

	public function testAnAuthorWhoIsNoAccountFailsOnlyItsItem(): void {
		$this->isAdmin = true;
		$records = [['case' => 'case-1', 'by' => 'anna'], ['case' => 'case-1', 'by' => 'ghost'], ['case' => 'case-1', 'by' => 'anna']];

		$out = $this->note($records, ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => '{{by}}']);

		$this->assertSame(['created', 'failed', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertStringContainsString('ghost', $out[1]['_note']['reason']);
	}

	public function testFailFastFailsTheRunOnAFailingNote(): void {
		$this->isAdmin = true;
		$this->expectException(RuntimeException::class);
		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'ghost', 'failFast' => true]);
	}

	public function testAnItemWithoutObjectFailsOnlyItsItem(): void {
		$out = $this->note([['title' => 'x'], ['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi']);

		$this->assertSame(['failed', 'created'], array_column(array_column($out, '_note'), 'outcome'));
	}

	public function testAnUnknownAuthorBecomesAnExternalActorWhenAllowed(): void {
		$this->isAdmin = true;
		$config = [
			'uuid' => '{{case}}', 'message' => '{{c.body}}', 'author' => '{{c.author.id}}',
			'authorName' => '{{c.author.name}} (tracker)', 'unknownAuthor' => 'external',
		];

		$this->note([['case' => 'case-1', 'c' => ['body' => 'Hi', 'author' => ['id' => 'acc-77', 'name' => 'Jane Doe']]]], $config);

		$this->assertSame(NoteAuthor::EXTERNAL, $this->posted[0]['author']->type);
		$this->assertSame('acc-77', $this->posted[0]['author']->id);
		$this->assertSame('Jane Doe (tracker)', $this->posted[0]['draft']->authorName());
		$this->assertSame('Hi', $this->posted[0]['draft']->message);
	}

	public function testAnAuthorWithAnAccountStaysAUserNoteWhenExternalIsAllowed(): void {
		$this->isAdmin = true;

		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'anna', 'unknownAuthor' => 'external']);

		$this->assertSame('users', $this->posted[0]['author']->type);
		$this->assertNull($this->posted[0]['draft']->authorName());
	}

	public function testDedupeRunsBeforeTheAuthorIsResolved(): void {
		$this->isAdmin = true;
		$this->stored['case-1'] = [['id' => 90, 'message' => 'Hi', 'externalId' => 'c-1']];
		$config = ['uuid' => '{{case}}', 'message' => 'Hi', 'externalId' => 'c-1', 'dedupe' => 'externalId', 'author' => 'ghost'];

		$out = $this->note([['case' => 'case-1']], $config);

		$this->assertSame('present', $out[0]['_note']['outcome']);
	}

	public function testTheSourceLinkAndTimeAreKept(): void {
		$config = [
			'uuid' => '{{case}}', 'message' => '{{c.body}}', 'externalId' => '{{c.id}}', 'sourceSystem' => 'tracker',
			'sourceUrl' => '{{c.url}}', 'sourceVersion' => '{{c.updated}}', 'createdAt' => '{{c.created}}',
			'metadata' => ['originalAuthor' => '{{c.who}}', 'empty' => '{{c.none}}'],
		];
		$comment = ['id' => 'c-1', 'body' => 'Hi', 'url' => 'https://tracker.example/c-1', 'updated' => 'v3', 'created' => '2024-03-01T09:30:00+00:00', 'who' => 'Jane'];

		$this->note([['case' => 'case-1', 'c' => $comment]], $config);

		$draft = $this->posted[0]['draft'];
		$this->assertSame('c-1', $draft->externalId());
		$this->assertSame(
			['system' => 'tracker', 'externalId' => 'c-1', 'url' => 'https://tracker.example/c-1', 'version' => 'v3', 'metadata' => ['originalAuthor' => 'Jane']],
			$draft->source()?->toArray()
		);
		$this->assertSame('2024-03-01T09:30:00+00:00', $draft->createdAt()?->format('c'));
	}

	public function testTheSourceVisibilityIsMappedToAVisibilityAndAudience(): void {
		$config = [
			'uuid' => '{{case}}', 'message' => 'Hi', 'visibility' => 'public', 'sourceVisibility' => '{{c.restriction}}',
			'visibilityMap' => ['staff' => 'internal', 'developers' => ['visibility' => 'internal', 'audienceGroups' => ['dev', 7]]],
		];
		$records = [['case' => 'case-1', 'c' => ['restriction' => 'staff']], ['case' => 'case-1', 'c' => ['restriction' => 'developers']], ['case' => 'case-1', 'c' => []]];

		$this->note($records, $config);

		$this->assertSame(['internal', 'internal', 'public'], array_map(static fn (array $p): ?string => $p['draft']->visibility, $this->posted));
		$this->assertSame([[], ['dev'], []], array_map(static fn (array $p): array => $p['draft']->audienceGroups, $this->posted));
	}

	private const ADOPT = [
		'uuid' => '{{case}}', 'message' => '{{c.body}}', 'externalId' => '{{c.id}}', 'sourceSystem' => 'tracker',
		'dedupe' => 'externalId', 'adopt' => true,
	];

	public function testAdoptLinksTheOneNoteWithTheSameNormalisedText(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => "Two  words\n"], ['id' => 41, 'message' => 'Other']];

		$out = $this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Two words']]], self::ADOPT);

		$this->assertSame(['outcome' => 'adopted', 'noteId' => 40], $out[0]['_note']);
		$this->assertSame(['system' => 'tracker', 'externalId' => 'c-1'], $this->linked[40]);
		$this->assertSame([], $this->posted);
	}

	public function testAdoptMatchesATruncatedNoteByItsStart(): void {
		$long = str_repeat('word ', 300);
		$this->stored['case-1'] = [['id' => 40, 'message' => mb_substr($long, 0, 1000)]];

		$out = $this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => $long]]], self::ADOPT);

		$this->assertSame('adopted', $out[0]['_note']['outcome']);
	}

	private const ADOPT_PARTS = ['adoptText' => '{{c.whole}}'] + self::ADOPT;

	/**
	 * A long comment of distinct words and its three parts, as a package splits it.
	 *
	 * @return array{0: string, 1: list<array<string, mixed>>} The comment and one record per part.
	 */
	private static function longComment(): array {
		$whole = implode(' ', array_map(static fn (int $i): string => sprintf('word%04d', $i), range(1, 300)));
		$parts = [mb_substr($whole, 0, 990), mb_substr($whole, 990, 990), mb_substr($whole, 1980)];
		$records = [];
		foreach ($parts as $index => $part) {
			$c = ['id' => 'c-1#' . ($index + 1), 'body' => '(' . ($index + 1) . '/3) ' . $part];
			if ($index === 0) {
				$c['whole'] = $whole;
			}

			$records[] = ['case' => 'case-1', 'c' => $c];
		}

		return [$whole, $records];
	}

	public function testACutOffNoteIsAdoptedAsPartOneAndOnlyTheOtherPartsAreWritten(): void {
		[$whole, $records] = self::longComment();
		$this->stored['case-1'] = [['id' => 40, 'message' => mb_substr($whole, 0, 1000) . ' [...]'], ['id' => 41, 'message' => 'Other']];

		$out = $this->note($records, self::ADOPT_PARTS);

		$this->assertSame(['adopted', 'created', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertSame(40, $out[0]['_note']['noteId']);
		$this->assertSame('c-1#1', $this->linked[40]['externalId']);
		$this->assertSame([40 => trim($records[0]['c']['body'])], $this->synced);
		$this->assertSame(['c-1#2', 'c-1#3'], array_map(static fn (array $p): ?string => $p['draft']->externalId(), $this->posted));
	}

	public function testACutOffNoteWithAnEllipsisAShortCutIsStillAdopted(): void {
		[$whole, $records] = self::longComment();
		$this->stored['case-1'] = [['id' => 40, 'message' => rtrim(mb_substr($whole, 0, 994)) . '…']];

		$out = $this->note([$records[0]], self::ADOPT_PARTS);

		$this->assertSame(['outcome' => 'adopted', 'noteId' => 40], $out[0]['_note']);
	}

	public function testAWholeCopyIsAdoptedAsPartOneAndRewritten(): void {
		[$whole, $records] = self::longComment();
		$this->stored['case-1'] = [['id' => 40, 'message' => $whole]];

		$out = $this->note($records, self::ADOPT_PARTS);

		$this->assertSame(['adopted', 'created', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertSame([40 => trim($records[0]['c']['body'])], $this->synced);
	}

	public function testAnExactMatchIsAdoptedWithoutRewritingItsText(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => "Two  words\n"]];

		$out = $this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Two words']]], self::ADOPT_PARTS);

		$this->assertSame(['outcome' => 'adopted', 'noteId' => 40], $out[0]['_note']);
		$this->assertSame([], $this->synced);
	}

	public function testTwoCutOffCandidatesAreAmbiguous(): void {
		[$whole, $records] = self::longComment();
		$cut = mb_substr($whole, 0, 1000);
		$this->stored['case-1'] = [['id' => 40, 'message' => $cut], ['id' => 41, 'message' => $cut . '...']];

		$out = $this->note([$records[0]], self::ADOPT_PARTS);

		$this->assertSame(['outcome' => 'ambiguous', 'noteId' => null], $out[0]['_note']);
		$this->assertSame([], $this->linked);
		$this->assertSame([], $this->synced);
	}

	public function testADryRunCountsACutOffNoteAsAdoptedAndRewritesNothing(): void {
		[$whole, $records] = self::longComment();
		$this->stored['case-1'] = [['id' => 40, 'message' => mb_substr($whole, 0, 1000)]];

		$out = $this->simulated($records, self::ADOPT_PARTS);

		$this->assertSame(['adopted', 'created', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertSame([], $this->linked);
		$this->assertSame([], $this->synced);
		$this->assertSame([], $this->posted);
	}

	public function testAShortNoteIsNoTruncatedStart(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Two']];

		$out = $this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Two words']]], ['adopt' => 'only'] + self::ADOPT);

		$this->assertSame(['outcome' => 'unmatched', 'noteId' => null], $out[0]['_note']);
		$this->assertSame([], $this->posted);
	}

	public function testAdoptLeavesTwoEqualNotesAloneAsAmbiguous(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Same'], ['id' => 41, 'message' => 'Same']];

		$out = $this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Same']]], self::ADOPT);

		$this->assertSame(['outcome' => 'ambiguous', 'noteId' => null], $out[0]['_note']);
		$this->assertSame([], $this->linked);
		$this->assertSame([], $this->posted);
	}

	public function testAdoptReportsAnAlreadyLinkedNoteAsPresentAndWritesAnUnmatchedOne(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Old', 'externalId' => 'c-1']];
		$records = [['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Old']], ['case' => 'case-1', 'c' => ['id' => 'c-2', 'body' => 'New']]];

		$out = $this->note($records, self::ADOPT);

		$this->assertSame(['present', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertSame([], $this->linked);
	}

	public function testANoteIsAdoptedOnlyOnce(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Same']];
		$records = [['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Same']], ['case' => 'case-1', 'c' => ['id' => 'c-2', 'body' => 'Same']]];

		$out = $this->note($records, ['adopt' => 'only'] + self::ADOPT);

		$this->assertSame(['adopted', 'unmatched'], array_column(array_column($out, '_note'), 'outcome'));
	}

	public function testAdoptKeepsTheNotesAuthorUnlessAskedToSetIt(): void {
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Same']];

		$this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Same']]], ['author' => 'anna'] + self::ADOPT);

		$this->assertSame([], $this->attributed);
	}

	public function testAdoptAuthorFilesTheAdoptedNoteUnderAnExternalAuthorWithItsName(): void {
		$this->isAdmin = true;
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Same']];
		$config = ['adoptAuthor' => true, 'author' => '{{c.who}}', 'unknownAuthor' => 'external', 'authorName' => '{{c.name}} (tracker)'] + self::ADOPT;

		$out = $this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Same', 'who' => 'u-7', 'name' => 'Remco']]], $config);

		$this->assertSame('adopted', $out[0]['_note']['outcome']);
		$this->assertSame(['external', 'u-7', 'Remco (tracker)'], [$this->attributed[40]->author->type, $this->attributed[40]->author->id, $this->attributed[40]->name]);
		$this->assertSame('c-1', $this->linked[40]['externalId']);
	}

	public function testAdoptAuthorFilesTheAdoptedNoteUnderAnAccountWithoutAName(): void {
		$this->isAdmin = true;
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Same']];

		$this->note([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Same']]], ['adoptAuthor' => true, 'author' => 'anna'] + self::ADOPT);

		$this->assertSame(['users', 'anna', null], [$this->attributed[40]->author->type, $this->attributed[40]->author->id, $this->attributed[40]->name]);
	}

	public function testADryRunNeverAttributesAnAdoptedNote(): void {
		$this->isAdmin = true;
		$this->stored['case-1'] = [['id' => 40, 'message' => 'Same']];

		$out = $this->simulated([['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Same']]], ['adoptAuthor' => true, 'author' => 'anna'] + self::ADOPT);

		$this->assertSame('adopted', $out[0]['_note']['outcome']);
		$this->assertSame([], $this->attributed);
	}

	/**
	 * The step's simulated output JSON, as a dry run sees it.
	 *
	 * @param list<array<string, mixed>> $records
	 *
	 * @return list<array<string, mixed>>
	 */
	private function simulated(array $records, array $config): array {
		$items = array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
		$out   = $this->node()->simulate(new FlowNodeCall(items: $items, config: $config, context: ['runAs' => 'sync-bot']));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	public function testADryRunReportsEveryAdoptOutcomeWithoutWriting(): void {
		$this->stored['case-1'] = [
			['id' => 40, 'message' => 'Two words'],
			['id' => 41, 'message' => 'Same'],
			['id' => 42, 'message' => 'Same'],
			['id' => 43, 'message' => 'Old', 'externalId' => 'c-3'],
		];
		$records = [
			['case' => 'case-1', 'c' => ['id' => 'c-1', 'body' => 'Two words']],
			['case' => 'case-1', 'c' => ['id' => 'c-2', 'body' => 'Same']],
			['case' => 'case-1', 'c' => ['id' => 'c-3', 'body' => 'Old']],
			['case' => 'case-1', 'c' => ['id' => 'c-4', 'body' => 'New']],
		];

		$out = $this->simulated($records, self::ADOPT);

		$this->assertSame(['adopted', 'ambiguous', 'present', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertSame(['updated', 'skipped', 'unchanged', 'created'], array_column(array_column($out, '_write'), 'outcome'));
		$this->assertSame([], $this->posted);
		$this->assertSame([], $this->linked);
	}

	public function testADryRunSyncReportsAChangedTextWithoutRewritingIt(): void {
		$this->stored['case-1'] = [['id' => 1, 'message' => 'First', 'externalId' => 'c-1'], ['id' => 2, 'message' => 'Second', 'externalId' => 'c-2']];
		$edited = [['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => 'First, edited']], self::comments()[1]];

		$out = $this->simulated($edited, ['sync' => true] + self::BY_SOURCE_ID);

		$this->assertSame(['updated', 'present'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertSame([], $this->synced);
	}

	public function testADryRunReportsAFailedItemWithItsReason(): void {
		$out = $this->simulated([['comment' => ['id' => 'c-1', 'body' => 'No object']]], ['uuid' => '{{case}}'] + self::BY_SOURCE_ID);

		$this->assertSame('failed', $out[0]['_write']['outcome']);
		$this->assertSame($out[0]['_note']['reason'], $out[0]['_write']['error']);
	}

	/**
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-real-run-reports-its-note-outcome-counts-req-syn-016
	 */
	public function testARealRunReportsItsOutcomeCountsWithoutMarkingItsItems(): void {
		$this->stored['case-1'] = [['id' => 9, 'message' => 'Second', 'externalId' => 'c-2']];
		$report  = new FlowStepReport();
		$records = [
			['case' => 'case-1', 'comment' => ['id' => 'c-1', 'body' => 'First']],
			['case' => 'case-1', 'comment' => ['id' => 'c-2', 'body' => 'Second']],
			['comment' => ['id' => 'c-3', 'body' => 'No object'], '_write' => ['outcome' => 'updated']],
		];

		$out = $this->note($records, self::BY_SOURCE_ID, ['runAs' => 'sync-bot', FlowStepReport::CONTEXT_KEY => $report]);

		$this->assertSame(['created', 'present', 'failed'], array_column(array_column($out, '_note'), 'outcome'));
		$counts = $report->take()['outcomes'];
		$this->assertSame([1, 1, 1, 0], [$counts['created'], $counts['unchanged'], $counts['failed'], $counts['updated']]);
		$this->assertArrayNotHasKey('_write', $out[0], 'a real run leaves its items unmarked');
		$this->assertSame(['outcome' => 'updated'], $out[2]['_write'], 'an inherited _write record is handed on as it came');
	}

	public function testAnUnparsableTimeFailsItsItem(): void {
		$out = $this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'createdAt' => 'not a date']);

		$this->assertSame('failed', $out[0]['_note']['outcome']);
	}

	public function testAnObjectTheRunMayNotChangeFailsTheStep(): void {
		$this->mayUpdate = false;
		$this->expectException(RuntimeException::class);
		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi']);
	}

	public function testARunWithoutIdentityFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi'], []);
	}

	public function testAnEmptyFiringWritesNothing(): void {
		$this->assertSame([], $this->node()->execute(new FlowNodeCall(items: [], config: [], context: [])));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedConfigs(): array {
		return [
			'no message' => [['uuid' => 'x']],
			'unknown dedupe' => [['message' => 'm', 'dedupe' => 'hash']],
			'source dedupe without source id' => [['message' => 'm', 'dedupe' => 'externalId']],
			'unknown visibility' => [['message' => 'm', 'visibility' => 'secret']],
			'unknown author handling' => [['message' => 'm', 'unknownAuthor' => 'guess']],
			'metadata that is no map' => [['message' => 'm', 'metadata' => 'x']],
			'visibility map entry that is no visibility' => [['message' => 'm', 'visibilityMap' => ['staff' => 'secret']]],
			'unknown adopt mode' => [['message' => 'm', 'externalId' => 'x', 'dedupe' => 'externalId', 'adopt' => 'maybe']],
			'adopt without dedupe by source id' => [['message' => 'm', 'externalId' => 'x', 'adopt' => true]],
			'sync that is no boolean' => [['message' => 'm', 'externalId' => 'x', 'dedupe' => 'externalId', 'sync' => 'yes']],
			'sync without dedupe by source id' => [['message' => 'm', 'externalId' => 'x', 'sync' => true]],
			'note id dedupe without a note id' => [['message' => 'm', 'dedupe' => 'noteId']],
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAConfigTheStepCannotRunIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node()->validateConfig($config);
	}

	public function testEveryTextFieldOfTheFormCarriesItsLabelAndHelp(): void {
		$fields = array_column($this->node()->configForm(), null, 'key');

		$this->assertSame(
			[
				'key'      => 'message',
				'label'    => 'Note',
				'type'     => 'text',
				'help'     => 'The text of the note. It can use fields of the item, such as {{body}}.',
				'required' => true,
			],
			$fields['message']
		);
		$this->assertSame(
			['key' => 'sourceSystem', 'label' => 'Source system', 'type' => 'text', 'help' => 'Optional. The name of the system the note is copied from.'],
			$fields['sourceSystem']
		);
		foreach (['uuid', 'externalId', 'author', 'sourceUrl', 'sourceVersion'] as $key) {
			$this->assertSame('text', $fields[$key]['type'], $key);
			$this->assertNotSame('', $fields[$key]['help'], $key);
			$this->assertArrayNotHasKey('required', $fields[$key], $key);
		}
	}
}
