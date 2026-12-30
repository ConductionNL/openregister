<?php

/**
 * FlowHopEntry: the audit entry a flow hop writes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-oversight/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Service\Flow\FlowHopEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowHopEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRunStep::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditFlowHop::class)]
class FlowHopEntryTest extends TestCase {

	/**
	 * A run and its step, as a hop leaves them.
	 *
	 * @param string|null $runAs       The run's runAs user.
	 * @param string|null $triggeredBy The run's trigger user.
	 *
	 * @return array{0: FlowRun, 1: FlowRunStep}
	 */
	private function hop(?string $runAs, ?string $triggeredBy): array {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setRunAs($runAs);
		$run->setTriggeredBy($triggeredBy);
		$run->setSubjectUuid('subject-1');
		$run->setOrganisation('org-1');

		$step = new FlowRunStep();
		$step->setNodeId('send');
		$step->setNodeType('core.email');
		$step->setSequence(7);

		return [$run, $step];
	}

	public function testTheEntryNamesTheRunNodeAndStep(): void {
		[$run, $step] = $this->hop(runAs: 'anna', triggeredBy: 'bram');

		$entry = (new FlowHopEntry())->entryFor(run: $run, step: $step);

		$this->assertNotNull($entry->flowHop);
		$this->assertSame('run-1', $entry->flowHop->run);
		$this->assertSame('send', $entry->flowHop->node);
		$this->assertSame(7, $entry->flowHop->step);
		$this->assertSame('flow-1', $entry->change->changed['flow']);
		$this->assertSame('org-1', $entry->change->changed['organisation']);
		$this->assertSame('subject-1', $entry->change->changed['subject']);
		$this->assertSame('core.email', $entry->change->changed['nodeType']);
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $entry->uuid);
	}

	public function testTheActorIsTheRunAsUserFirst(): void {
		[$run, $step] = $this->hop(runAs: 'anna', triggeredBy: 'bram');

		$entry = (new FlowHopEntry())->entryFor(run: $run, step: $step);

		$this->assertSame('anna', $entry->actor->user);
	}

	public function testTheActorFallsBackToTheTriggerUserThenSystem(): void {
		[$run, $step] = $this->hop(runAs: null, triggeredBy: 'bram');
		$this->assertSame('bram', (new FlowHopEntry())->entryFor(run: $run, step: $step)->actor->user);

		[$run, $step] = $this->hop(runAs: null, triggeredBy: null);
		$entry        = (new FlowHopEntry())->entryFor(run: $run, step: $step);
		$this->assertSame('system', $entry->actor->user);
		$this->assertSame('System', $entry->actor->userName);
	}

	public function testUnsetFactsAreLeftOut(): void {
		[$run, $step] = $this->hop(runAs: 'anna', triggeredBy: null);
		$run->setOrganisation(null);

		$entry = (new FlowHopEntry())->entryFor(run: $run, step: $step);

		$this->assertArrayNotHasKey('organisation', $entry->change->changed);
	}
}
