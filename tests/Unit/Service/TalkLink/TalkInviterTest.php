<?php

/**
 * TalkInviter: an e-mail guest is added to an object's Talk room, or the invite
 * degrades with the reason when Talk, the room or the participant service is missing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\TalkLink
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TalkLink;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\TalkLink\ExternalInvitation;
use OCA\OpenRegister\Service\TalkLink\LinkedRoom;
use OCA\OpenRegister\Service\TalkLink\TalkGateway;
use OCA\OpenRegister\Service\TalkLink\TalkInvitee;
use OCA\OpenRegister\Service\TalkLink\TalkInviter;
use OCA\OpenRegister\Service\TalkLink\TalkSession;
use OCP\App\IAppManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A stand-in for Talk's classes, so the gateway's class_exists() guard passes.
 */
class TalkInviterTestTalkStub {
}

// Same skip-if-present convention as TalkLinkServiceTest: whichever test aliases first wins.
if (class_exists('OCA\\Talk\\Manager') === false) {
	class_alias(TalkInviterTestTalkStub::class, 'OCA\\Talk\\Manager');
}

if (class_exists('OCA\\Talk\\Service\\ParticipantService') === false) {
	class_alias(TalkInviterTestTalkStub::class, 'OCA\\Talk\\Service\\ParticipantService');
}

#[CoversClass(TalkInviter::class)]
#[UsesClass(ExternalInvitation::class)]
#[UsesClass(LinkedRoom::class)]
#[UsesClass(LinkServiceRuntime::class)]
#[UsesClass(TalkGateway::class)]
#[UsesClass(TalkSession::class)]
#[UsesClass(TalkInvitee::class)]
final class TalkInviterTest extends TestCase {

	private LoggerInterface $logger;

	/** @var array<int, array{0: object, 1: array<int, array<string, string>>}> */
	public array $added = [];

	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->added  = [];
	}

	/**
	 * An inviter over a gateway whose container answers the given manager and participant service.
	 */
	private function inviter(bool $talkEnabled, ?object $manager, ?object $participants): TalkInviter {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->with('spreed')->willReturn($talkEnabled);
		$runtime = new LinkServiceRuntime(appManager: $apps, userSession: $this->createMock(IUserSession::class), logger: $this->logger);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($manager, $participants): object {
				$found = match ($id) {
					'OCA\\Talk\\Manager' => $manager,
					'OCA\\Talk\\Service\\ParticipantService' => $participants,
					default => null,
				};
				return $found ?? throw new RuntimeException('not registered: ' . $id);
			}
		);

		return new TalkInviter(talk: new TalkGateway(container: $container, runtime: $runtime), runtime: $runtime);
	}

	/**
	 * A Talk manager that knows one room, for one user.
	 */
	private function manager(object $room): object {
		return new class($room) {
			public function __construct(private object $room) {
			}

			public function getRoomForUserByToken(string $token, string $uid): object {
				if ($token !== 'room-1' || $uid !== 'alice') {
					throw new RuntimeException('no room');
				}

				return $this->room;
			}
		};
	}

	/**
	 * A participant service that records what it adds, or fails.
	 */
	private function participants(?string $failure = null): object {
		return new class($this, $failure) {
			public function __construct(private TalkInviterTest $test, private ?string $failure) {
			}

			/**
			 * @param array<int, array<string, string>> $users
			 */
			public function addUsers(object $room, array $users): void {
				if ($this->failure !== null) {
					throw new RuntimeException($this->failure);
				}

				$this->test->added[] = [$room, $users];
			}
		};
	}

	private function invitation(?string $displayName): ExternalInvitation {
		return new ExternalInvitation(
			room: new LinkedRoom(objectUuid: 'obj-1', roomToken: 'room-1'),
			invitee: new TalkInvitee(email: 'guest@example.org', displayName: $displayName)
		);
	}

	public function testTheGuestIsAddedUnderTheirDisplayName(): void {
		$room = new \stdClass();

		$result = $this->inviter(talkEnabled: true, manager: $this->manager(room: $room), participants: $this->participants())
			->invite(invitation: $this->invitation(displayName: 'Guest Person'), userUid: 'alice');

		$this->assertSame(['invited' => true, 'actorType' => 'emails', 'actorId' => 'guest@example.org'], $result);
		$this->assertCount(1, $this->added);
		$this->assertSame($room, $this->added[0][0]);
		$this->assertSame([['actorType' => 'emails', 'actorId' => 'guest@example.org', 'displayName' => 'Guest Person']], $this->added[0][1]);
	}

	public function testAGuestWithoutADisplayNameIsShownByEmail(): void {
		foreach ([null, ''] as $displayName) {
			$this->added = [];
			$this->inviter(talkEnabled: true, manager: $this->manager(room: new \stdClass()), participants: $this->participants())
				->invite(invitation: $this->invitation(displayName: $displayName), userUid: 'alice');

			$this->assertSame('guest@example.org', $this->added[0][1][0]['displayName']);
		}
	}

	public function testWithoutTalkTheInviteDegrades(): void {
		$result = $this->inviter(talkEnabled: false, manager: $this->manager(room: new \stdClass()), participants: $this->participants())
			->invite(invitation: $this->invitation(displayName: null), userUid: 'alice');

		$this->assertSame(['invited' => false, 'unavailable' => true, 'cause' => 'talk-not-available'], $result);
		$this->assertSame([], $this->added);
	}

	public function testARoomTheUserCannotSeeDegrades(): void {
		$result = $this->inviter(talkEnabled: true, manager: $this->manager(room: new \stdClass()), participants: $this->participants())
			->invite(invitation: $this->invitation(displayName: null), userUid: 'bob');

		$this->assertSame(['invited' => false, 'unavailable' => true, 'cause' => 'room-not-found'], $result);
	}

	public function testAMissingParticipantServiceDegrades(): void {
		$result = $this->inviter(talkEnabled: true, manager: $this->manager(room: new \stdClass()), participants: null)
			->invite(invitation: $this->invitation(displayName: null), userUid: 'alice');

		$this->assertSame(['invited' => false, 'unavailable' => true, 'cause' => 'participant-service-unavailable'], $result);
	}

	public function testAParticipantServiceWithoutAddUsersDegrades(): void {
		$result = $this->inviter(talkEnabled: true, manager: $this->manager(room: new \stdClass()), participants: new \stdClass())
			->invite(invitation: $this->invitation(displayName: null), userUid: 'alice');

		$this->assertSame(['invited' => false, 'unavailable' => true, 'cause' => 'participant-service-unavailable'], $result);
	}

	public function testAFailingAddIsLoggedAndDegradesWithItsMessage(): void {
		$this->logger->expects($this->once())->method('warning')->with('Failed to invite external Talk participant: guest limit reached');

		$result = $this->inviter(talkEnabled: true, manager: $this->manager(room: new \stdClass()), participants: $this->participants(failure: 'guest limit reached'))
			->invite(invitation: $this->invitation(displayName: null), userUid: 'alice');

		$this->assertSame(['invited' => false, 'unavailable' => true, 'cause' => 'guest limit reached'], $result);
	}
}
