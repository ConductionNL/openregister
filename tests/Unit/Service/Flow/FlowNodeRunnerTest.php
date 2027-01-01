<?php

/**
 * Unit tests for FlowNodeRunner: a direct-invoke run whose node is not in the pinned graph fails.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRunner;
use OCA\OpenRegister\Service\Flow\FlowRunKit;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * A pinned run names a node by id; a node that is not in the pinned graph fails the run without invoking anything.
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */
#[CoversClass(FlowNodeRunner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCallerConfig::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunKit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunPass::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunRowWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStores::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunWalkServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowWriteOutcomes::class)]
final class FlowNodeRunnerTest extends TestCase {

	/**
	 * A node id that the pinned graph does not have fails the run and names the node.
	 *
	 * @return void
	 */
	public function testANodeOutsideThePinnedGraphFailsTheRun(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->method('update')->willReturnArgument(0);
		$registry = $this->createMock(FlowNodeRegistryInterface::class);
		$registry->expects($this->never())->method($this->anything());

		$walk = new FlowRunWalkServices(engine: $this->createMock(FlowEngine::class), registry: $registry);
		$kit  = new FlowRunKit(
			stores: new FlowRunStores(mapper: $mapper, stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			walk: $walk,
			logger: $this->createMock(LoggerInterface::class),
			container: $this->createMock(ContainerInterface::class)
		);

		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_QUEUED);
		$run->setContext([FlowRunServiceInterface::NODE_ID_CONTEXT_KEY => 'ghost']);

		$result = (new FlowNodeRunner(kit: $kit, walk: $walk, logger: $this->createMock(LoggerInterface::class)))->run(
			pinned: new FlowRunPass(run: $run, flow: ['nodes' => [['id' => 'real', 'type' => 'noop']]], subject: new stdClass()),
			config: []
		);

		$this->assertSame(FlowRun::STATUS_FAILED, $result->getStatus());
		$this->assertStringContainsString('"ghost"', json_encode($result->jsonSerialize()));
	}//end testANodeOutsideThePinnedGraphFailsTheRun()
}//end class
