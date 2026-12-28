<?php

/**
 * The helpers split out of DataSubjectRequestController and ChatStreamController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ChatStreamController;
use OCA\OpenRegister\Controller\DataSubjectRequestController;
use OCA\OpenRegister\Kernel\Contracts\AgentMapperInterface;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Drives the private helpers directly; the routes have their own tests.
 */
class SplitUnitsU08fTest extends TestCase {

	/**
	 * An updated envelope answers 200 with it; a miss answers 404.
	 *
	 * @return void
	 */
	public function testAnUpdatedEnvelopeOrNotFound(): void {
		$method = new ReflectionMethod(DataSubjectRequestController::class, 'updatedOrNotFound');

		$updated = $method->invoke(null, ['object' => 'uuid-1', 'restricted' => true]);
		$this->assertSame(Http::STATUS_OK, $updated->getStatus());
		$this->assertSame(['object' => 'uuid-1', 'restricted' => true], $updated->getData());

		$missing = $method->invoke(null, null);
		$this->assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());
		$this->assertSame(['error' => 'Object not found, not authorised, or immutable'], $missing->getData());
	}//end testAnUpdatedEnvelopeOrNotFound()

	/**
	 * The first agent the user may access wins; none accessible gives ''.
	 *
	 * @return void
	 */
	public function testTheFirstAccessibleAgentWins(): void {
		$private = $this->agent('agent-private');
		$shared  = $this->agent('agent-shared');
		$later   = $this->agent('agent-later');
		$mapper  = $this->createMock(AgentMapperInterface::class);
		$mapper->method('canUserAccessAgent')->willReturnCallback(fn (Agent $agent): bool => $agent !== $private);

		$this->assertSame('agent-shared', $this->firstAccessibleAgent($mapper, [$private, $shared, $later]));
		$this->assertSame('', $this->firstAccessibleAgent($mapper, [$private]));
		$this->assertSame('', $this->firstAccessibleAgent($mapper, []));
	}//end testTheFirstAccessibleAgentWins()

	/**
	 * Run firstAccessibleAgent on a controller that only has an agent mapper.
	 *
	 * @param AgentMapperInterface $mapper The agent mapper.
	 * @param array<int, Agent>    $agents The agents, in order.
	 *
	 * @return string
	 */
	private function firstAccessibleAgent(AgentMapperInterface $mapper, array $agents): string {
		$class      = new ReflectionClass(ChatStreamController::class);
		$controller = $class->newInstanceWithoutConstructor();
		$class->getProperty('agentMapper')->setValue($controller, $mapper);

		return (new ReflectionMethod(ChatStreamController::class, 'firstAccessibleAgent'))->invoke($controller, $agents, 'alice');
	}//end firstAccessibleAgent()

	/**
	 * An agent with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Agent
	 */
	private function agent(string $uuid): Agent {
		$agent = new Agent();
		$agent->setUuid($uuid);

		return $agent;
	}//end agent()
}//end class
