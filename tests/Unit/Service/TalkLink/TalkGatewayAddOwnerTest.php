<?php

/**
 * Direct tests for TalkGateway::addOwner: the owner joins the room as a user participant when Talk's
 * ParticipantService is there, and a missing or failing service never breaks the caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TalkLink;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\TalkLink\TalkGateway;
use OCP\App\IAppManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Service\TalkLink\TalkGateway::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TalkGatewayAddOwnerTest extends TestCase {

	private const PARTICIPANT_SERVICE = 'OCA\\Talk\\Service\\ParticipantService';

	/**
	 * The logger the gateway reports through.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The creator is added as one user actor with Talk's owner type, so it may invite others.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testTheCreatorJoinsAsTheRoomOwner(): void {
		self::declareParticipantService();
		$service = new \OCA\Talk\Service\ParticipantService();
		$room    = new stdClass();
		$gateway = $this->gateway($service);
		$this->logger->expects($this->never())->method('debug');

		$gateway->addOwner($room, 'jan');

		$this->assertSame([[$room, [['actorType' => 'users', 'actorId' => 'jan', 'participantType' => 1]]]], $service->calls);
	}

	/**
	 * A service without addUsers is left alone.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAServiceWithoutAddUsersIsLeftAlone(): void {
		self::declareParticipantService();
		$gateway = $this->gateway(new stdClass());
		$this->logger->expects($this->never())->method('debug');

		$gateway->addOwner(new stdClass(), 'jan');
	}

	/**
	 * A failing addUsers is logged at debug and swallowed.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testAFailingAddIsLoggedAndSwallowed(): void {
		self::declareParticipantService();
		$gateway = $this->gateway(new \OCA\Talk\Service\ParticipantService());
		$this->logger->expects($this->once())->method('debug')->with('Failed to add owner as Talk participant: talk says no');

		$gateway->addOwner(new stdClass(), 'boom');
	}

	/**
	 * Without Talk installed nothing is resolved and nothing happens.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	public function testWithoutTalkNothingIsResolved(): void {
		$this->assertFalse(class_exists(self::PARTICIPANT_SERVICE));
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$gateway = new TalkGateway(
			$container,
			new LinkServiceRuntime($this->createMock(IAppManager::class), $this->createMock(IUserSession::class), $this->createMock(LoggerInterface::class))
		);

		$gateway->addOwner(new stdClass(), 'jan');
	}

	/**
	 * A gateway whose container answers the participant service with the given object.
	 *
	 * @param object $participantService The service.
	 *
	 * @return TalkGateway
	 */
	private function gateway(object $participantService): TalkGateway {
		$this->logger = $this->createMock(LoggerInterface::class);
		$container    = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(self::PARTICIPANT_SERVICE)->willReturn($participantService);

		return new TalkGateway(
			$container,
			new LinkServiceRuntime($this->createMock(IAppManager::class), $this->createMock(IUserSession::class), $this->logger)
		);
	}

	/**
	 * Declare a stand-in for Talk's ParticipantService that records addUsers and fails for actor `boom`.
	 *
	 * @return void
	 */
	private static function declareParticipantService(): void {
		eval(
			'namespace OCA\\Talk\\Service; class ParticipantService { public array $calls = []; '
			.'public function addUsers(object $room, array $actors): void { $this->calls[] = [$room, $actors]; '
			.'if ($actors[0]["actorId"] === "boom") { throw new \\RuntimeException("talk says no"); } } }'
		);
	}
}
