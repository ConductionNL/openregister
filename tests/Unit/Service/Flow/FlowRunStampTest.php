<?php

/**
 * Unit tests for FlowRunStamp.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunStamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The stamp carries the attribution and pinned version onto the run row.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunStamp::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
class FlowRunStampTest extends TestCase {

	/**
	 * The user is read from the attribution.
	 *
	 * @return void
	 */
	public function testTheUserComesFromTheAttribution(): void {
		$stamp = new FlowRunStamp(attribution: ['user' => 'bob'], version: 2);

		$this->assertSame(expected: 'bob', actual: $stamp->user());
	}

	/**
	 * An attribution without a user gives no user.
	 *
	 * @return void
	 */
	public function testAnAttributionWithoutAUserHasNoUser(): void {
		$stamp = new FlowRunStamp(attribution: ['organisation' => 'org-1'], version: null);

		$this->assertNull(actual: $stamp->user());
	}

	/**
	 * The row carries the attribution, the pinned version and the credential identity.
	 *
	 * @return void
	 */
	public function testTheRowCarriesTheAttributionVersionAndCredentialIdentity(): void {
		$stamp = new FlowRunStamp(attribution: ['user' => 'bob', 'organisation' => 'org-1'], version: 7);

		$run = $stamp->row(credentialIdentity: 'alice')->build(flowId: 'flow-1', options: new FlowRunQueueOptions());

		$this->assertSame(expected: 'flow-1', actual: $run->getFlowId());
		$this->assertSame(expected: 'bob', actual: $run->getRunAs());
		$this->assertSame(expected: 'org-1', actual: $run->getOrganisation());
		$this->assertSame(expected: 7, actual: $run->getFlowVersion());
		$this->assertSame(expected: 'alice', actual: $run->getCredentialIdentity());
	}

	/**
	 * A stamp without a version pins none.
	 *
	 * @return void
	 */
	public function testARowWithoutAVersionPinsNone(): void {
		$stamp = new FlowRunStamp(attribution: ['user' => 'bob', 'organisation' => 'org-1'], version: null);

		$run = $stamp->row(credentialIdentity: null)->build(flowId: 'flow-2', options: new FlowRunQueueOptions());

		$this->assertNull(actual: $run->getFlowVersion());
	}
}//end class
