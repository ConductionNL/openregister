<?php

/**
 * After the last SSE frame the open transaction is committed on success and rolled back on an error,
 * and a failing finalisation is logged instead of masking the frame already sent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ChatStreamController;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Mcp\Service\ChatService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ChatStreamControllerFactory;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\ChatStreamController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ChatStreamControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ChatStreamChat::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ChatStreamPlatform::class)]
final class ChatStreamControllerShutdownTest extends TestCase {

	/**
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection $db;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->db     = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	public function testTheFinalFrameCommitsTheOpenTransaction(): void {
		$this->db->method('inTransaction')->willReturn(true);
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$this->shutdown(rollback: false);
	}//end testTheFinalFrameCommitsTheOpenTransaction()

	public function testAnErrorFrameRollsBackThePartialWrites(): void {
		$this->db->method('inTransaction')->willReturn(true);
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$this->shutdown(rollback: true);
	}//end testAnErrorFrameRollsBackThePartialWrites()

	public function testWithoutATransactionNothingIsFinalised(): void {
		$this->db->method('inTransaction')->willReturn(false);
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$this->shutdown(rollback: true);
	}//end testWithoutATransactionNothingIsFinalised()

	public function testAFailingFinalisationIsLoggedNotThrown(): void {
		$this->db->method('inTransaction')->willReturn(true);
		$this->db->method('commit')->willThrowException(new RuntimeException('connection lost'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[ChatStreamController] Shutdown finalisation failed',
			$this->callback(static fn (array $context): bool => $context['rollback'] === false && $context['error'] === 'connection lost')
		);

		$this->shutdown(rollback: false);
	}//end testAFailingFinalisationIsLoggedNotThrown()

	public function testAFrameIsOneEventAndDataLineWithSlashesAndAccentsUnescaped(): void {
		$this->expectOutputString("event: final\ndata: {\"text\":\"Zie /apps/hermiq voor één antwoord\"}\n\n");

		(new ReflectionMethod(ChatStreamController::class, 'emitSseEvent'))->invoke(
			$this->controller(),
			'final',
			['text' => 'Zie /apps/hermiq voor één antwoord']
		);
	}//end testAFrameIsOneEventAndDataLineWithSlashesAndAccentsUnescaped()

	/**
	 * The heartbeat clock reads wall time in seconds, as the 15-second heartbeat gap assumes.
	 *
	 * @return void
	 */
	public function testTheHeartbeatClockReadsWallTimeInSeconds(): void {
		$before = microtime(true);
		$now    = (new ReflectionMethod(ChatStreamController::class, 'now'))->invoke($this->controller());
		$after  = microtime(true);

		$this->assertIsFloat($now);
		$this->assertGreaterThanOrEqual($before, $now);
		$this->assertLessThanOrEqual($after, $now);
	}//end testTheHeartbeatClockReadsWallTimeInSeconds()

	/**
	 * Run the controller's shutdown step; emitAndExit() calls it right before exit.
	 *
	 * @param bool $rollback True on the error path.
	 *
	 * @return void
	 */
	private function shutdown(bool $rollback): void {
		(new ReflectionMethod(ChatStreamController::class, 'safeShutdown'))->invoke($this->controller(), $rollback);
	}//end shutdown()

	/**
	 * The controller over this test's connection and logger.
	 *
	 * @return ChatStreamController
	 */
	private function controller(): ChatStreamController {
		return ChatStreamControllerFactory::create(
			request: $this->createMock(IRequest::class),
			chatService: $this->createMock(ChatService::class),
			conversationMapper: $this->createMock(ConversationMapper::class),
			agentMapper: $this->createMock(AgentMapper::class),
			logger: $this->logger,
			userSession: $this->createMock(IUserSession::class),
			db: $this->db
		);
	}//end controller()
}//end class
