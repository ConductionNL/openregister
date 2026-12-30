<?php

/**
 * The run row a queued dispatch writes, field by field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunRow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
final class FlowRunRowTest extends TestCase {

	/**
	 * Every field the dispatch names lands on the row, queued and pinned.
	 *
	 * @return void
	 */
	public function testTheRowCarriesTheDispatchTheAttributionAndThePin(): void {
		$run = (new FlowRunRow(attribution: ['user' => 'alice', 'organisation' => 'org-1', 'declaredBy' => 'bob'], version: 3))->build(flowId: 'flow-1', options: new FlowRunQueueOptions(subject: ['uuid' => 'obj-1', 'register' => 'reg', 'schema' => 'sch'], trigger: 'object.created', context: ['nodeId' => 'n1']));

		$this->assertSame(1, preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $run->getUuid()));
		$this->assertSame('flow-1', $run->getFlowId());
		$this->assertSame(FlowRun::STATUS_QUEUED, $run->getStatus());
		$this->assertSame('object.created', $run->getTrigger());
		$this->assertSame(['nodeId' => 'n1'], $run->getContext());
		$this->assertSame([], $run->getLog());
		$this->assertSame('obj-1', $run->getSubjectUuid());
		$this->assertSame('reg', $run->getSubjectRegister());
		$this->assertSame('sch', $run->getSubjectSchema());
		$this->assertSame('alice', $run->getTriggeredBy());
		$this->assertSame('alice', $run->getRunAs());
		$this->assertSame('org-1', $run->getOrganisation());
		$this->assertSame(3, $run->getFlowVersion());
		$this->assertNotNull($run->getCreated());
		$this->assertNotNull($run->getUpdated());
	}//end testTheRowCarriesTheDispatchTheAttributionAndThePin()

	/**
	 * A dispatch without a subject, an organisation or a pin leaves those fields empty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-a-queued-run-records-the-organisation-it-belongs-to
	 */
	public function testAnAbsentSubjectOrganisationAndPinStayNull(): void {
		$run = (new FlowRunRow(attribution: ['user' => 'carol', 'organisation' => null], version: null))->build(flowId: 'flow-2', options: new FlowRunQueueOptions(subject: [], trigger: 'manual', context: []));

		$this->assertNull($run->getSubjectUuid());
		$this->assertNull($run->getSubjectRegister());
		$this->assertNull($run->getSubjectSchema());
		$this->assertSame('carol', $run->getRunAs());
		$this->assertNull($run->getOrganisation());
		$this->assertNull($run->getFlowVersion());
		$this->assertSame([], $run->getContext());
	}//end testAnAbsentSubjectOrganisationAndPinStayNull()

	/**
	 * A waited sub-flow run is written running, so the flow worker never takes it beside its caller.
	 *
	 * @return void
	 */
	public function testARunItsCallerHoldsIsWrittenRunning(): void {
		$row = new FlowRunRow(attribution: ['user' => 'alice', 'organisation' => null], version: null);

		$held = $row->build(flowId: 'child', options: new FlowRunQueueOptions(trigger: 'sub-flow', context: [FlowRunQueueOptions::HELD_BY_CALLER => true]));
		$queued = $row->build(flowId: 'child', options: new FlowRunQueueOptions(trigger: 'sub-flow', context: [FlowRunQueueOptions::HELD_BY_CALLER => false]));

		$this->assertSame(\OCA\OpenRegister\Db\FlowRun::STATUS_RUNNING, $held->getStatus());
		$this->assertSame(\OCA\OpenRegister\Db\FlowRun::STATUS_QUEUED, $queued->getStatus(), 'a fire-and-forget child is queued for the worker');
	}

	/**
	 * Two rows never share a uuid.
	 *
	 * @return void
	 */
	public function testEachRowGetsItsOwnUuid(): void {
		$row = new FlowRunRow(attribution: ['user' => 'u', 'organisation' => null], version: null);
		$a = $row->build(flowId: 'f', options: new FlowRunQueueOptions(subject: [], trigger: 'manual', context: []));
		$b = $row->build(flowId: 'f', options: new FlowRunQueueOptions(subject: [], trigger: 'manual', context: []));

		$this->assertNotSame($a->getUuid(), $b->getUuid());
	}//end testEachRowGetsItsOwnUuid()
	/**
	 * The run records whose credentials it resolves as, apart from who triggered it (7.3, 7.4).
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 *
	 * @return void
	 */
	public function testTheRunRecordsItsCredentialIdentity(): void {
		$options = new FlowRunQueueOptions(subject: [], trigger: 'manual', context: ['credentialIdentity' => 'mallory']);

		$runner = (new FlowRunRow(attribution: ['user' => 'bram', 'organisation' => 'org-1'], version: 1))->build(flowId: 'flow-1', options: $options);
		$this->assertSame('bram', $runner->getCredentialIdentity(), 'runner mode: the acting user, never a context value');
		$this->assertSame('bram', $runner->getTriggeredBy(), 'runner mode: one identity in both roles');

		$lent = (new FlowRunRow(attribution: ['user' => 'bram', 'organisation' => 'org-1'], version: 1, credentialIdentity: 'anja'))->build(flowId: 'flow-1', options: $options);
		$this->assertSame('anja', $lent->getCredentialIdentity());
		$this->assertSame('bram', $lent->getTriggeredBy(), 'who triggered it stays recorded apart');
		$this->assertSame('bram', $lent->getRunAs());
	}//end testTheRunRecordsItsCredentialIdentity()

	/**
	 * A sub-flow run names the run that called it; any other run has no parent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-sub-flow-run-names-the-run-that-called-it-req-fesr-021
	 */
	public function testASubFlowRunNamesItsParentRun(): void {
		$row = new FlowRunRow(attribution: ['user' => 'u', 'organisation' => null], version: null);

		$child = $row->build(flowId: 'child', options: new FlowRunQueueOptions(subject: [], trigger: 'sub-flow', context: ['runUuid' => 'parent-1']));
		$manual = $row->build(flowId: 'f', options: new FlowRunQueueOptions(subject: [], trigger: 'manual', context: ['runUuid' => 'stale']));

		$this->assertSame('parent-1', $child->getParentRunUuid());
		$this->assertNull($manual->getParentRunUuid());
	}//end testASubFlowRunNamesItsParentRun()
}//end class
