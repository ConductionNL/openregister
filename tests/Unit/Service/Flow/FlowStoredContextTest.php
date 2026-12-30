<?php

/**
 * FlowStoredContext: the context a run row stores after a walk.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowRunGuard;
use OCA\OpenRegister\Service\Flow\FlowRunMode;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowStateHandle;
use OCA\OpenRegister\Service\Flow\FlowStoredContext;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Flow state goes to its own table (except on a dry run), live entries and the
 * consumed signal are dropped, resume slots survive only while the run is live,
 * and copies of a held secret are redacted.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStoredContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStateHandle::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowState::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ObjectAction\SecretCopies::class)]
final class FlowStoredContextTest extends TestCase {

	/**
	 * @var FlowStateMapperInterface&MockObject
	 */
	private $states;

	/**
	 * The class under test.
	 *
	 * @var FlowStoredContext
	 */
	private FlowStoredContext $stored;

	/**
	 * A stored context over a mocked state table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->states = $this->createMock(FlowStateMapperInterface::class);
		$this->stored = new FlowStoredContext(stateMapper: $this->states, logger: $this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * A run of flow f1.
	 *
	 * @return FlowRun
	 */
	private static function flowRun(): FlowRun {
		$run = new FlowRun();
		$run->setFlowId('f1');
		return $run;
	}//end flowRun()

	/**
	 * A written state handle is persisted to its own table and removed from the context, with the live entries and the signal.
	 *
	 * @return void
	 */
	public function testStateIsPersistedAndLiveEntriesAreDropped(): void {
		$handle = new FlowStateHandle(values: []);
		$handle->set(key: 'cursor', value: '7');
		$this->states->expects($this->once())->method('put')->with('f1', ['cursor' => '7']);

		$context = $this->stored->storable(
			run: self::flowRun(),
			result: [
				'status'  => FlowRun::STATUS_COMPLETED,
				'context' => [
					'kept'                                     => 'yes',
					FlowStateHandle::CONTEXT_KEY               => $handle,
					FlowRunGuard::CONTEXT_KEY                  => 'guard',
					FlowNodeResumeState::CONTEXT_KEY           => 'view',
					FlowRunServiceInterface::SIGNAL_CONTEXT_KEY => ['answer' => 'ok'],
				],
			]
		);

		$this->assertSame(['kept' => 'yes'], $context);
	}//end testStateIsPersistedAndLiveEntriesAreDropped()

	/**
	 * A dry run leaves the flow's state as it found it.
	 *
	 * @return void
	 */
	public function testADryRunDoesNotWriteState(): void {
		$handle = new FlowStateHandle(values: []);
		$handle->set(key: 'cursor', value: '7');
		$this->states->expects($this->never())->method('put');

		$context = $this->stored->storable(
			run: self::flowRun(),
			result: [
				'status'  => FlowRun::STATUS_COMPLETED,
				'context' => [FlowRunMode::CONTEXT_KEY => FlowRunMode::DRY_RUN, FlowStateHandle::CONTEXT_KEY => $handle],
			]
		);

		$this->assertSame([FlowRunMode::CONTEXT_KEY => FlowRunMode::DRY_RUN], $context);
	}//end testADryRunDoesNotWriteState()

	/**
	 * Resume slots are kept while the run is live and dropped once it is terminal.
	 *
	 * @return void
	 */
	public function testResumeSlotsAreKeptOnlyWhileLive(): void {
		$slots = ['wait' => ['task' => 'task-1']];

		$live = $this->stored->storable(
			run: self::flowRun(),
			result: ['status' => FlowRun::STATUS_QUEUED, 'context' => [FlowResumeState::CONTEXT_KEY => new FlowResumeState(byNode: $slots)]]
		);
		$done = $this->stored->storable(
			run: self::flowRun(),
			result: ['status' => FlowRun::STATUS_COMPLETED, 'context' => [FlowResumeState::CONTEXT_KEY => new FlowResumeState(byNode: $slots)]]
		);

		$this->assertSame([FlowResumeState::CONTEXT_KEY => $slots], $live);
		$this->assertSame([], $done);
	}//end testResumeSlotsAreKeptOnlyWhileLive()

	/**
	 * A copy of a held secret is redacted, in the context and in the state this run wrote.
	 *
	 * @return void
	 */
	public function testCopiesOfASecretAreRedacted(): void {
		$stored = null;
		$this->states->method('put')->willReturnCallback(
			static function (string $flowId, array $state) use (&$stored): \OCA\OpenRegister\Db\FlowState {
				$stored = $state;
				return new \OCA\OpenRegister\Db\FlowState();
			}
		);
		$handle = new FlowStateHandle(values: []);
		$handle->set(key: 'code', value: '98765');
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '98765']);
		try {
			$context = $this->stored->withSecretRef(secretRef: $ref)->storable(
				run: self::flowRun(),
				result: ['status' => FlowRun::STATUS_COMPLETED, 'context' => ['copied' => '98765', FlowStateHandle::CONTEXT_KEY => $handle]]
			);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertSame(ObjectActionSecrets::REDACTED, $context['copied']);
		$this->assertSame(['code' => ObjectActionSecrets::REDACTED], $stored);
	}//end testCopiesOfASecretAreRedacted()

	/**
	 * Naming a secret reference gives a copy; the original context keeps storing the secret's copies as they are.
	 *
	 * @return void
	 */
	public function testWithSecretRefLeavesTheOriginalUnchanged(): void {
		$ref = (new ObjectActionSecrets())->hold(values: ['pin' => '98765']);
		try {
			$redacting = $this->stored->withSecretRef(secretRef: $ref);
			$result    = ['status' => FlowRun::STATUS_COMPLETED, 'context' => ['copied' => '98765']];
			$plain     = $this->stored->storable(run: self::flowRun(), result: $result);
			$redacted  = $redacting->storable(run: self::flowRun(), result: $result);
		} finally {
			(new ObjectActionSecrets())->release(ref: $ref);
		}

		$this->assertNotSame($this->stored, $redacting);
		$this->assertSame(['copied' => '98765'], $plain);
		$this->assertSame(['copied' => ObjectActionSecrets::REDACTED], $redacted);
	}//end testWithSecretRefLeavesTheOriginalUnchanged()
}//end class
