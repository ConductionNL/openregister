<?php

/**
 * The object handoff port is bound to the handoff engine; the agent contract carries what the agents controller writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\AgentInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectHandoffInterface;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Service\Handoff\HandoffService;
use OCA\OpenRegister\Service\Handoff\HandoffServiceInterface;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Integrations owns the handoff engine and binds the Kernel port in its own wiring.
 */
final class ObjectHandoffAndAgentPortsTest extends TestCase {

	public function testTheHandoffServiceIsTheObjectHandoff(): void {
		$methods = get_class_methods(ObjectHandoffInterface::class);
		sort($methods);
		$this->assertSame(['execute', 'handoff'], $methods);
		$this->assertTrue(is_subclass_of(HandoffServiceInterface::class, ObjectHandoffInterface::class));
		$this->assertTrue(is_subclass_of(HandoffService::class, ObjectHandoffInterface::class));
		$this->assertSame(HandoffService::class, IntegrationWiring::bindings()[ObjectHandoffInterface::class]);
		$this->assertSame(HandoffService::class, IntegrationWiring::bindings()[HandoffServiceInterface::class]);
	}

	public function testTheExecuteSignatureIsUnchanged(): void {
		$names = array_map(
			static fn ($parameter) => $parameter->getName(),
			(new ReflectionMethod(HandoffServiceInterface::class, 'execute'))->getParameters()
		);

		$this->assertSame(['register', 'schema', 'id', 'handoffId', 'deferred', 'correlationId'], $names);
	}

	public function testTheAgentHydratesThroughItsContract(): void {
		$agent = new Agent();
		$this->assertInstanceOf(AgentInterface::class, $agent);
		$this->assertTrue(method_exists(AgentInterface::class, 'hydrate'));

		$hydrated = $agent->hydrate(['name' => 'Helper']);
		$hydrated->setOrganisation('org-1');
		$hydrated->setOwner('alice');

		$this->assertSame($agent, $hydrated);
		$this->assertSame('Helper', $hydrated->getName());
		$this->assertSame('org-1', $hydrated->getOrganisation());
		$this->assertSame('alice', $hydrated->getOwner());
	}
}//end class
