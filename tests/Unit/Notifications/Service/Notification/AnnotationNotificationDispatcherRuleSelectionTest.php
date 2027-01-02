<?php

/**
 * Which declared rules fire for an event, and which recipients web push may reach.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationEvent;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * Covers AnnotationNotificationDispatcher::firableRules(), ::webPushRecipients()
 * and RuleFiring::forEvent().
 */
final class AnnotationNotificationDispatcherRuleSelectionTest extends TestCase {

	/**
	 * An ordinary dispatch fires every well-formed rule without a reminder block.
	 *
	 * @return void
	 */
	public function testAnOrdinaryDispatchSkipsRemindersAndMalformedRules(): void {
		$rules = [
			'created'  => ['trigger' => 'created'],
			'nudge'    => ['trigger' => 'scheduled', 'reminder' => ['every' => 'P1D']],
			'broken'   => 'not a rule',
			'assigned' => ['trigger' => 'updated'],
		];

		$this->assertSame(
			['created', 'assigned'],
			array_keys(self::firableRules(notifications: $rules, context: []))
		);
	}//end testAnOrdinaryDispatchSkipsRemindersAndMalformedRules()

	/**
	 * A reminder dispatch fires only the rule it names.
	 *
	 * @return void
	 */
	public function testAReminderDispatchFiresOnlyTheRuleItNames(): void {
		$rules = [
			'created' => ['trigger' => 'created'],
			'nudge'   => ['trigger' => 'scheduled', 'reminder' => ['every' => 'P1D']],
		];

		$fired = self::firableRules(
			notifications: $rules,
			context: ['reminderSequence' => 2, 'notificationName' => 'nudge']
		);

		$this->assertSame(['nudge'], array_keys($fired));
	}//end testAReminderDispatchFiresOnlyTheRuleItNames()

	/**
	 * Web push reaches only non-empty uids of users that exist, in order.
	 *
	 * @return void
	 */
	public function testWebPushSkipsEmptyNonStringAndUnknownRecipients(): void {
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => $uid !== 'ghost'
		);

		$firing             = $this->firing();
		$firing->recipients = ['ines', '', 'ghost', 42, 'anneli'];

		$method = new ReflectionMethod(AnnotationNotificationDispatcher::class, 'webPushRecipients');

		$this->assertSame(
			['ines', 'anneli'],
			$method->invoke($this->dispatcherWith(userManager: $userManager), $firing)
		);
	}//end testWebPushSkipsEmptyNonStringAndUnknownRecipients()

	/**
	 * A firing built for an event takes the object and extras from the event and
	 * the rule's name, spec, schema and subject from the declaration.
	 *
	 * @return void
	 */
	public function testAFiringForAnEventCarriesTheEventAndTheDeclaredRule(): void {
		$object = new ObjectEntity();
		$schema = new Schema();
		$schema->setSlug('zaak');

		$firing = RuleFiring::forEvent(
			event: new NotificationEvent(object: $object, trigger: 'created', context: ['by' => 'ines']),
			declared: ['ruleId' => 'welcome', 'spec' => ['channels' => ['in-app']], 'schema' => $schema, 'subjectKey' => 'object_created']
		);

		$this->assertSame('welcome', $firing->ruleId);
		$this->assertSame(['channels' => ['in-app']], $firing->spec);
		$this->assertSame($object, $firing->object);
		$this->assertSame($schema, $firing->schema);
		$this->assertSame(['by' => 'ines'], $firing->context);
		$this->assertSame('object_created', $firing->subjectKey);
		$this->assertSame('zaak', $firing->schemaSlug);
	}//end testAFiringForAnEventCarriesTheEventAndTheDeclaredRule()

	/**
	 * Call the private static rule filter.
	 *
	 * @param array<int|string, mixed> $notifications The declared rules.
	 * @param array<string, mixed>     $context       The dispatch context.
	 *
	 * @return array<int|string, mixed> The rules that may fire.
	 */
	private static function firableRules(array $notifications, array $context): array {
		$method = new ReflectionMethod(AnnotationNotificationDispatcher::class, 'firableRules');

		return $method->invoke(null, $notifications, $context);
	}//end firableRules()

	/**
	 * A dispatcher whose only collaborator is a recipient resolver over the given users.
	 *
	 * @param IUserManager $userManager The users that exist.
	 *
	 * @return AnnotationNotificationDispatcher The dispatcher.
	 */
	private function dispatcherWith(IUserManager $userManager): AnnotationNotificationDispatcher {
		$audience = new RuleAudience(
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			recipientResolver: new NotificationRecipientResolver(
				userManager: $userManager,
				groupManager: $this->createMock(IGroupManager::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		$dispatcher = (new ReflectionClass(AnnotationNotificationDispatcher::class))->newInstanceWithoutConstructor();
		(function (RuleAudience $audience): void {
			$this->audience = $audience;
		})->call($dispatcher, $audience);

		return $dispatcher;
	}//end dispatcherWith()

	/**
	 * A firing of a plain rule on an empty object.
	 *
	 * @return RuleFiring The firing.
	 */
	private function firing(): RuleFiring {
		return new RuleFiring(
			rule: new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule(ruleId: 'push', spec: ['channels' => ['web-push']], schema: new Schema(), subjectKey: 'object_updated'),
			object: new ObjectEntity(),
			context: []
		);
	}//end firing()
}//end class
