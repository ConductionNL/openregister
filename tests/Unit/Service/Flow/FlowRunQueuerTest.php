<?php

/**
 * FlowRunQueuer, FlowRunAdmission, FlowRunConsentGate and FlowQueuedRow: queueing a flow run.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Service\Flow\FlowQueuedRow;
use OCA\OpenRegister\Service\Flow\FlowRunAdmission;
use OCA\OpenRegister\Service\Flow\FlowRunConsentGate;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunQueuer;
use OCA\OpenRegister\Service\Flow\FlowRunStamp;
use OCA\OpenRegister\Service\Flow\FlowUnattributed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An attributed caller gets a queued run of the pinned version; an
 * unattributed one is refused before any row exists, and the refusal is
 * recorded on the flow; a flow that cannot be read still gets its row.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunQueuer::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunAdmission::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunConsentGate::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowQueuedRow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStamp::class)]
final class FlowRunQueuerTest extends TestCase {
	use PublishedVersionDouble;

	/**
	 * The rows inserted.
	 *
	 * @var FlowRun[]
	 */
	private array $inserted = [];

	/**
	 * The flow the mapper serves.
	 *
	 * @var Flow
	 */
	private Flow $flow;

	/**
	 * The warnings logged.
	 *
	 * @var string[]
	 */
	private array $warnings = [];

	/**
	 * The container a service would be built with: version pin, flow mapper.
	 *
	 * @return ContainerInterface
	 */
	private function container(): ContainerInterface {
		$this->flow = new Flow();
		$this->flow->setUuid('f1');
		$this->flow->setEnabled(true);
		$flows = $this->createMock(FlowMapper::class);
		$flows->method('findByUuid')->willReturn($this->flow);
		$flows->method('update')->willReturnArgument(0);
		$versions  = $this->publishedVersionMapper();
		$pin       = $this->pinReturning();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($versions, $pin, $flows): object {
				$known = [
					\OCA\OpenRegister\Db\FlowVersionMapperInterface::class => $versions,
					\OCA\OpenRegister\Service\Flow\FlowDefinitionPin::class => $pin,
					\OCA\OpenRegister\Db\FlowMapperInterface::class         => $flows,
					'OCA\OpenRegister\Db\FlowMapper'                        => $flows,
				];
				if (isset($known[$id]) === true) {
					return $known[$id];
				}

				throw new RuntimeException('not available: ' . $id);
			}
		);

		return $container;
	}//end container()

	/**
	 * A logger that keeps its warnings.
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);
		return $logger;
	}//end logger()

	/**
	 * A queuer whose run mapper keeps what it inserts.
	 *
	 * @return FlowRunQueuer
	 */
	private function queuer(): FlowRunQueuer {
		$runs = $this->createMock(FlowRunMapper::class);
		$runs->method('insert')->willReturnCallback(
			function (FlowRun $run): FlowRun {
				$this->inserted[] = $run;
				return $run;
			}
		);

		return new FlowRunQueuer(runs: $runs, container: $this->container(), logger: $this->logger());
	}//end queuer()

	/**
	 * A named caller gets one queued run, acting as them.
	 *
	 * @return void
	 */
	public function testAnAttributedCallerIsQueued(): void {
		$options = new FlowRunQueueOptions(subject: ['uuid' => 'o1'], trigger: 'manual', context: [], user: 'alice');
		$run     = $this->queuer()->queue(flowId: 'f1', options: $options);

		$this->assertCount(1, $this->inserted);
		$this->assertSame($run, $this->inserted[0]);
		$this->assertSame(FlowRun::STATUS_QUEUED, $run->getStatus());
		$this->assertSame('alice', $run->getRunAs());
		$this->assertSame('f1', $run->getFlowId());
	}//end testAnAttributedCallerIsQueued()

	/**
	 * A schedule naming nobody is refused before a row exists, and the flow is disabled.
	 *
	 * @return void
	 */
	public function testAnUnattributedScheduleIsRefusedAndRecorded(): void {
		$queuer = $this->queuer();
		try {
			$queuer->queue(flowId: 'f1', options: new FlowRunQueueOptions(subject: [], trigger: 'schedule', context: [], user: null));
			$this->fail('An unattributed run was queued.');
		} catch (FlowUnattributed $refused) {
			$this->assertSame('f1', $refused->getFlowId());
		}

		$this->assertSame([], $this->inserted);
		$this->assertSame(Flow::STATUS_ERROR, $this->flow->getStatus());
		$this->assertFalse((bool)$this->flow->getEnabled());
		$this->assertContains('[FlowRunService] Refused to queue an unattributed run', $this->warnings);
	}//end testAnUnattributedScheduleIsRefusedAndRecorded()

	/**
	 * The admission hands back the attribution of a named caller.
	 *
	 * @return void
	 */
	public function testTheAdmissionNamesTheCaller(): void {
		$admission = new FlowRunAdmission(container: $this->container(), logger: $this->logger());

		$attribution = $admission->admit(flowId: 'f1', options: new FlowRunQueueOptions(subject: [], trigger: 'manual', context: [], user: 'alice'));

		$this->assertSame('alice', $attribution['user']);
	}//end testTheAdmissionNamesTheCaller()

	/**
	 * Without park instructions the run is handed back as it was.
	 *
	 * @return void
	 */
	public function testNoParkLeavesTheRun(): void {
		$gate = new FlowRunConsentGate(runs: $this->createMock(FlowRunMapper::class), container: $this->container(), logger: $this->logger());
		$run  = new FlowRun();

		$this->assertSame($run, $gate->parkIfAwaiting(run: $run, park: null));
	}//end testNoParkLeavesTheRun()

	/**
	 * A flow that cannot be read still gets its row, acting as the caller.
	 *
	 * @return void
	 */
	public function testAnUnreadableFlowStillGetsItsRow(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('gone'));

		$stamp = new FlowRunStamp(attribution: ['user' => 'bob', 'declaredBy' => null, 'organisation' => 'org-1'], version: null);
		$run   = (new FlowQueuedRow(container: $container, stamp: $stamp))->build(
			flowId: 'f9',
			options: new FlowRunQueueOptions(subject: [], trigger: 'manual', context: [], user: 'bob')
		);

		$this->assertSame('f9', $run->getFlowId());
		$this->assertSame('bob', $run->getRunAs());
	}//end testAnUnreadableFlowStillGetsItsRow()
}//end class
