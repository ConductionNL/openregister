<?php

/**
 * AppHost scheduling: action to flow node tests.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Scheduling;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleActionNodes;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleCadence;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleCall;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Covers the closed action to flow node map.
 */
#[CoversClass(\OCA\OpenRegister\AppHost\Scheduling\ScheduleActionNodes::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Scheduling\ScheduleCadence::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Scheduling\ScheduleCall::class)]
class ScheduleActionNodesTest extends TestCase {
	/**
	 * The flow node of a schedule with this action and these arguments.
	 *
	 * @param string $action The action type.
	 * @param array<string, mixed> $arguments The arguments.
	 *
	 * @return array<string, mixed>|null The node.
	 */
	private function nodeOf(string $action, array $arguments): ?array {
		return (new ScheduleActionNodes())->flowNode(
			new ScheduleDescriptor('s', new ScheduleCadence(null, '0 6 * * *'), new ScheduleCall($action, $arguments))
		);
	}

	public function testSynchronizationCompilesToItsFlowNodeFromWhatBuildiqEmits(): void {
		$this->assertSame(
			['type' => 'openconnector.synchronization-run', 'config' => ['synchronization' => 'sync-1']],
			$this->nodeOf('openconnector:synchronization', ['synchronizationId' => 'sync-1'])
		);
	}

	public function testAFlowCompilesToTheSubFlowNodeFromWhatBuildiqEmits(): void {
		$this->assertSame(
			['type' => 'openregister.sub-flow', 'config' => ['flowId' => 'flow-1']],
			$this->nodeOf('openregister:flow', ['flowId' => 'flow-1'])
		);
	}

	public function testAFlowWithoutItsIdHasNoNode(): void {
		$this->assertNull($this->nodeOf('openregister:flow', ['synchronizationId' => 'sync-1']));
	}

	public function testAnActionOffTheMapHasNoNode(): void {
		$this->assertNull($this->nodeOf('OCA\\Evil\\Backdoor', ['synchronizationId' => 'x']));
	}

	#[DataProvider('missingArguments')]
	public function testAMissingArgumentHasNoNode(array $arguments): void {
		$this->assertNull($this->nodeOf('openconnector:synchronization', $arguments));
	}

	/**
	 * Argument bags that name no synchronization.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function missingArguments(): array {
		return [
			'absent' => [[]],
			'blank' => [['synchronizationId' => '  ']],
			'not a string' => [['synchronizationId' => ['x']]],
			'the old name' => [['synchronization' => 'sync-1']],
		];
	}
}
