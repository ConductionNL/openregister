<?php

/**
 * Direct calls of the public Flow service methods no test called by name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowExecution;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunMigration;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationFollowers;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationService;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationTimers;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationValidator;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTrigger;
use OCA\OpenRegister\Service\Flow\FlowTriggerService;
use OCA\OpenRegister\Service\Flow\Nodes\HarvestSourceNode;
use OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\UnlockObjectNode;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNode;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use RuntimeException;

/**
 * FlowTriggerService::trigger (the value-object entry fire() wraps), FlowRunMigrationService::validate
 * and the isAvailableForScope answer of the four nodes whose tests never asked it.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
final class FlowServicesUncalledDirectTest extends TestCase {

	/**
	 * The nodes whose own tests never asked their scope.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function scopedNodes(): array {
		return [
			'harvest source' => [HarvestSourceNode::class],
			'lock object'    => [LockObjectNode::class],
			'unlock object'  => [UnlockObjectNode::class],
			'write file'     => [WriteFileNode::class],
		];
	}//end scopedNodes()

	/**
	 * Each of these nodes is offered in admin and user flows and nowhere else.
	 *
	 * @param class-string $class The node.
	 *
	 * @return void
	 */
	#[DataProvider('scopedNodes')]
	public function testTheNodeIsAvailableToAdminAndUserScopesOnly(string $class): void {
		// The answer reads no state, so the node is asked without its collaborators.
		$node = (new ReflectionClass($class))->newInstanceWithoutConstructor();

		$this->assertTrue($node->isAvailableForScope(IManager::SCOPE_ADMIN), $class.' admin');
		$this->assertTrue($node->isAvailableForScope(IManager::SCOPE_USER), $class.' user');
		$this->assertFalse($node->isAvailableForScope(-1), $class.' an unknown scope');
		$this->assertFalse($node->isAvailableForScope(IManager::SCOPE_ADMIN + IManager::SCOPE_USER + 7), $class.' another number');
	}//end testTheNodeIsAvailableToAdminAndUserScopesOnly()

	/**
	 * A trigger service over a locator answering the given flows.
	 *
	 * @param list<string>            $flowIds The flows wired to every event.
	 * @param FlowRunServiceInterface $runner  The runner.
	 *
	 * @return FlowTriggerService
	 */
	private function triggers(array $flowIds, FlowRunServiceInterface $runner): FlowTriggerService {
		$locator = $this->createMock(FlowLocator::class);
		$locator->method('flowsForEvent')->willReturn($flowIds);

		return new FlowTriggerService(new FlowExecution($locator, $runner, new NullLogger()));
	}//end triggers()

	/**
	 * trigger() queues one run per wired flow with the trigger's subject, event, user and context.
	 *
	 * @return void
	 */
	public function testTriggerQueuesARunPerFlowCarryingTheTrigger(): void {
		$seen = [];
		$runner = $this->createMock(FlowRunServiceInterface::class);
		$runner->method('queueRun')->willReturnCallback(
			function (string $flowId, $options) use (&$seen): FlowRun {
				$seen[] = [$flowId, $options->subject, $options->trigger, $options->user, $options->context];
				$run = new FlowRun();
				$run->setUuid('run-'.$flowId);
				$run->setFlowId($flowId);
				return $run;
			}
		);

		$subject = ['uuid' => 'u1', 'register' => 'dossiq', 'schema' => 'case'];
		$count = $this->triggers(['f1', 'f2'], $runner)->trigger(
			new FlowTrigger(event: 'object.updated', subject: $subject, user: 'alice', context: ['source' => 'api'])
		);

		$this->assertSame(2, $count);
		$this->assertSame(
			[
				['f1', $subject, 'object.updated', 'alice', ['source' => 'api']],
				['f2', $subject, 'object.updated', 'alice', ['source' => 'api']],
			],
			$seen
		);
	}//end testTriggerQueuesARunPerFlowCarryingTheTrigger()

	/**
	 * A trigger nothing is wired to queues nothing and answers zero.
	 *
	 * @return void
	 */
	public function testTriggerWithNoWiredFlowQueuesNothing(): void {
		$runner = $this->createMock(FlowRunServiceInterface::class);
		$runner->expects($this->never())->method('queueRun');

		$this->assertSame(0, $this->triggers([], $runner)->trigger(new FlowTrigger(event: 'object.deleted')));
	}//end testTriggerWithNoWiredFlowQueuesNothing()

	/**
	 * One flow's queue refusal is skipped; the count holds only the runs that exist.
	 *
	 * @return void
	 */
	public function testTriggerCountsOnlyTheRunsThatQueued(): void {
		$runner = $this->createMock(FlowRunServiceInterface::class);
		$runner->method('queueRun')->willReturnCallback(
			function (string $flowId): FlowRun {
				if ($flowId === 'broken') {
					throw new RuntimeException('no published version');
				}

				$run = new FlowRun();
				$run->setUuid('run-'.$flowId);
				$run->setFlowId($flowId);
				return $run;
			}
		);

		$this->assertSame(1, $this->triggers(['broken', 'healthy'], $runner)->trigger(new FlowTrigger(event: 'object.created')));
	}//end testTriggerCountsOnlyTheRunsThatQueued()

	/**
	 * validate() hands the run and migration to the validator and answers its verdict unchanged.
	 *
	 * @return void
	 */
	public function testValidateAnswersTheValidatorsVerdict(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$migration = new FlowRunMigration(runUuid: 'run-1', targetVersion: 3, reason: 'renamed a step', actor: 'anna');
		$verdict = ['ok' => false, 'marking' => ['review' => 1], 'unmapped' => ['review'], 'reason' => 'review is gone'];

		$validator = $this->createMock(FlowRunMigrationValidator::class);
		$validator->expects($this->once())->method('validate')->with($run, $migration)->willReturn($verdict);

		$service = new FlowRunMigrationService(
			$this->createMock(FlowRunMapperInterface::class),
			$validator,
			new FlowRunMigrationFollowers(timers: (new ReflectionClass(FlowRunMigrationTimers::class))->newInstanceWithoutConstructor(), logger: new NullLogger()),
			new NullLogger()
		);

		$this->assertSame($verdict, $service->validate($run, $migration));
	}//end testValidateAnswersTheValidatorsVerdict()
}//end class
