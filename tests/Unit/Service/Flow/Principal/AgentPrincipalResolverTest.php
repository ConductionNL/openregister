<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Principal;

use OCA\OpenRegister\Service\Flow\Principal\AgentPrincipalResolver;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The agent principal: an agent id resolves to that user id when the user
 * exists, trimmed, and to nobody otherwise.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Principal\AgentPrincipalResolver::class)]
class AgentPrincipalResolverTest extends TestCase {

	/**
	 * The user manager the resolver asks.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * The resolver under test.
	 *
	 * @var AgentPrincipalResolver
	 */
	private AgentPrincipalResolver $resolver;

	protected function setUp(): void {
		parent::setUp();
		$this->users    = $this->createMock(IUserManager::class);
		$this->resolver = new AgentPrincipalResolver($this->users);
	}

	public function testItResolvesTheAgentType(): void {
		$this->assertSame('agent', $this->resolver->type());
	}

	public function testAnExistingAgentResolvesToItsUserId(): void {
		$this->users->method('userExists')->with('agent-summariser')->willReturn(true);

		$this->assertSame(['agent-summariser'], $this->resolver->resolve('agent-summariser'));
	}

	public function testTheIdIsTrimmedBeforeItIsLookedUp(): void {
		$this->users->expects($this->once())->method('userExists')->with('agent-summariser')->willReturn(true);

		$this->assertSame(['agent-summariser'], $this->resolver->resolve("  agent-summariser\n"));
	}

	public function testAnUnknownAgentResolvesToNobody(): void {
		$this->users->method('userExists')->willReturn(false);

		$this->assertSame([], $this->resolver->resolve('ghost'));
	}

	public function testABlankIdResolvesToNobodyWithoutALookup(): void {
		$this->users->expects($this->never())->method('userExists');

		$this->assertSame([], $this->resolver->resolve(''));
		$this->assertSame([], $this->resolver->resolve('   '));
	}
}
