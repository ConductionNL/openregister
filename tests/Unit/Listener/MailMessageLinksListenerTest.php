<?php

/**
 * MailMessageLinksListener: Mail's message events reconcile the account's email links.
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

namespace OCA\Mail\Events {

use PHPUnit\Framework\Attributes\CoversClass;

	if (class_exists(BeforeMessageDeletedEvent::class) === false) {
		/**
		 * Stands in for Mail's event, which the listener matches by class name.
		 */
		class BeforeMessageDeletedEvent extends \OCP\EventDispatcher\Event {

			public function __construct(private object $account, private object $mailbox, private int $uid) {
				parent::__construct();
			}

			public function getAccount(): object {
				return $this->account;
			}

			public function getMailbox(): object {
				return $this->mailbox;
			}

			public function getUid(): int {
				return $this->uid;
			}
		}
	}
}

namespace OCA\OpenRegister\Tests\Unit\Listener {

	use OCA\Mail\Events\BeforeMessageDeletedEvent;
	use OCA\OpenRegister\Listener\MailMessageLinksListener;
	use OCA\OpenRegister\Service\EmailLinkReconciler;
	use OCP\EventDispatcher\Event;
	use PHPUnit\Framework\MockObject\MockObject;
	use PHPUnit\Framework\TestCase;
	use Psr\Log\LoggerInterface;
	use RuntimeException;

	#[CoversClass(\OCA\OpenRegister\Listener\MailMessageLinksListener::class)]
	class MailMessageLinksListenerTest extends TestCase {

		/** @var EmailLinkReconciler&MockObject */
		private EmailLinkReconciler $reconciler;

		/** @var LoggerInterface&MockObject */
		private LoggerInterface $logger;

		private MailMessageLinksListener $listener;

		protected function setUp(): void {
			$this->reconciler = $this->createMock(EmailLinkReconciler::class);
			$this->logger = $this->createMock(LoggerInterface::class);
			$this->listener = new MailMessageLinksListener(reconciler: $this->reconciler, logger: $this->logger);
		}

		/**
		 * Mail's account: an id and a mail account naming the trash mailbox.
		 *
		 * @param mixed    $id      What getId() answers.
		 * @param int|null $trashId The trash mailbox id.
		 */
		private function account(mixed $id, ?int $trashId = 20): object {
			return new class($id, $trashId) {
				public function __construct(private mixed $id, private ?int $trashId) {
				}

				public function getId(): mixed {
					return $this->id;
				}

				public function getMailAccount(): object {
					// Mail's MailAccount entity answers its getters through __call.
					return new class($this->trashId) {
						public function __construct(private ?int $trashId) {
						}

						public function __call(string $name, array $args): mixed {
							return ($name === 'getTrashMailboxId') ? $this->trashId : null;
						}
					};
				}
			};
		}

		/**
		 * An event shaped like Mail's MessageDeletedEvent or SynchronizationEvent.
		 *
		 * @param object $account The account.
		 */
		private function mailEvent(object $account): Event {
			return new class($account) extends Event {
				public function __construct(private object $account) {
					parent::__construct();
				}

				public function getAccount(): object {
					return $this->account;
				}
			};
		}

		/**
		 * Mail's event before a delete, from the given mailbox.
		 *
		 * @param int $mailboxId The mailbox.
		 */
		private function beforeDelete(int $mailboxId): BeforeMessageDeletedEvent {
			return new BeforeMessageDeletedEvent($this->account(id: 7), new class($mailboxId) {
				public function __construct(private int $id) {
				}

				public function getId(): int {
					return $this->id;
				}
			}, 15);
		}

		public function testItListensToMailsEventsByNameAfterMail(): void {
			$this->assertSame(
				[
					'OCA\\Mail\\Events\\BeforeMessageDeletedEvent',
					'OCA\\Mail\\Events\\MessageDeletedEvent',
					'OCA\\Mail\\Events\\SynchronizationEvent',
				],
				MailMessageLinksListener::EVENTS
			);
			$this->assertLessThan(0, MailMessageLinksListener::PRIORITY);
		}

		public function testADeleteOrSyncRepointsTheAccountsLinks(): void {
			$this->reconciler->expects($this->once())->method('reconcileAccount')->with(7)
				->willReturn(['kept' => 2, 'repointed' => 1, 'removed' => 0]);
			$this->reconciler->expects($this->never())->method('releaseMessage');
			$this->logger->expects($this->once())->method('info')->with($this->stringContains('1 email links repointed'));

			$this->listener->handle($this->mailEvent(account: $this->account(id: 7)));
		}

		public function testNothingChangedLogsNothing(): void {
			$this->reconciler->method('reconcileAccount')->willReturn(['kept' => 2, 'repointed' => 0, 'removed' => 0]);
			$this->logger->expects($this->never())->method('info');

			$this->listener->handle($this->mailEvent(account: $this->account(id: 7)));
		}

		public function testADeleteFromTheTrashReleasesThatMessage(): void {
			$this->reconciler->expects($this->once())->method('releaseMessage')->with(7, 20, 15)
				->willReturn(['kept' => 0, 'repointed' => 0, 'removed' => 1]);
			$this->reconciler->expects($this->never())->method('reconcileAccount');
			$this->logger->expects($this->once())->method('info')->with($this->stringContains('1 removed'));

			$this->listener->handle($this->beforeDelete(mailboxId: 20));
		}

		public function testADeleteOutsideTheTrashIsAMoveAndReleasesNothing(): void {
			$this->reconciler->expects($this->never())->method('releaseMessage');
			$this->reconciler->expects($this->never())->method('reconcileAccount');

			$this->listener->handle($this->beforeDelete(mailboxId: 4));
		}

		public function testAnEventWithoutAnAccountIsIgnored(): void {
			$this->reconciler->expects($this->never())->method('reconcileAccount');

			$this->listener->handle(new Event());
			$this->listener->handle($this->mailEvent(account: $this->account(id: null)));
			$this->listener->handle($this->mailEvent(account: $this->account(id: 0)));
			$this->listener->handle($this->mailEvent(account: $this->account(id: '7')));
		}

		public function testAFailingReconciliationIsLoggedAndDoesNotStopMail(): void {
			$this->reconciler->method('reconcileAccount')->willThrowException(new RuntimeException('db down'));
			$this->logger->expects($this->once())->method('warning')->with($this->stringContains('account 7'));

			$this->listener->handle($this->mailEvent(account: $this->account(id: 7)));
		}
	}
}
