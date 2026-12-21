<?php

/**
 * The object-note node: notes as the run identity, dedupe by source id or text, authors.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteAuthor;
use OCA\OpenRegister\Kernel\Contracts\Value\NoteDraft;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\FlowRunActor;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectStepRights;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNoteNode;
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

	private bool $mayUpdate = true;

	private bool $isAdmin = false;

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

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => $this->user($uid));

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(fn (): bool => $this->isAdmin);

		return new ObjectNoteNode(
			new ObjectStepRights($objects, $rights, $this->createMock(ObjectReadRightsInterface::class), $this->createMock(SchemaMapperInterface::class)),
			new FlowRunActor($users, $groups),
			$notes,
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

	public function testNotesAreWrittenAsTheRunIdentityWithTheirSourceId(): void {
		$out = $this->note(self::comments(), self::BY_SOURCE_ID);

		$this->assertSame('sync-bot', $this->ranAs);
		$this->assertSame(['First', 'Second'], array_map(static fn (array $p): string => $p['draft']->message, $this->posted));
		$this->assertSame('c-1', $this->posted[0]['draft']->externalId());
		$this->assertSame('sync-bot', $this->posted[0]['author']->id);
		$this->assertSame([['outcome' => 'created', 'noteId' => 1], ['outcome' => 'created', 'noteId' => 2]], array_column($out, '_note'));
	}

	public function testASecondRunSkipsNotesWhoseSourceIdIsThere(): void {
		$this->note(self::comments(), self::BY_SOURCE_ID);
		$out = $this->note([...self::comments(), ['case' => 'case-1', 'comment' => ['id' => 'c-3', 'body' => 'Third']]], self::BY_SOURCE_ID);

		$this->assertSame(['present', 'present', 'created'], array_column(array_column($out, '_note'), 'outcome'));
		$this->assertCount(3, $this->posted);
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
		$this->expectException(RuntimeException::class);
		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'anna']);
	}

	public function testAnAuthorWhoIsNoAccountIsRefused(): void {
		$this->isAdmin = true;
		$this->expectException(RuntimeException::class);
		$this->note([['case' => 'case-1']], ['uuid' => '{{case}}', 'message' => 'Hi', 'author' => 'ghost']);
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
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAConfigTheStepCannotRunIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node()->validateConfig($config);
	}
}
