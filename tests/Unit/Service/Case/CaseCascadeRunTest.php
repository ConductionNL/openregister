<?php

/**
 * Direct tests for CaseCascadeRun::consumeEvent() and CaseSentryOccasion::fromPass().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Case\CaseCascadeRun;
use OCA\OpenRegister\Service\Case\CasePassState;
use OCA\OpenRegister\Service\Case\CasePlanRead;
use OCA\OpenRegister\Service\Case\CasePlanTree;
use OCA\OpenRegister\Service\Case\CaseSentryOccasion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Case\CaseCascadeRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Case\CaseSentryOccasion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePassState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanTree::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CaseCascadeRunTest extends TestCase {

	/**
	 * Consuming the event clears event and payload, and leaves the rest of the run alone.
	 *
	 * @return void
	 */
	public function testConsumeEventClearsOnlyTheEvent(): void {
		$run = new CaseCascadeRun('obj-1', 'besluit.genomen', ['besluit' => 'toegekend'], 'alice');
		$run->passes      = 2;
		$run->transitions = 3;

		$run->consumeEvent();

		$this->assertNull($run->event);
		$this->assertSame([], $run->payload);
		$this->assertSame('obj-1', $run->objectUuid);
		$this->assertSame('alice', $run->actor);
		$this->assertSame(2, $run->passes);
		$this->assertSame(3, $run->transitions);
	}

	/**
	 * A pass state taken before the event was consumed carries it; one taken after does not.
	 *
	 * @return void
	 */
	public function testOccasionFromPassTakesTreeObjectEventAndPayload(): void {
		$tree = new CasePlanTree([]);
		$run  = new CaseCascadeRun('obj-1', 'besluit.genomen', ['besluit' => 'toegekend'], null);

		$before = CaseSentryOccasion::fromPass(new CasePassState(new CasePlanRead($tree, ['status' => 'open']), $run));
		$run->consumeEvent();
		$after = CaseSentryOccasion::fromPass(new CasePassState(new CasePlanRead($tree, ['status' => 'dicht']), $run));

		$this->assertSame($tree, $before->tree);
		$this->assertSame(['status' => 'open'], $before->object);
		$this->assertSame('besluit.genomen', $before->event);
		$this->assertSame(['besluit' => 'toegekend'], $before->payload);
		$this->assertSame(['status' => 'dicht'], $after->object);
		$this->assertNull($after->event);
		$this->assertSame([], $after->payload);
	}
}
