<?php

/**
 * FlowRunWiringTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuard;
use OCA\OpenRegister\Service\Flow\FlowRunWiring;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The services a flow run needs are registered by name, so a container that cannot build one fails loudly.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowRunWiringTest extends TestCase {

	/** @var array<string, callable> */
	private array $factories = [];

	protected function setUp(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(function (string $name, callable $factory): void {
			$this->factories[$name] = $factory;
		});
		(new FlowRunWiring())->register(context: $context);
	}

	public function testTheFourRunServicesAreRegisteredInOrder(): void {
		$this->assertSame(
			[FlowRunAuthorization::class, FlowRunnableGuard::class, FlowRunContext::class, FlowStepDispatcher::class],
			array_keys($this->factories)
		);
	}

	public function testTheRunAuthorizationIsBuiltWithTheFlowAccess(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(FlowAccess::class)->willReturn($this->createMock(FlowAccess::class));
		$this->assertInstanceOf(FlowRunAuthorization::class, ($this->factories[FlowRunAuthorization::class])($container));
	}

	public function testEachRunGetsAFreshContext(): void {
		$factory = $this->factories[FlowRunContext::class];
		$this->assertInstanceOf(FlowRunContext::class, $factory());
		$this->assertNotSame($factory(), $factory());
	}
}
