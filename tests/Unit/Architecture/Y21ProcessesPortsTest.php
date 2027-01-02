<?php

/**
 * Platform callers reach Processes' node rights and schedule refusals through Kernel ports.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleRefusalReportInterface;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleRefusals;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsListInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ScheduleRefusalsInterface;
use OCA\OpenRegister\Middleware\ScheduleRefusalMiddleware;
use OCA\OpenRegister\Repair\InitializeFlowNodeRights;
use OCA\OpenRegister\Service\ActionRightsCatalogue;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins the two Processes ports, their bindings, and the callers that type against them.
 */
final class Y21ProcessesPortsTest extends TestCase {

	/**
	 * The callers and the port each constructor parameter must name.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: class-string}>
	 */
	public static function callers(): array {
		return [
			'action rights catalogue' => [ActionRightsCatalogue::class, 'nodeRights', FlowNodeRightsListInterface::class],
			'node rights repair step' => [InitializeFlowNodeRights::class, 'nodeRights', FlowNodeRightsListInterface::class],
			'schedule refusal middleware' => [ScheduleRefusalMiddleware::class, 'refusals', ScheduleRefusalsInterface::class],
		];
	}//end callers()

	/**
	 * Each caller's constructor names the Kernel port, not the Processes interface.
	 *
	 * @param class-string $class     The caller.
	 * @param string       $parameter The constructor parameter.
	 * @param class-string $port      The port it must name.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testCallerTypesAgainstThePort(string $class, string $parameter, string $port): void {
		$types = [];
		foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $each) {
			$types[$each->getName()] = $each->getType()->getName();
		}

		$this->assertSame($port, $types[$parameter] ?? null);
	}//end testCallerTypesAgainstThePort()

	/**
	 * The Processes interfaces extend the ports, and the ports are bound to the same classes.
	 *
	 * @return void
	 */
	public function testPortsAreExtendedAndBound(): void {
		$this->assertTrue(is_subclass_of(FlowNodeRightsGuardInterface::class, FlowNodeRightsListInterface::class));
		$this->assertTrue(is_subclass_of(ScheduleRefusalReportInterface::class, ScheduleRefusalsInterface::class));
		$this->assertSame(FlowNodeRightsGuard::class, ProcessesServiceBindings::BINDINGS[FlowNodeRightsListInterface::class] ?? null);
		$this->assertSame(ScheduleRefusals::class, FlowWiring::bindings()[ScheduleRefusalsInterface::class] ?? null);
	}//end testPortsAreExtendedAndBound()
}//end class
