<?php

/**
 * The lifecycle preconditions, and the refusals they produce.
 *
 * 🔴 A GUARD THAT RETURNS QUIETLY IS NOT A GUARD. Every test here asserts the
 * refusal is THROWN and carries a machine-readable reason, because the two
 * refusals a client must tell apart — "this version is published, make a
 * draft" and "this flow has no published version, publish one" — want opposite
 * actions from the author, and a single human sentence leaves the editor
 * guessing which button to offer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowLifecycleGuard;
use OCA\OpenRegister\Service\Flow\FlowLifecycleRefused;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class FlowLifecycleGuardTest extends TestCase {

	/**
	 * A guard whose preflight reports the given dead ends.
	 *
	 * @param array $deadEnds Step ids the preflight reports as dead ends.
	 *
	 * @return FlowLifecycleGuard The guard.
	 */
	private function guard(array $deadEnds = []): FlowLifecycleGuard {
		// The preflight is a double, deliberately. Whether a given graph HAS a
		// dead end is FlowNodePreflight's question and has its own tests; what
		// this suite asserts is that the guard turns that verdict into a
		// refusal instead of a logged shrug.
		$preflight = $this->createMock(FlowNodePreflight::class);
		$preflight->method('inspect')->willReturn([
			'warnings' => array_map(
				static fn (string $step): array => [
					'reason' => FlowNodePreflight::REASON_DEAD_END,
					'step' => $step,
				],
				$deadEnds
			),
		]);

		return new FlowLifecycleGuard($preflight, new NullLogger());
	}//end guard()

	/**
	 * Assert a refusal carrying an exact reason.
	 *
	 * @param string   $reason The expected REASON_* value.
	 * @param callable $act    The call that must refuse.
	 *
	 * @return void
	 */
	private function assertRefusedWith(string $reason, callable $act): void {
		try {
			$act();
		} catch (FlowLifecycleRefused $refusal) {
			$this->assertSame($reason, $refusal->getReason());
			return;
		}

		$this->fail('Expected a FlowLifecycleRefused with reason "' . $reason . '", but nothing was thrown.');
	}//end assertRefusedWith()

	/**
	 * 🔴 A PUBLISHED VERSION IS IMMUTABLE. Silently applying the edit, or
	 * turning it into a new version behind the author's back, are both worse
	 * than refusing: the first changes a live process without anybody
	 * deciding to, the second publishes work nobody reviewed.
	 *
	 * @return void
	 */
	public function testEditingAPublishedFlowIsRefused(): void {
		$this->assertRefusedWith(
			FlowLifecycleRefused::REASON_IMMUTABLE,
			fn () => $this->guard()->refuseEditUnlessDraft('f', FlowVersion::STATUS_PUBLISHED)
		);
	}//end testEditingAPublishedFlowIsRefused()

	/**
	 * A deprecated version is immutable on the same terms.
	 *
	 * @return void
	 */
	public function testEditingADeprecatedFlowIsRefused(): void {
		$this->assertRefusedWith(
			FlowLifecycleRefused::REASON_IMMUTABLE,
			fn () => $this->guard()->refuseEditUnlessDraft('f', FlowVersion::STATUS_DEPRECATED)
		);
	}//end testEditingADeprecatedFlowIsRefused()

	/**
	 * A draft is what an author is supposed to be editing.
	 *
	 * @return void
	 */
	public function testEditingADraftIsAllowed(): void {
		$refusedFor = null;
		try {
			$this->guard()->refuseEditUnlessDraft('f', FlowVersion::STATUS_DRAFT);
		} catch (FlowLifecycleRefused $refusal) {
			$refusedFor = $refusal->getReason();
		}

		$this->assertNull($refusedFor, 'A draft must stay editable; the guard refused it.');
	}//end testEditingADraftIsAllowed()

	/**
	 * A flow with no lifecycle recorded at all is a pre-versioning flow being
	 * saved during the upgrade window. Refusing those would make the upgrade
	 * itself lock every author out of every flow.
	 *
	 * @return void
	 */
	public function testAFlowWithNoLifecycleYetIsNotRefused(): void {
		$refusedFor = null;
		try {
			$this->guard()->refuseEditUnlessDraft('f', null);
		} catch (FlowLifecycleRefused $refusal) {
			$refusedFor = $refusal->getReason();
		}

		$this->assertNull($refusedFor, 'A flow with no lifecycle yet must not be refused; the guard refused it.');
	}//end testAFlowWithNoLifecycleYetIsNotRefused()

	/**
	 * Only a draft may be published.
	 *
	 * @return void
	 */
	public function testPublishingSomethingAlreadyPublishedIsRefused(): void {
		$this->assertRefusedWith(
			FlowLifecycleRefused::REASON_NOT_A_DRAFT,
			fn () => $this->guard()->refusePublishUnlessDraft('f', FlowVersion::STATUS_PUBLISHED)
		);
	}//end testPublishingSomethingAlreadyPublishedIsRefused()

	/**
	 * Only a published version may be deprecated — and "nothing is published"
	 * is reported as such rather than as a success that did nothing.
	 *
	 * @return void
	 */
	public function testDeprecatingWhenNothingIsPublishedIsRefused(): void {
		$this->assertRefusedWith(
			FlowLifecycleRefused::REASON_NOT_PUBLISHED,
			fn () => $this->guard()->refuseDeprecateUnlessPublished('f', null)
		);
	}//end testDeprecatingWhenNothingIsPublishedIsRefused()

	/**
	 * 🔴 THE PREFLIGHT JUDGES THE GRAPH BEING PUBLISHED. A node a token cannot
	 * leave would make a run stop there and still be reported as completed —
	 * the quietest possible failure, and the reason publishing checks at all.
	 *
	 * @return void
	 */
	public function testPublishingAGraphWithADeadEndIsRefused(): void {
		$graph = [
			'nodes' => [
				['id' => 'start', 'type' => 'test.wait'],
				['id' => 'orphan', 'type' => 'test.wait'],
			],
			'edges' => [['from' => 'start', 'to' => 'orphan']],
		];

		$this->assertRefusedWith(
			FlowLifecycleRefused::REASON_DEAD_END,
			fn () => $this->guard(deadEnds: ['orphan'])->refusePublishOnDeadEnd('f', $graph)
		);
	}//end testPublishingAGraphWithADeadEndIsRefused()

	/**
	 * A guard whose preflight reports the given blocking findings.
	 *
	 * @param array $blocking The blocking findings.
	 *
	 * @return FlowLifecycleGuard The guard.
	 */
	private function guardBlocking(array $blocking): FlowLifecycleGuard {
		$preflight = $this->createMock(FlowNodePreflight::class);
		$preflight->method('inspect')->willReturn(['blocking' => $blocking, 'warnings' => []]);

		return new FlowLifecycleGuard($preflight, new NullLogger());
	}//end guardBlocking()

	/**
	 * A step the preflight refuses (an unknown `tableRef`) blocks publishing,
	 * and the refusal names the step, so the flow cannot go live and only
	 * fail mid-run (stored-decision-tables 1.5, decided 30 Nov 2026: at publish).
	 *
	 * @return void
	 */
	public function testPublishingAGraphWithABlockingStepIsRefused(): void {
		$graph = ['nodes' => [['id' => 'decide', 'type' => 'openregister.decision-table', 'config' => ['tableRef' => 'nope']]], 'edges' => []];

		try {
			$this->guardBlocking([['step' => 'decide', 'reason' => FlowNodePreflight::REASON_CONFIG_REJECTED]])
				->refusePublishOnBlockingFindings('f', $graph);
			$this->fail('expected a refusal');
		} catch (FlowLifecycleRefused $refusal) {
			$this->assertSame(FlowLifecycleRefused::REASON_BLOCKING_FINDINGS, $refusal->getReason());
			$this->assertStringContainsString('decide (node-config-rejected)', $refusal->getMessage());
		}
	}//end testPublishingAGraphWithABlockingStepIsRefused()

	/**
	 * A graph without blocking findings publishes; warnings alone do not refuse.
	 *
	 * @return void
	 */
	public function testPublishingAGraphWithoutBlockingStepsIsAllowed(): void {
		$this->guardBlocking([])->refusePublishOnBlockingFindings('f', ['nodes' => [], 'edges' => []]);
		$this->guard(deadEnds: ['orphan'])->refusePublishOnBlockingFindings('f', ['nodes' => [], 'edges' => []]);
		$this->addToAssertionCount(1);
	}//end testPublishingAGraphWithoutBlockingStepsIsAllowed()

	/**
	 * The refusal names the flow, so a log line is actionable without a
	 * debugger.
	 *
	 * @return void
	 */
	public function testTheRefusalNamesTheFlowAndItsState(): void {
		try {
			$this->guard()->refuseEditUnlessDraft('flow-42', FlowVersion::STATUS_PUBLISHED);
			$this->fail('expected a refusal');
		} catch (FlowLifecycleRefused $refusal) {
			$this->assertSame('flow-42', $refusal->getFlowId());
			$this->assertSame(FlowVersion::STATUS_PUBLISHED, $refusal->getState());
			$this->assertStringContainsString('flow-42', $refusal->getMessage());
		}
	}//end testTheRefusalNamesTheFlowAndItsState()
}//end class
