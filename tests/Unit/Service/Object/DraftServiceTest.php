<?php

/**
 * DraftServiceTest — named draft versions short of promotion: the delta-only
 * store, the key rules, and who may see, change and discard a draft.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use InvalidArgumentException;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\DraftLinkPreview;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\DraftService::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DraftAccess::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Value\NewDraft::class)]
final class DraftServiceTest extends TestCase {

	private MockObject&DraftVersionMapper $drafts;

	private MockObject&PermissionCheckInterface $permissions;

	private DraftService $service;

	private ObjectEntity $object;

	private Schema $schema;

	protected function setUp(): void {
		$this->drafts = $this->createMock(DraftVersionMapper::class);
		$this->drafts->method('insert')->willReturnArgument(0);
		$this->drafts->method('update')->willReturnArgument(0);
		$this->permissions = $this->createMock(PermissionCheckInterface::class);
		$this->service = new DraftService($this->drafts, $this->permissions);

		$this->object = new ObjectEntity();
		$this->object->setUuid('9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f');
		$this->object->setRegister('3');
		$this->object->setSchema('12');
		$this->object->setVersion('1.0.3');
		$this->object->setOwner('olga');
		$this->object->setObject(['title' => 'Geluidsoverlast', 'status' => 'nieuw', 'contact' => 'contact-1']);
		$this->schema = new Schema();
	}

	/**
	 * A stored draft of the object.
	 *
	 * @param string               $key     The key.
	 * @param string               $creator The creator.
	 * @param array<string, mixed> $delta   The delta.
	 */
	private function draft(string $key, string $creator, array $delta = ['status' => 'in_behandeling']): DraftVersion {
		$draft = new DraftVersion();
		$draft->setObjectUuid((string)$this->object->getUuid());
		$draft->setDraftKey($key);
		$draft->setCreatedBy($creator);
		$draft->setDelta($delta);
		return $draft;
	}

	/**
	 * The test object and schema, asked about by one caller.
	 *
	 * @param string|null $caller The calling user.
	 */
	private function access(?string $caller): DraftAccess {
		return new DraftAccess(object: $this->object, schema: $this->schema, caller: $caller);
	}

	private function writers(string ...$uids): void {
		$this->permissions->method('hasPermission')->willReturnCallback(
			fn (PermissionAsk $ask, bool $_rbac = true): bool => $ask->action === 'update'
				&& $ask->objectOwner === 'olga'
				&& $ask->object === $this->object
				&& in_array($ask->userId, $uids, true)
		);
	}

	public function testADraftStoresOnlyTheChangedFieldsAndLeavesTheObjectAlone(): void {
		$this->drafts->expects($this->once())->method('findByKey')->with('9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f', 'status-update')->willReturn(null);

		$draft = $this->service->create(
			object: $this->object,
			new: new NewDraft(
				key: 'status-update',
				name: ' Status update ',
				changes: ['title' => 'Geluidsoverlast', 'status' => 'in_behandeling', 'note' => 'Gebeld', 'id' => 5, '@self' => ['x' => 1]],
				actor: 'kees'
			)
		);

		$this->assertSame(['status' => 'in_behandeling', 'note' => 'Gebeld'], $draft->getDelta());
		$this->assertSame('status-update', $draft->getDraftKey());
		$this->assertSame('Status update', $draft->getName());
		$this->assertSame('kees', $draft->getCreatedBy());
		$this->assertSame('1.0.3', $draft->getBaseVersion());
		$this->assertSame('3', $draft->getObjectRegister());
		$this->assertSame('12', $draft->getObjectSchema());
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string)$draft->getUuid());
		$this->assertNotNull($draft->getCreated());
		$this->assertSame(
			['id' => '9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f', 'title' => 'Geluidsoverlast', 'status' => 'nieuw', 'contact' => 'contact-1'],
			$this->object->getObject()
		);
	}

	public function testADraftWithoutANameIsNamedByItsKey(): void {
		$this->drafts->method('findByKey')->willReturn(null);

		$this->assertSame('locatie-correctie', $this->service->create($this->object, new NewDraft('locatie-correctie', '  ', [], 'kees'))->getName());
	}

	public function testAChangedRelationIsStoredAsTheReferenceOnly(): void {
		$this->drafts->method('findByKey')->willReturn(null);

		$draft = $this->service->create($this->object, new NewDraft('nieuw-contact', '', ['contact' => 'contact-2'], 'kees'));

		$this->assertSame(['contact' => 'contact-2'], $draft->getDelta());
		$this->assertSame(
			['id' => '9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f', 'title' => 'Geluidsoverlast', 'status' => 'nieuw', 'contact' => 'contact-2'],
			$this->service->merged(object: $this->object, draft: $draft)
		);
	}

	#[DataProvider('refusedKeys')]
	public function testAMalformedOrReservedKeyIsRefusedBeforeAnythingIsStored(string $key, string $message): void {
		$this->drafts->expects($this->never())->method('insert');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		$this->service->create($this->object, new NewDraft($key, '', ['status' => 'x'], 'kees'));
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedKeys(): array {
		$shape = 'A draft key is lower-case letters and digits joined by single hyphens, at most 64 characters.';
		return [
			'main' => ['main', 'The key "main" is reserved for the published version.'],
			'upper case' => ['Update-1', $shape],
			'underscore' => ['update_1', $shape],
			'double hyphen' => ['update--1', $shape],
			'leading hyphen' => ['-update', $shape],
			'empty' => ['', $shape],
			'too long' => [str_repeat('a', 65), $shape],
			'trailing newline' => ["update-1\n", $shape],
		];
	}

	public function testAKeyAlreadyUsedOnTheObjectIsRefused(): void {
		$this->drafts->method('findByKey')->willReturn($this->draft('update-1', 'anna'));
		$this->drafts->expects($this->never())->method('insert');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('This object already has a draft with the key "update-1".');
		$this->service->create($this->object, new NewDraft('update-1', '', ['status' => 'x'], 'kees'));
	}

	public function testUpdatingKeepsOnlyFieldsThatStillDiffer(): void {
		$this->writers();
		$draft = $this->draft('status-update', 'kees', ['status' => 'in_behandeling', 'title' => 'Geluidsoverlast centrum']);

		$updated = $this->service->update($draft, $this->access('kees'), ['note' => 'Gebeld', 'title' => 'Geluidsoverlast']);

		$this->assertSame(['status' => 'in_behandeling', 'note' => 'Gebeld'], $updated->getDelta());
		$this->assertNotNull($updated->getUpdated());
	}

	public function testAReaderWhoDidNotMakeTheDraftCannotChangeOrDiscardIt(): void {
		$this->writers('editor');
		$draft = $this->draft('status-update', 'kees');
		$this->drafts->expects($this->never())->method('update');
		$this->drafts->expects($this->never())->method('delete');

		try {
			$this->service->update($draft, $this->access('reader'), ['status' => 'x']);
			$this->fail('A reader must not change another user\'s draft.');
		} catch (NotAuthorizedException $e) {
			$this->assertSame('Only the draft\'s creator or a user who may change the object may do this.', $e->getMessage());
		}

		$this->expectException(NotAuthorizedException::class);
		$this->service->discard($draft, $this->access('reader'));
	}

	public function testTheCreatorAndAWriterMayDiscard(): void {
		$this->writers('editor');
		$this->drafts->expects($this->exactly(2))->method('delete');

		$this->service->discard($this->draft('a', 'kees'), $this->access('kees'));
		$this->service->discard($this->draft('b', 'kees'), $this->access('editor'));
	}

	public function testAReaderSeesOnlyTheirOwnDraftsAndAWriterSeesAll(): void {
		$this->writers('editor');
		$mine = $this->draft('mijn-wijziging', 'reader');
		$theirs = $this->draft('status-update', 'kees');
		$this->drafts->method('findForObject')->with('9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f')->willReturn([$theirs, $mine]);

		$this->assertSame([$mine], $this->service->visibleDrafts($this->access('reader')));
		$this->assertSame([$theirs, $mine], $this->service->visibleDrafts($this->access('editor')));
		$this->assertSame([], $this->service->visibleDrafts($this->access(null)));
	}

	public function testAnAnonymousCallerMayNeverAccessADraft(): void {
		$this->permissions->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->service->mayAccess($this->draft('a', 'kees'), $this->access(null)));
	}

	public function testTheDraftListsItsChangedFields(): void {
		$draft = $this->draft('status-update', 'kees', ['status' => 'in_behandeling', 'note' => 'Gebeld']);
		$draft->setName('Status update');

		$json = $draft->jsonSerialize();

		$this->assertSame('status-update', $json['key']);
		$this->assertSame('Status update', $json['name']);
		$this->assertSame('kees', $json['createdBy']);
		$this->assertSame(['status', 'note'], $json['changedFields']);
	}

	/**
	 * A draft is found by key only for someone who may see it (records-draft-versions 2.2).
	 */
	public function testFindAnswersADraftOnlyToSomeoneWhoMaySeeIt(): void {
		$this->writers('editor');
		$theirs = $this->draft('status-update', 'kees');
		$this->drafts->method('findByKey')->willReturnCallback(
			fn (string $objectUuid, string $key): ?DraftVersion => ($objectUuid === '9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f' && $key === 'status-update') ? $theirs : null
		);

		$this->assertSame($theirs, $this->service->find($this->access('kees'), 'status-update'));
		$this->assertSame($theirs, $this->service->find($this->access('editor'), 'status-update'));
		$this->assertNull($this->service->find($this->access('reader'), 'status-update'));
		$this->assertNull($this->service->find($this->access(null), 'status-update'));
		$this->assertNull($this->service->find($this->access('editor'), 'other'));
	}

	/**
	 * Creating a draft needs the right to change the object.
	 */
	public function testOnlyAWriterMayCreateADraft(): void {
		$this->writers('editor');

		$this->assertTrue($this->service->mayCreate($this->access('editor')));
		$this->assertFalse($this->service->mayCreate($this->access('reader')));
		$this->assertFalse($this->service->mayCreate($this->access(null)));
	}

	public function testDraftsOfGroupsTheDraftsOfManyObjectsInOneRead(): void {
		$other = $this->draft('b', 'kees');
		$other->setObjectUuid('other-uuid');
		$mine = $this->draft('a', 'kees');
		$this->drafts->expects($this->once())->method('findForObjects')->with(['9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f', 'other-uuid'])->willReturn([$mine, $other]);

		$grouped = $this->service->draftsOf(objectUuids: ['9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f', 'other-uuid']);

		$this->assertSame(['9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f' => [$mine], 'other-uuid' => [$other]], $grouped);
	}

	public function testDraftsOfNothingReadsNothing(): void {
		$this->drafts->expects($this->never())->method('findForObjects');

		$this->assertSame([], $this->service->draftsOf(objectUuids: []));
	}

	public function testVisibleAmongGivesAWriterEveryDraftAndOthersTheirOwn(): void {
		$this->writers('wendy');
		$kees = $this->draft('a', 'kees');
		$piet = $this->draft('b', 'piet');

		$this->assertSame([$kees, $piet], $this->service->visibleAmong(drafts: [$kees, $piet], object: $this->object, schema: $this->schema, caller: 'wendy'));
		$this->assertSame([$kees], $this->service->visibleAmong(drafts: [$kees, $piet], object: $this->object, schema: $this->schema, caller: 'kees'));
		$this->assertSame([], $this->service->visibleAmong(drafts: [$kees, $piet], object: $this->object, schema: $this->schema, caller: null));
	}

	public function testVisibleAmongWithoutTheObjectShowsOnlyOwnDraftsAndAsksNoPermission(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$kees = $this->draft('a', 'kees');
		$piet = $this->draft('b', 'piet');

		$this->assertSame([$piet], $this->service->visibleAmong(drafts: [$kees, $piet], object: null, schema: $this->schema, caller: 'piet'));
	}

	public function testThePreviewPortDescribesTheDraftALinkHolds(): void {
		$draft = $this->draft('review', 'kees');
		$draft->setName('Review copy');
		$this->drafts->method('findByUuid')->with('draft-uuid')->willReturn($draft);

		$this->assertSame(
			['objectUuid' => '9a1e0f3c-5d6b-4c7a-8e9f-0a1b2c3d4e5f', 'key' => 'review', 'name' => 'Review copy'],
			(new DraftLinkPreview($this->drafts))->previewedDraft(draftUuid: 'draft-uuid')
		);
	}

	public function testThePreviewPortAnswersNothingForAGoneOrBlankDraft(): void {
		$this->drafts->method('findByUuid')->willReturn(null);

		$this->assertNull((new DraftLinkPreview($this->drafts))->previewedDraft(draftUuid: 'gone'));
		$this->assertNull((new DraftLinkPreview($this->drafts))->previewedDraft(draftUuid: '  '));
		$this->assertNull((new DraftLinkPreview($this->drafts))->previewCopy(object: $this->object, draftUuid: 'gone'));
	}

	public function testThePreviewCopyCarriesTheDraftAndLeavesTheLiveObjectAlone(): void {
		$this->drafts->method('findByUuid')->with('draft-uuid')->willReturn($this->draft('review', 'kees'));

		$copy = (new DraftLinkPreview($this->drafts))->previewCopy(object: $this->object, draftUuid: 'draft-uuid');

		$this->assertInstanceOf(ObjectEntity::class, $copy);
		$this->assertNotSame($this->object, $copy);
		$this->assertSame('in_behandeling', $copy->getObject()['status']);
		$this->assertSame('nieuw', $this->object->getObject()['status']);
	}
}
