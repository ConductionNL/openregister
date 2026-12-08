<?php

/**
 * The Processes seed ports are bound in the Processes map to the classes that implement them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Processes\FlowDefinitionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowRunSeedInterface;
use OCA\OpenRegister\Service\Flow\FlowDefinitions;
use OCA\OpenRegister\Service\Flow\FlowRunSeeds;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
final class ProcessSeedPortsBindingTest extends TestCase {

	/**
	 * Each seed port resolves to its implementation.
	 *
	 * @return void
	 */
	public function testEverySeedPortIsBoundToItsImplementation(): void {
		$expected = [
			FlowDefinitionsInterface::class => FlowDefinitions::class,
			FlowRunSeedInterface::class     => FlowRunSeeds::class,
		];

		$this->assertSame($expected, array_intersect_key(ProcessesServiceBindings::BINDINGS, $expected));
	}//end testEverySeedPortIsBoundToItsImplementation()
}//end class
