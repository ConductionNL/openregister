<?php

/**
 * RunFlowOperationFlows carries the flow mapper and the run service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\WorkflowEngine
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\WorkflowEngine;

use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\WorkflowEngine\RunFlowOperationFlows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * RunFlowOperationFlows carries the flow mapper and the run service.
 */
#[CoversClass(RunFlowOperationFlows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class RunFlowOperationFlowsTest extends TestCase {
	public function testCarriesMapperAndRunner(): void {
		$flows  = $this->createMock(FlowMapperInterface::class);
		$runner = $this->createMock(FlowRunServiceInterface::class);

		$bundle = new RunFlowOperationFlows(flows: $flows, runner: $runner);

		self::assertSame($flows, $bundle->flows);
		self::assertSame($runner, $bundle->runner);
	}
}
