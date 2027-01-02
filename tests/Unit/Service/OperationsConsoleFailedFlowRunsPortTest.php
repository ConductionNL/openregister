<?php

/**
 * Tests for the port the operations console counts failed flow runs through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/operations-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Processes\FailedFlowRunsInterface;
use OCA\OpenRegister\Service\OperationsConsoleFlowRuns;
use OCA\OpenRegister\Service\OperationsConsoleService;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The console reaches the flow run history through a Processes port, not the class.
 */
#[CoversClass(ProcessesServiceBindings::class)]
#[CoversClass(OperationsConsoleFlowRuns::class)]
final class OperationsConsoleFailedFlowRunsPortTest extends TestCase {

	public function testTheFlowRunHistoryImplementsThePortAndProcessesBindsIt(): void {
		$this->assertTrue(is_subclass_of(OperationsConsoleFlowRuns::class, FailedFlowRunsInterface::class));
		$this->assertSame(OperationsConsoleFlowRuns::class, ProcessesServiceBindings::BINDINGS[FailedFlowRunsInterface::class] ?? null);
	}//end testTheFlowRunHistoryImplementsThePortAndProcessesBindsIt()

	public function testTheConsoleTypesItsFlowRunsAgainstThePort(): void {
		$type = null;
		foreach ((new ReflectionClass(OperationsConsoleService::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			if ($parameter->getName() === 'flowRuns') {
				$type = $parameter->getType();
			}
		}

		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(FailedFlowRunsInterface::class, $type->getName());
		$this->assertTrue($type->allowsNull());
	}//end testTheConsoleTypesItsFlowRunsAgainstThePort()
}//end class
