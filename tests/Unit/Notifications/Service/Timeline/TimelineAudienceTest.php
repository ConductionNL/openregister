<?php

/**
 * A timeline entry for named groups is read only by a member of one of them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Service\Timeline\LanguageDetector;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryRecords;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryActions;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryGuards;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Db\TimelineEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\LanguageDetector::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryRecords::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryGuards::class)]
class TimelineAudienceTest extends TestCase {

	/**
	 * The record store mock.
	 *
	 * @var TimelineEntryMapper&MockObject
	 */
	private TimelineEntryMapper&MockObject $mapper;

	/**
	 * The reader's groups, as the group manager answers them.
	 *
	 * @var array<int, string>
	 */
	private array $readerGroups = [];

	/**
	 * Whether a reader is signed in.
	 *
	 * @var boolean
	 */
	private bool $signedIn = true;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(TimelineEntryMapper::class);
	}

	private function audience(): TimelineAudience {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn () => ($this->signedIn === true ? $this->createMock(IUser::class) : null));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturnCallback(fn () => $this->readerGroups);

		return new TimelineAudience(userSession: $session, groups: $groups);
	}

	private function service(): TimelineEntryService {
		$kinds = $this->createMock(TimelineKindService::class);
		$kinds->method('validateFields')->willReturn([]);
		$kinds->method('carriesFollowUp')->willReturn(false);
		$visibility = $this->createMock(TimelineVisibilityService::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => ($value === 'public' ? 'public' : 'internal'));

		return new TimelineEntryService(
			new TimelineEntryRecords(entryMapper: $this->mapper, kinds: $kinds, languages: new LanguageDetector()),
			$visibility,
			new TimelineEntryGuards(audience: $this->audience()),
			$this->createMock(LoggerInterface::class)
		);
	}

	private function actions(): TimelineEntryActions {
		$kinds = $this->createMock(TimelineKindService::class);
		$kinds->method('validateFields')->willReturn([]);
		$kinds->method('carriesFollowUp')->willReturn(false);
		$visibility = $this->createMock(TimelineVisibilityService::class);
		$visibility->method('normalise')->willReturnCallback(static fn (?string $value): string => ($value === 'public' ? 'public' : 'internal'));

		return new TimelineEntryActions(
			new TimelineEntryRecords(entryMapper: $this->mapper, kinds: $kinds, languages: new LanguageDetector()),
			$visibility,
			new TimelineEntryGuards(audience: $this->audience()),
			$this->createMock(LoggerInterface::class)
		);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setSchema('3');

		return $object;
	}

	private function entryFor(array $groups): TimelineEntry {
		$entry = new TimelineEntry();
		$entry->setUuid('entry-1');
		$entry->setObjectUuid('case-1');
		$entry->setAudienceGroupList($groups);

		return $entry;
	}

	public function testAnEntryStoresItsGroupsSoAMemberMatchesInTheStatement(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$entry = $this->service()->record($this->object(), ['message' => 'Reveal granted', 'audienceGroups' => ['vertrouwenspersonen', 'vertrouwenspersonen', ' integriteit-custodians ']]);

		$this->assertSame(',vertrouwenspersonen,integriteit-custodians,', $entry->getAudienceGroups());
		$this->assertSame(['vertrouwenspersonen', 'integriteit-custodians'], $entry->jsonSerialize()['audienceGroups']);
		$this->assertSame('internal', $entry->getVisibility());
	}

	public function testAnEntryWithoutGroupsStoresNone(): void {
		$this->mapper->method('insert')->willReturnArgument(0);

		$entry = $this->service()->record($this->object(), ['message' => 'Called back']);

		$this->assertNull($entry->getAudienceGroups());
		$this->assertSame([], $entry->jsonSerialize()['audienceGroups']);
	}

	public function testGroupsOnAPublicEntryAreRefused(): void {
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(TimelineValidationException::class);

		$this->service()->record($this->object(), ['message' => 'x', 'visibility' => 'public', 'audienceGroups' => ['vertrouwenspersonen']]);
	}

	public function testMalformedGroupsAreRefused(): void {
		$this->mapper->expects($this->never())->method('insert');
		foreach ([['a' => 'b'], [''], [12], ['a,b'], 'vertrouwenspersonen'] as $bad) {
			try {
				$this->service()->record($this->object(), ['message' => 'x', 'audienceGroups' => $bad]);
				$this->fail('accepted '.json_encode($bad));
			} catch (TimelineValidationException $e) {
				$this->assertArrayHasKey('audienceGroups', $e->getErrors());
			}
		}
	}

	public function testTheListAsksTheMapperForTheReadersGroups(): void {
		$this->readerGroups = ['behandelaars', 'admin'];
		$this->mapper->expects($this->once())->method('findForObject')
			->with('case-1', $this->callback(static fn (ListQuery $page): bool => $page->limit === 50 && $page->filters === []), ['behandelaars', 'admin'])
			->willReturn([]);

		$this->service()->listForObject($this->object(), new ListQuery(limit: 50));
	}

	public function testAMemberReadsTheEntryAndAnyoneElseFindsNothing(): void {
		$this->mapper->method('findByUuid')->willReturn($this->entryFor(['vertrouwenspersonen']));

		$this->readerGroups = ['vertrouwenspersonen'];
		$this->assertNotNull($this->actions()->get($this->object(), 'entry-1'));

		$this->readerGroups = ['behandelaars'];
		$this->assertNull($this->actions()->get($this->object(), 'entry-1'));
	}

	public function testBeingAnAdminIsNotMembership(): void {
		$this->mapper->method('findByUuid')->willReturn($this->entryFor(['vertrouwenspersonen']));
		$this->readerGroups = ['admin'];

		$this->assertNull($this->actions()->get($this->object(), 'entry-1'));
	}

	public function testWithoutASessionNoRestrictedEntryIsRead(): void {
		$this->mapper->method('findByUuid')->willReturn($this->entryFor(['vertrouwenspersonen']));
		$this->signedIn = false;

		$this->assertNull($this->actions()->get($this->object(), 'entry-1'));
		$this->assertSame([], $this->audience()->readerGroups());
	}

	public function testAnAudienceWithoutTheGroupManagerRefusesGroupsAndHidesRestrictedEntries(): void {
		$kinds = $this->createMock(TimelineKindService::class);
		$kinds->method('validateFields')->willReturn([]);
		$visibility = $this->createMock(TimelineVisibilityService::class);
		$visibility->method('normalise')->willReturn('internal');
		$this->mapper->method('findByUuid')->willReturn($this->entryFor(['vertrouwenspersonen']));
		$records = new TimelineEntryRecords(entryMapper: $this->mapper, kinds: $kinds, languages: new LanguageDetector());
		$guards  = new TimelineEntryGuards(
			audience: new TimelineAudience(userSession: $this->createMock(IUserSession::class), groups: null)
		);
		$logger  = $this->createMock(LoggerInterface::class);
		$actions = new TimelineEntryActions($records, $visibility, $guards, $logger);
		$service = new TimelineEntryService($records, $visibility, $guards, $logger);

		$this->assertNull($actions->get($this->object(), 'entry-1'));
		$this->expectException(TimelineValidationException::class);
		$service->record($this->object(), ['message' => 'x', 'audienceGroups' => ['vertrouwenspersonen']]);
	}

	public function testTheReaderUidIsTheSignedInUsersAndNullWithoutASession(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('archivist');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$audience = new TimelineAudience(userSession: $session, groups: null);

		$this->assertSame('archivist', $audience->readerUid());
		$this->assertNull($audience->readerUid());
	}
}
