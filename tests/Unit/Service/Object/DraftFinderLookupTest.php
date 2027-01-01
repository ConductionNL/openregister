<?php

/**
 * DraftFinder's lookups: own() hands a draft only to its owner, newest() picks the latest qualifying draft.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Object\DraftAddress;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftListLens;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\Object\OwnDraftSearch;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Object\DraftOwner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftAddress::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\OwnDraftSearch::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DraftFinder::class)]
#[CoversTrait(\OCA\OpenRegister\Service\Object\DraftFinderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class DraftFinderLookupTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private DraftFinder $finder;

	private Register $register;

	private Schema $schema;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->finder = new DraftFinder(objects: $this->objects);
		$this->register = new Register();
		$this->register->setId(7);
		$this->schema = new Schema();
		$this->schema->setId(11);
	}//end setUp()

	private function draft(string $owner, string $status = ObjectEntity::STATUS_DRAFT, array $data = [], ?string $updated = null, ?string $created = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setOwner($owner);
		$object->setStatus($status);
		$object->setObject($data);
		if ($updated !== null) {
			$object->setUpdated(new DateTime($updated));
		}

		if ($created !== null) {
			$object->setCreated(new DateTime($created));
		}

		return $object;
	}//end draft()

	private function address(): DraftAddress {
		return new DraftAddress(register: $this->register, schema: $this->schema, draftId: 'draft-uuid');
	}//end address()

	public function testOwnWithoutAnOwnerReadsNothing(): void {
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->finder->own(address: $this->address(), owner: null));
	}//end testOwnWithoutAnOwnerReadsNothing()

	public function testOwnReturnsTheDraftToItsOwnerReadUnscopedAndUnaudited(): void {
		$draft = $this->draft(owner: 'portal:subject-1');
		$this->objects->expects($this->once())->method('find')->with(
			'draft-uuid',
			$this->callback(
				fn (ObjectFindOptions $options): bool => $options->register === $this->register
					&& $options->schema === $this->schema
					&& $options->audit === false
			),
			false,
			false
		)->willReturn($draft);

		$found = $this->finder->own(address: $this->address(), owner: DraftOwner::portalSubject(subjectRef: 'subject-1'));

		$this->assertSame($draft, $found);
	}//end testOwnReturnsTheDraftToItsOwnerReadUnscopedAndUnaudited()

	public function testOwnRefusesSomeoneElsesDraft(): void {
		$this->objects->method('find')->willReturn($this->draft(owner: 'portal:subject-2'));

		$this->assertNull($this->finder->own(address: $this->address(), owner: DraftOwner::portalSubject(subjectRef: 'subject-1')));
	}//end testOwnRefusesSomeoneElsesDraft()

	public function testOwnRefusesAnObjectThatIsNoLongerADraft(): void {
		$this->objects->method('find')->willReturn($this->draft(owner: 'portal:subject-1', status: 'published'));

		$this->assertNull($this->finder->own(address: $this->address(), owner: DraftOwner::portalSubject(subjectRef: 'subject-1')));
	}//end testOwnRefusesAnObjectThatIsNoLongerADraft()

	public function testOwnAnswersNothingWhenTheReadFails(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertNull($this->finder->own(address: $this->address(), owner: DraftOwner::portalSubject(subjectRef: 'subject-1')));
	}//end testOwnAnswersNothingWhenTheReadFails()

	public function testNewestSearchesTheOwnersDraftsInRegisterAndSchemaUnscoped(): void {
		$this->objects->expects($this->once())->method('searchObjects')->with(
			[
				'@self'                  => ['register' => '7', 'schema' => '11', 'owner' => 'portal:subject-1'],
				'_limit'                 => DraftFinder::SEARCH_LIMIT,
				DraftListLens::PARAMETER => 'true',
			],
			false,
			false
		)->willReturn([]);

		$search = new OwnDraftSearch(register: $this->register, schema: $this->schema, owner: DraftOwner::portalSubject(subjectRef: 'subject-1'));

		$this->assertNull($this->finder->newest(search: $search));
	}//end testNewestSearchesTheOwnersDraftsInRegisterAndSchemaUnscoped()

	public function testNewestPicksTheLatestChangedDraftThatCarriesTheMatch(): void {
		$older = $this->draft(owner: 'portal:subject-1', data: ['form' => 'intake'], updated: '2026-12-01 10:00:00');
		$newer = $this->draft(owner: 'portal:subject-1', data: ['form' => 'intake'], updated: '2026-12-03 10:00:00');
		$createdOnly = $this->draft(owner: 'portal:subject-1', data: ['form' => 'intake'], created: '2026-12-02 10:00:00');
		$otherForm = $this->draft(owner: 'portal:subject-1', data: ['form' => 'other'], updated: '2026-12-09 10:00:00');
		$looseType = $this->draft(owner: 'portal:subject-1', data: ['form' => 'intake', 'step' => '2'], updated: '2026-12-08 10:00:00');
		$notOwned = $this->draft(owner: 'portal:subject-2', data: ['form' => 'intake'], updated: '2026-12-10 10:00:00');
		$published = $this->draft(owner: 'portal:subject-1', status: 'published', data: ['form' => 'intake'], updated: '2026-12-11 10:00:00');
		$this->objects->method('searchObjects')->willReturn([$older, $createdOnly, $newer, $otherForm, $looseType, $notOwned, $published, 'not an object']);

		$search = new OwnDraftSearch(
			register: $this->register,
			schema: $this->schema,
			owner: DraftOwner::portalSubject(subjectRef: 'subject-1'),
			match: ['form' => 'intake', 'step' => 2]
		);
		$this->assertNull($this->finder->newest(search: $search), 'a match value must be equal and of the same type');

		$search = new OwnDraftSearch(
			register: $this->register,
			schema: $this->schema,
			owner: DraftOwner::portalSubject(subjectRef: 'subject-1'),
			match: ['form' => 'intake']
		);
		$this->assertSame($looseType, $this->finder->newest(search: $search));
	}//end testNewestPicksTheLatestChangedDraftThatCarriesTheMatch()

	public function testNewestFallsBackToTheCreationMomentAndKeepsTheFirstOnATie(): void {
		$first = $this->draft(owner: 'portal:subject-1', created: '2026-12-05 10:00:00');
		$tie = $this->draft(owner: 'portal:subject-1', updated: '2026-12-05 10:00:00');
		$undated = $this->draft(owner: 'portal:subject-1');
		$older = $this->draft(owner: 'portal:subject-1', created: '2026-12-04 10:00:00');
		$this->objects->method('searchObjects')->willReturn([$undated, $first, $tie, $older]);

		$search = new OwnDraftSearch(register: $this->register, schema: $this->schema, owner: DraftOwner::portalSubject(subjectRef: 'subject-1'));

		$this->assertSame($first, $this->finder->newest(search: $search));
	}//end testNewestFallsBackToTheCreationMomentAndKeepsTheFirstOnATie()

	public function testNewestAnswersNothingWhenTheSearchFailsOrIsNotAList(): void {
		$search = new OwnDraftSearch(register: $this->register, schema: $this->schema, owner: DraftOwner::portalSubject(subjectRef: 'subject-1'));

		$this->objects->method('searchObjects')->willReturnOnConsecutiveCalls(
			$this->throwException(new RuntimeException('search down')),
			3
		);

		$this->assertNull($this->finder->newest(search: $search));
		$this->assertNull($this->finder->newest(search: $search));
	}//end testNewestAnswersNothingWhenTheSearchFailsOrIsNotAList()
}//end class
