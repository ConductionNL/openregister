<?php

/**
 * Direct tests for TransitionAnnouncer::announce and RbacRegistrar::bootDeclaredVerbs.
 *
 * Both were only reached through the transition engine and the app's boot
 * wiring. These tests call each one by name: what the transitioned event
 * carries (scope, actor, automatic flag), that a throwing listener is logged
 * and never undoes the committed move, and that the booted verb source answers
 * the permission catalogue's verbs, app-declared ones included.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\PermissionsDeclaringEvent;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer;
use OCA\OpenRegister\Service\Lifecycle\TransitionEventScope;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\Rbac\AppDeclaredVerbs;
use OCA\OpenRegister\Service\Rbac\RbacRegistrar;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * announce() and bootDeclaredVerbs() called by name.
 */
#[CoversClass(TransitionAnnouncer::class)]
#[CoversClass(RbacRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectTransitionedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionActor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEventScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AppDeclaredVerbs::class)]
#[UsesClass(\OCA\OpenRegister\Event\PermissionVerb::class)]
#[UsesClass(\OCA\OpenRegister\Event\PermissionsDeclaringEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PermissionCatalogue::class)]
final class TransitionAnnouncerAndRbacRegistrarDirectTest extends TestCase {

	/** @var list<Event> What the dispatcher was handed. */
	private array $dispatched = [];

	protected function tearDown(): void {
		(new AppDeclaredVerbs())->useSource(null);
	}//end tearDown()

	private function announcer(
		?string $applying,
		?string $uid,
		?\Throwable $listenerFailure = null,
		?LoggerInterface $logger = null
	): TransitionAnnouncer {
		$this->dispatched = [];
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event) use ($listenerFailure): void {
			$this->dispatched[] = $event;
			if ($listenerFailure !== null) {
				throw $listenerFailure;
			}
		});

		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$pass = $this->createMock(AutoTransitionPass::class);
		$pass->method('applyingAction')->willReturn($applying);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('no');
		$scope = new TransitionEventScope(
			$this->createMock(RegisterMapperInterface::class),
			$this->createMock(SchemaMapperInterface::class),
			$config,
			$this->createMock(LoggerInterface::class)
		);

		return new TransitionAnnouncer(
			$dispatcher,
			$session,
			new LifecycleWriteBoundary($this->createMock(LifecycleActionContext::class), $pass),
			$scope,
			$logger ?? $this->createMock(LoggerInterface::class)
		);
	}//end announcer()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('zaak-1');
		$object->setRegister('4');
		$object->setSchema('9');
		return $object;
	}//end object()

	public function testAMoveByAPersonIsAnnouncedWithItsScopeAndActor(): void {
		$object = $this->object();
		$this->announcer(null, 'behandelaar-1')->announce($object, new TransitionMove('afronden', 'open', 'afgerond'));

		$this->assertCount(1, $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(ObjectTransitionedEvent::class, $event);
		$this->assertSame($object, $event->getObject());
		$this->assertSame('afronden', $event->getAction());
		$this->assertSame('open', $event->getFrom());
		$this->assertSame('afgerond', $event->getTo());
		$this->assertSame('4', $event->getRegister());
		$this->assertSame('9', $event->getSchema());
		$this->assertSame('behandelaar-1', $event->getUserId());
		$this->assertFalse($event->isAutomatic());
	}//end testAMoveByAPersonIsAnnouncedWithItsScopeAndActor()

	public function testTheMoveTheAutomaticPassIsApplyingIsAnnouncedAsAutomatic(): void {
		$this->announcer('verlopen', null)->announce($this->object(), new TransitionMove('verlopen', 'open', 'vervallen'));

		$this->assertTrue($this->dispatched[0]->isAutomatic());
		$this->assertNull($this->dispatched[0]->getUserId());
	}//end testTheMoveTheAutomaticPassIsApplyingIsAnnouncedAsAutomatic()

	public function testAnotherMoveDuringTheAutomaticPassIsNotAutomatic(): void {
		$this->announcer('verlopen', 'behandelaar-1')->announce($this->object(), new TransitionMove('afronden', 'open', 'afgerond'));

		$this->assertFalse($this->dispatched[0]->isAutomatic());
	}//end testAnotherMoveDuringTheAutomaticPassIsNotAutomatic()

	public function testAThrowingListenerIsLoggedAndDoesNotEscape(): void {
		$failure = new RuntimeException('listener broke');
		$logger  = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('COMMITTED'),
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'zaak-1'
				&& $context['register'] === '4'
				&& $context['schema'] === '9'
				&& $context['action'] === 'afronden'
				&& $context['from'] === 'open'
				&& $context['to'] === 'afgerond'
				&& $context['exception'] === $failure)
		);

		$this->announcer(null, 'behandelaar-1', $failure, $logger)->announce($this->object(), new TransitionMove('afronden', 'open', 'afgerond'));

		$this->assertCount(1, $this->dispatched);
	}//end testAThrowingListenerIsLoggedAndDoesNotEscape()

	public function testBootDeclaredVerbsAnswersTheCatalogueVerbsIncludingAppDeclaredOnes(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(static function (Event $event): void {
			if ($event instanceof PermissionsDeclaringEvent) {
				$event->declareVerb('approve', 'dossiq', 'Approve a decision');
			}
		});
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->once())->method('get')->with(IEventDispatcher::class)->willReturn($dispatcher);

		(new AppDeclaredVerbs())->useSource(null);
		$this->assertSame([], (new AppDeclaredVerbs())->names());

		RbacRegistrar::bootDeclaredVerbs($server);
		$names = (new AppDeclaredVerbs())->names();

		$this->assertContains('approve', $names);
		$this->assertContains('read', $names);
	}//end testBootDeclaredVerbsAnswersTheCatalogueVerbsIncludingAppDeclaredOnes()

	public function testBootDeclaredVerbsResolvesNothingUntilTheVerbsAreAskedFor(): void {
		$server = $this->createMock(ContainerInterface::class);
		$server->expects($this->never())->method('get');

		RbacRegistrar::bootDeclaredVerbs($server);
	}//end testBootDeclaredVerbsResolvesNothingUntilTheVerbsAreAskedFor()
}//end class
