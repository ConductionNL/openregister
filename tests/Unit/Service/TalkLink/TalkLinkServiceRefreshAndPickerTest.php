<?php

/**
 * TalkLinkService with Talk present: a stale link row is refreshed from its room and cached, a fresh or
 * unreachable one is returned as stored, and the room picker lists the user's linkable rooms.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TalkLink;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Db\TalkLinkMapperInterface;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\TalkLinkService;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\TalkLinkService::class)]
#[CoversClass(\OCA\OpenRegister\Service\TalkLink\RoomRefreshRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\TalkLink\RoomPickerQuery::class)]
#[CoversClass(\OCA\OpenRegister\Service\TalkLink\RoomPickerRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\TalkLink\TalkViewer::class)]
#[UsesClass(\OCA\OpenRegister\Db\TalkLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\TalkLink\TalkGateway::class)]
#[UsesClass(\OCA\OpenRegister\Service\TalkLink\TalkInviter::class)]
#[UsesClass(\OCA\OpenRegister\Service\TalkLink\TalkLinkFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\TalkLink\TalkRoomFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\TalkLink\TalkSession::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TalkLinkServiceRefreshAndPickerTest extends TestCase {

	private const MANAGER = 'OCA\\Talk\\Manager';

	private const PARTICIPANT_SERVICE = 'OCA\\Talk\\Service\\ParticipantService';

	/**
	 * @var TalkLinkMapperInterface&MockObject
	 */
	private TalkLinkMapperInterface&MockObject $mapper;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Container lookups made, by class name.
	 *
	 * @var array<int, string>
	 */
	private array $lookups = [];

	/**
	 * A link never refreshed is read from its room as the current user and stored with the room's fields.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAStaleLinkIsRefreshedFromItsRoomAndStored(): void {
		$manager = $this->manager(['tok-1' => $this->room(name: 'Bouwaanvraag [or:abc-123]', type: 2, id: 41)]);
		$service = $this->service(manager: $manager, user: 'jan', participants: $this->participants(5));
		$link    = $this->link(token: 'tok-1');
		$this->mapper->method('findByObjectUuid')->with('abc-123')->willReturn([$link]);
		$this->mapper->expects($this->once())->method('update')->with($link)->willReturnArgument(0);

		$rows = $service->getLinkedRooms('abc-123');

		$this->assertSame([['tok-1', 'jan']], $manager->asked);
		$this->assertSame(41, $rows[0]['roomId']);
		$this->assertSame('Bouwaanvraag', $rows[0]['roomName']);
		$this->assertSame(2, $rows[0]['roomType']);
		$this->assertSame('Group', $rows[0]['subtitle']);
		$this->assertSame(5, $rows[0]['participantCount']);
		$this->assertSame('2026-12-01T10:00:00+00:00', $rows[0]['lastActivity']);
	}

	/**
	 * A link whose room was active within the last five minutes is returned as stored, without asking Talk.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testARecentlyActiveLinkIsReturnedAsStored(): void {
		$manager = $this->manager(['tok-1' => $this->room(name: 'Other', type: 3, id: 7)]);
		$service = $this->service(manager: $manager, user: 'jan', participants: null);
		$link    = $this->link(token: 'tok-1');
		$link->setLastActivity(new DateTime('-1 minute'));
		$link->setRoomName('Cached');
		$this->mapper->method('findByObjectUuid')->willReturn([$link]);
		$this->mapper->expects($this->never())->method('update');

		$rows = $service->getLinkedRooms('abc-123');

		$this->assertSame([], $manager->asked);
		$this->assertSame('Cached', $rows[0]['roomName']);
	}

	/**
	 * A stale link whose room Talk cannot find keeps its stored row and is not written.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAStaleLinkWhoseRoomIsGoneKeepsItsStoredRow(): void {
		$manager = $this->manager([]);
		$service = $this->service(manager: $manager, user: 'jan', participants: null);
		$link    = $this->link(token: 'gone');
		$link->setRoomName('Cached');
		$this->mapper->method('findByObjectUuid')->willReturn([$link]);
		$this->mapper->expects($this->never())->method('update');

		$rows = $service->getLinkedRooms('abc-123');

		$this->assertSame([['gone', 'jan']], $manager->asked);
		$this->assertSame('Cached', $rows[0]['roomName']);
	}

	/**
	 * A refresh that fails while storing keeps the stored row and logs the stale link at debug.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testARefreshThatCannotBeStoredKeepsTheStoredRow(): void {
		$manager = $this->manager(['tok-1' => $this->room(name: 'Fresh', type: 2, id: 41)]);
		$service = $this->service(manager: $manager, user: 'jan', participants: $this->participants(1));
		$link    = $this->link(token: 'tok-1');
		$link->setRoomName('Cached');
		$this->mapper->method('findByObjectUuid')->willReturn([$link]);
		$this->mapper->method('update')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('debug')
			->with('Stale talk link for room tok-1: db down');

		$rows = $service->getLinkedRooms('abc-123');

		$this->assertNull($rows[0]['roomId']);
		$this->assertSame('Cached', $rows[0]['roomName']);
	}

	/**
	 * Without a signed-in user, stale rows are returned as stored and Talk is never asked for a room.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testWithoutAUserStaleRowsAreReturnedAsStored(): void {
		$manager = $this->manager(['tok-1' => $this->room(name: 'Fresh', type: 2, id: 41)]);
		$service = $this->service(manager: $manager, user: null, participants: null);
		$link    = $this->link(token: 'tok-1');
		$link->setRoomName('Cached');
		$this->mapper->method('findByObjectUuid')->willReturn([$link]);
		$this->mapper->expects($this->never())->method('update');

		$rows = $service->getLinkedRooms('abc-123');

		$this->assertSame([], $manager->asked);
		$this->assertSame('Cached', $rows[0]['roomName']);
	}

	/**
	 * The picker lists the user's rooms with token, cleaned name, type and member count, leaves out rooms
	 * without a token and the changelog and note-to-self rooms, and filters on the name case-insensitively.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testThePickerListsTheUsersLinkableRooms(): void {
		$manager        = $this->manager([]);
		$manager->rooms = [
			'Team Vergunningen [or:abc]' => $this->room(name: 'Team Vergunningen [or:abc]', type: 2, id: 1, token: 'a'),
			'Changelog'                  => $this->room(name: 'Vergunningen changelog', type: 4, id: 2, token: 'b'),
			'Note to self'               => $this->room(name: 'Vergunningen notes', type: 6, id: 3, token: 'c'),
			'No token'                   => $this->room(name: 'Vergunningen draft', type: 2, id: 4, token: ''),
			'Elsewhere'                  => $this->room(name: 'Koffie', type: 3, id: 5, token: 'e'),
		];
		$service = $this->service(manager: $manager, user: 'jan', participants: $this->participants(3));

		$all      = $service->getAvailableRoomsForUser();
		$filtered = $service->getAvailableRoomsForUser('  VERGUN ');

		$this->assertSame([['jan', [], true], ['jan', [], true]], $manager->listed);
		$this->assertSame(
			[
				['token' => 'a', 'name' => 'Team Vergunningen', 'type' => 2, 'participantCount' => 3],
				['token' => 'e', 'name' => 'Koffie', 'type' => 3, 'participantCount' => 3],
			],
			$all
		);
		$this->assertSame([['token' => 'a', 'name' => 'Team Vergunningen', 'type' => 2, 'participantCount' => 3]], $filtered);
	}

	/**
	 * When Talk cannot list the user's rooms, or answers with no list, the picker is empty.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testThePickerIsEmptyWhenTalkCannotListRooms(): void {
		$manager        = $this->manager([]);
		$manager->rooms = new RuntimeException('talk says no');
		$service        = $this->service(manager: $manager, user: 'jan', participants: null);
		$this->logger->expects($this->once())->method('debug')
			->with('Talk Manager::getRoomsForUser failed: talk says no');

		$this->assertSame([], $service->getAvailableRoomsForUser());

		$manager->rooms = 'not a list';
		$this->assertSame([], $service->getAvailableRoomsForUser());
	}

	/**
	 * Without a signed-in user, the picker is empty and Talk is not asked.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testThePickerIsEmptyWithoutAUser(): void {
		$manager = $this->manager([]);
		$service = $this->service(manager: $manager, user: null, participants: null);

		$this->assertSame([], $service->getAvailableRoomsForUser());
		$this->assertSame([], $manager->listed);
		$this->assertSame([], $this->lookups);
	}

	/**
	 * The service with Talk enabled, its Manager and (optionally) ParticipantService resolvable.
	 *
	 * @param object      $manager      The Manager stand-in.
	 * @param string|null $user         The signed-in user, or null for none.
	 * @param object|null $participants The ParticipantService stand-in, or null when it cannot be resolved.
	 *
	 * @return TalkLinkService
	 */
	private function service(object $manager, ?string $user, ?object $participants): TalkLinkService {
		self::declareTalk();
		$this->mapper = $this->createMock(TalkLinkMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->with('spreed')->willReturn(true);

		$session = $this->createMock(IUserSession::class);
		if ($user !== null) {
			$iUser = $this->createMock(IUser::class);
			$iUser->method('getUID')->willReturn($user);
			$session->method('getUser')->willReturn($iUser);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($manager, $participants): object {
				$this->lookups[] = $id;
				if ($id === self::MANAGER) {
					return $manager;
				}

				if ($id === self::PARTICIPANT_SERVICE && $participants !== null) {
					return $participants;
				}

				throw new RuntimeException('not resolvable: ' . $id);
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TalkLinkService(
			$this->mapper,
			new \OCA\OpenRegister\Service\TalkLink\TalkGateway($container, new LinkServiceRuntime($appManager, $session, $this->logger)),
			$l10n,
			$this->createMock(SchemaMapperInterface::class)
		);
	}

	/**
	 * A Manager stand-in that finds the given rooms by token and lists `$rooms` for a user.
	 *
	 * @param array<string, object> $byToken The rooms by token.
	 *
	 * @return object
	 */
	private function manager(array $byToken): object {
		return new class($byToken) {
			/** @var array<int, array{0: string, 1: string}> */
			public array $asked = [];

			/** @var array<int, array<int, mixed>> */
			public array $listed = [];

			public mixed $rooms = [];

			/**
			 * @param array<string, object> $byToken The rooms by token.
			 */
			public function __construct(private array $byToken) {
			}

			public function getRoomForUserByToken(string $token, string $userId): object {
				$this->asked[] = [$token, $userId];
				if (isset($this->byToken[$token]) === false) {
					throw new RuntimeException('room not found');
				}

				return $this->byToken[$token];
			}

			public function getRoomsForUser(string $userId, array $sessionIds, bool $includeLastMessage): mixed {
				$this->listed[] = [$userId, $sessionIds, $includeLastMessage];
				if ($this->rooms instanceof RuntimeException) {
					throw $this->rooms;
				}

				return is_array($this->rooms) === true ? array_values($this->rooms) : $this->rooms;
			}
		};
	}

	/**
	 * A Talk room stand-in.
	 *
	 * @param string $name  Its name.
	 * @param int    $type  Its Room::TYPE_*.
	 * @param int    $id    Its id.
	 * @param string $token Its token.
	 *
	 * @return object
	 */
	private function room(string $name, int $type, int $id, string $token = 'tok-1'): object {
		return new class($name, $type, $id, $token) {
			public function __construct(
				private string $name,
				private int $type,
				private int $id,
				private string $token,
			) {
			}

			public function getId(): int {
				return $this->id;
			}

			public function getToken(): string {
				return $this->token;
			}

			public function getName(): string {
				return $this->name;
			}

			public function getType(): int {
				return $this->type;
			}

			public function getLastActivity(): DateTime {
				return new DateTime('2026-12-01T10:00:00+00:00');
			}
		};
	}

	/**
	 * A ParticipantService stand-in that counts the given number of actors in every room.
	 *
	 * @param int $count The count.
	 *
	 * @return object
	 */
	private function participants(int $count): object {
		return new class($count) {
			public function __construct(private int $count) {
			}

			public function getNumberOfActors(object $room): int {
				return $this->count;
			}
		};
	}

	/**
	 * A link row on object abc-123 that was never refreshed.
	 *
	 * @param string $token The room token.
	 *
	 * @return TalkLink
	 */
	private function link(string $token): TalkLink {
		$link = new TalkLink();
		$link->setObjectUuid('abc-123');
		$link->setRoomToken($token);

		return $link;
	}

	/**
	 * Declare Talk's Manager and ParticipantService class names so the gateway sees Talk installed.
	 *
	 * @return void
	 */
	private static function declareTalk(): void {
		if (class_exists(self::MANAGER) === false) {
			eval('namespace OCA\\Talk; class Manager {}');
		}

		if (class_exists(self::PARTICIPANT_SERVICE) === false) {
			eval('namespace OCA\\Talk\\Service; class ParticipantService {}');
		}
	}
}
