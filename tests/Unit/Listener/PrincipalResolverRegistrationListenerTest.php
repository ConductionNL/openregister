<?php

/**
 * The built-in principal kinds are contributed to the registry, and only on its event.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\PrincipalResolverRegistrationListener;
use OCA\OpenRegister\Service\Flow\Principal\AgentPrincipalResolverInterface;
use OCA\OpenRegister\Service\Flow\Principal\GroupPrincipalResolverInterface;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry;
use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCA\OpenRegister\Service\Flow\Principal\UserPrincipalResolverInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Listener\PrincipalResolverRegistrationListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent::class)]
final class PrincipalResolverRegistrationListenerTest extends TestCase {

	private PrincipalResolverRegistry $registry;

	private PrincipalResolverRegistrationListener $listener;

	protected function setUp(): void {
		$this->registry = new PrincipalResolverRegistry(
			dispatcher: $this->createMock(IEventDispatcher::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$users = $this->createMock(UserPrincipalResolverInterface::class);
		$users->method('type')->willReturn('user');
		$groups = $this->createMock(GroupPrincipalResolverInterface::class);
		$groups->method('type')->willReturn('group');
		$agents = $this->createMock(AgentPrincipalResolverInterface::class);
		$agents->method('type')->willReturn('agent');

		$this->listener = new PrincipalResolverRegistrationListener(users: $users, groups: $groups, agents: $agents);
	}//end setUp()

	/**
	 * The contribution event receives user, group and agent: an agent is a principal kind like the others.
	 *
	 * @return void
	 */
	public function testTheEventReceivesTheThreeBuiltInKinds(): void {
		$this->listener->handle(event: new RegisterPrincipalResolversEvent(registry: $this->registry));

		$this->assertSame(['agent', 'group', 'user'], $this->registry->types());
	}//end testTheEventReceivesTheThreeBuiltInKinds()

	/**
	 * Any other event contributes nothing.
	 *
	 * @return void
	 */
	public function testAnotherEventContributesNothing(): void {
		$this->listener->handle(event: new Event());

		$this->assertSame([], $this->registry->types());
	}//end testAnotherEventContributesNothing()

	/**
	 * A second contribution is refused by the registry, so the built-ins cannot be registered twice silently.
	 *
	 * @return void
	 */
	public function testContributingTwiceIsRefused(): void {
		$event = new RegisterPrincipalResolversEvent(registry: $this->registry);
		$this->listener->handle(event: $event);

		$this->expectException(\UnexpectedValueException::class);
		$this->listener->handle(event: $event);
	}//end testContributingTwiceIsRefused()
}//end class
