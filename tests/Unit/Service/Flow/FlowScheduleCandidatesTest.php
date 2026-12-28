<?php

/**
 * FlowScheduleCandidates: the scheduler's view of the flows with a schedule trigger.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowTriggerMapperInterface;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use OCA\OpenRegister\Service\Flow\FlowScheduleCandidates;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class FlowScheduleCandidatesTest extends TestCase {

	/**
	 * The flow store.
	 *
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface&MockObject $mapper;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(FlowMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function candidates(): FlowScheduleCandidates {
		return new FlowScheduleCandidates(
			new FlowLocatorStores(
				$this->mapper,
				$this->createMock(FlowTriggerMapperInterface::class),
				$this->createMock(FlowVersionMapperInterface::class)
			),
			$this->logger
		);
	}

	private function flow(string $uuid, ?string $owner, bool $enabled = true, ?array $nodes = null): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setEnabled($enabled);
		$flow->setOwner($owner);
		$flow->setTrigger('schedule');
		$flow->setCron('0 6 * * *');
		if ($nodes !== null) {
			$flow->setNodes($nodes);
		}

		return $flow;
	}

	public function testTheTimezoneComesFromTheFirstScheduleNodeThatNamesOne(): void {
		$nodes = [
			['type' => 'openregister.trigger-schedule', 'config' => []],
			['type' => 'openregister.note', 'config' => ['timezone' => 'Asia/Tokyo']],
			['type' => 'openregister.trigger-schedule', 'config' => ['timezone' => ' Europe/Amsterdam ']],
		];
		$this->mapper->method('findScheduled')->willReturn([$this->flow('f1', 'alice', true, $nodes)]);

		$list = $this->candidates()->list();

		$this->assertCount(1, $list);
		$this->assertSame('Europe/Amsterdam', $list[0]['timezone']);
		$this->assertSame('f1', $list[0]['id']);
		$this->assertSame('0 6 * * *', $list[0]['cron']);
	}

	public function testAFlowThatCannotDispatchIsSkippedWithAWarning(): void {
		$this->mapper->method('findScheduled')->willReturn([
			$this->flow('off', 'alice', false),
			$this->flow('orphan', null),
			$this->flow('ok', 'bob'),
		]);
		$this->logger->expects($this->exactly(2))->method('warning');

		$list = $this->candidates()->list();

		$this->assertSame(['ok'], array_column($list, 'id'));
	}

	public function testAStoreThatCannotListGivesNoCandidates(): void {
		$this->mapper->method('findScheduled')->willThrowException(new RuntimeException('table missing'));
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame([], $this->candidates()->list());
	}

	public function testNodeConfigThatIsNotAnArrayGivesNoTimezone(): void {
		$nodes = ['not a node', ['type' => 'openregister.trigger-schedule', 'config' => 'broken']];
		$this->mapper->method('findScheduled')->willReturn([$this->flow('f2', 'alice', true, $nodes)]);

		$this->assertSame('', $this->candidates()->list()[0]['timezone']);
	}
}
