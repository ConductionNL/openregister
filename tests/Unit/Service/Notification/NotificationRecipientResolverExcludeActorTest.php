<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers `excludeActor: true` on a recipients entry: the user who caused the
 * event is left out of that entry, and only that entry.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-recipient-entry-may-leave-out-the-user-who-caused-the-event
 */
class NotificationRecipientResolverExcludeActorTest extends TestCase {
	private NotificationRecipientResolver $resolver;

	protected function setUp(): void {
		parent::setUp();
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturn(true);
		$this->resolver = new NotificationRecipientResolver(
			$userManager,
			$this->createMock(IGroupManager::class),
			$this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A source whose `assignee` field holds anna, caused by $actor.
	 *
	 * @param string|null $actor The user who caused the event.
	 *
	 * @return RecipientSource
	 */
	private static function source(?string $actor): RecipientSource {
		return new RecipientSource(data: ['assignee' => 'anna'], object: null, context: [], scope: new \OCA\OpenRegister\Notifications\Service\Notification\RecipientScope(actorUid: $actor));
	}

	/**
	 * Assigning a task to yourself does not tell you it was assigned to you.
	 */
	public function testTheActorIsLeftOutWhenTheEntryAsksForIt(): void {
		$uids = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'field', 'field' => 'assignee', 'excludeActor' => true]],
			source: self::source(actor: 'anna')
		);

		$this->assertSame([], $uids);
	}

	/**
	 * Somebody else assigning the task still reaches the assignee.
	 */
	public function testAnotherActorDoesNotRemoveTheRecipient(): void {
		$uids = $this->resolver->resolve(
			recipientsSpec: [['kind' => 'field', 'field' => 'assignee', 'excludeActor' => true]],
			source: self::source(actor: 'bram')
		);

		$this->assertSame(['anna'], $uids);
	}

	/**
	 * Without the flag, or with it false, the actor is notified as before.
	 */
	public function testWithoutTheFlagTheActorIsKept(): void {
		foreach ([[], ['excludeActor' => false]] as $extra) {
			$uids = $this->resolver->resolve(
				recipientsSpec: [['kind' => 'field', 'field' => 'assignee'] + $extra],
				source: self::source(actor: 'anna')
			);

			$this->assertSame(['anna'], $uids);
		}
	}

	/**
	 * Only the flagged entry loses the actor; another entry reaching them still does.
	 */
	public function testOnlyTheFlaggedEntryLosesTheActor(): void {
		$uids = $this->resolver->resolve(
			recipientsSpec: [
				['kind' => 'field', 'field' => 'assignee', 'excludeActor' => true],
				['kind' => 'users', 'users' => ['anna', 'cees']],
			],
			source: self::source(actor: 'anna')
		);

		$this->assertSame(['anna', 'cees'], $uids);
	}

	/**
	 * Without a known actor (a sweep, no session) nobody is dropped.
	 */
	public function testAnUnknownActorDropsNobody(): void {
		foreach ([null, ''] as $actor) {
			$uids = $this->resolver->resolve(
				recipientsSpec: [['kind' => 'field', 'field' => 'assignee', 'excludeActor' => true]],
				source: self::source(actor: $actor)
			);

			$this->assertSame(['anna'], $uids);
		}
	}
}
