<?php

/**
 * The Processes seed ports are bound in the Processes map to the classes that implement them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Processes\CasePlanSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\DeclaredStateWritesInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowDefinitionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowRunSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\OperationsRunsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\PartyLinkSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\TaskSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\TrustedObjectReadInterface;
use OCA\OpenRegister\Service\Case\CasePlanSeeds;
use OCA\OpenRegister\Service\Decision\ReviewPolicyResolver;
use OCA\OpenRegister\Service\Flow\FlowDefinitions;
use OCA\OpenRegister\Service\Flow\FlowRunSeeds;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\OperationsRuns;
use OCA\OpenRegister\Service\Party\PartyLinkSeeds;
use OCA\OpenRegister\Service\Party\PartyService;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCA\OpenRegister\Service\Task\TaskSeeds;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class ProcessSeedPortsBindingTest extends TestCase {

	/**
	 * Each seed port resolves to its implementation; declared state to the shared lifecycle context.
	 *
	 * @return void
	 */
	public function testEverySeedPortIsBoundToItsImplementation(): void {
		$expected = [
			TaskSeedInterface::class            => TaskSeeds::class,
			CasePlanSeedInterface::class        => CasePlanSeeds::class,
			FlowDefinitionsInterface::class     => FlowDefinitions::class,
			FlowRunSeedInterface::class         => FlowRunSeeds::class,
			PartyLinkSeedInterface::class       => PartyLinkSeeds::class,
			DeclaredStateWritesInterface::class => LifecycleActionContext::class,
			OperationsRunsInterface::class      => OperationsRuns::class,
			ReviewPolicySettingsInterface::class => ReviewPolicyResolver::class,
			TrustedObjectReadInterface::class   => PartyService::class,
		];

		$this->assertSame($expected, array_intersect_key(ProcessesServiceBindings::bindings(), $expected));
	}//end testEverySeedPortIsBoundToItsImplementation()

	/**
	 * A declared-state mark set through the port is the one the lifecycle guard reads.
	 *
	 * @return void
	 */
	public function testDeclaredStateThroughThePortIsTheContextsOwn(): void {
		$context = new LifecycleActionContext();
		$port    = $context;
		$this->assertInstanceOf(DeclaredStateWritesInterface::class, $port);

		$port->enterDeclaredState(uuid: 'obj-1');
		$this->assertTrue($context->writesDeclaredState(uuid: 'obj-1'));
		$port->leaveDeclaredState(uuid: 'obj-1');
		$this->assertFalse($context->writesDeclaredState(uuid: 'obj-1'));
	}//end testDeclaredStateThroughThePortIsTheContextsOwn()
}//end class
