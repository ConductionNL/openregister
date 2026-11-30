<?php

/**
 * MailMessageDeletedListener: Mail's delete event reconciles the account's email links.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\MailMessageDeletedListener;
use OCA\OpenRegister\Service\EmailLinkReconciler;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Listener\MailMessageDeletedListener
 */
class MailMessageDeletedListenerTest extends TestCase {

	/** @var EmailLinkReconciler&MockObject */
	private EmailLinkReconciler $reconciler;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private MailMessageDeletedListener $listener;

	protected function setUp(): void {
		$this->reconciler = $this->createMock(EmailLinkReconciler::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->listener = new MailMessageDeletedListener(reconciler: $this->reconciler, logger: $this->logger);
	}

	/**
	 * An event shaped like Mail's MessageDeletedEvent, for the given account id.
	 *
	 * @param mixed $accountId What the account's getId() answers.
	 */
	private function mailEvent(mixed $accountId): Event {
		$account = new class($accountId) {
			public function __construct(private mixed $id) {
			}

			public function getId(): mixed {
				return $this->id;
			}
		};

		return new class($account) extends Event {
			public function __construct(private object $account) {
				parent::__construct();
			}

			public function getAccount(): object {
				return $this->account;
			}
		};
	}

	public function testItListensToMailsEventByName(): void {
		$this->assertSame('OCA\\Mail\\Events\\MessageDeletedEvent', MailMessageDeletedListener::EVENT);
	}

	public function testTheEventsAccountIsReconciled(): void {
		$this->reconciler->expects($this->once())->method('reconcileAccount')->with(7)
			->willReturn(['kept' => 2, 'repointed' => 0, 'removed' => 1]);
		$this->logger->expects($this->once())->method('info');

		$this->listener->handle($this->mailEvent(accountId: 7));
	}

	public function testAnEventWithoutAnAccountIsIgnored(): void {
		$this->reconciler->expects($this->never())->method('reconcileAccount');

		$this->listener->handle(new Event());
		$this->listener->handle($this->mailEvent(accountId: null));
		$this->listener->handle($this->mailEvent(accountId: 0));
	}

	public function testAFailingReconciliationIsLoggedAndDoesNotStopMail(): void {
		$this->reconciler->method('reconcileAccount')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('account 7'));

		$this->listener->handle($this->mailEvent(accountId: 7));
	}
}
