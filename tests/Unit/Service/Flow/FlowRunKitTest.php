<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCallerConfig;
use OCA\OpenRegister\Service\Flow\FlowRunGraph;
use OCA\OpenRegister\Service\Flow\FlowRunKit;
use OCA\OpenRegister\Service\Flow\FlowRunSignalInbox;
use OCA\OpenRegister\Service\Flow\FlowWalkAttempt;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunKitTest extends TestCase {
	private function kit(): FlowRunKit {
		return new FlowRunKit(
			stores: new FlowRunStores(mapper: $this->createMock(FlowRunMapperInterface::class), stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			walk: new FlowRunWalkServices(engine: $this->createMock(FlowEngine::class), registry: $this->createMock(FlowNodeRegistryInterface::class)),
			logger: $this->createMock(LoggerInterface::class),
			container: $this->createMock(ContainerInterface::class)
		);
	}

	public function testTheRecordsAndStartPartsAreMadeOnce(): void {
		$kit = $this->kit();

		$this->assertSame($kit->records(), $kit->records());
		$this->assertSame($kit->startParts(), $kit->startParts());
	}

	public function testTheOtherPartsAreBuilt(): void {
		$kit = $this->kit();

		$this->assertInstanceOf(FlowRunGraph::class, $kit->graph());
		$this->assertInstanceOf(FlowNodeCallerConfig::class, $kit->callerConfig());
		$this->assertInstanceOf(FlowRunSignalInbox::class, $kit->signals());
		$this->assertInstanceOf(FlowWalkAttempt::class, $kit->walkAttempt());
	}

	public function testSeedItemsAreNormalisedAsFlowItemsDoes(): void {
		foreach (['not a list', [], [1], [[[1]], [2], 'skipped']] as $seed) {
			$this->assertSame(FlowItems::normalise(value: $seed), FlowRunKit::seedItems(value: $seed));
		}
	}
}
