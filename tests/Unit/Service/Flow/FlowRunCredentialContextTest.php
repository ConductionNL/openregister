<?php

/**
 * Unit test: a step reads the run's credential identity from the run, never from the stored context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeContext;
use OCA\OpenRegister\Service\Flow\FlowStateBinding;
use OCA\OpenRegister\Service\Flow\FlowStepHistory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * FlowNodeContext::baseFor() and the credential identity (7.5, 7.6).
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final class FlowRunCredentialContextTest extends TestCase {

	/**
	 * The starting context of one run.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return array
	 */
	private function contextOf(FlowRun $run): array {
		$context = new FlowNodeContext(
			history: new FlowStepHistory(),
			state: new FlowStateBinding(stateMapper: $this->createMock(FlowStateMapperInterface::class), logger: $this->createMock(LoggerInterface::class))
		);

		return $context->baseFor(run: $run, resuming: false);
	}//end contextOf()

	/**
	 * 🔴 A context that names a credential identity is overruled by the run's own.
	 *
	 * The context is caller-supplied at queue time; honouring it would let any
	 * caller who can start a flow choose whose credential its steps use.
	 *
	 * @return void
	 */
	public function testTheRunsIdentityWinsOverTheContext(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setRunAs('bram');
		$run->setCredentialIdentity('anja');
		$run->setContext([FlowCredentialIdentity::CONTEXT_KEY => 'mallory', 'runAs' => 'mallory']);

		$context = $this->contextOf(run: $run);

		$this->assertSame('anja', $context[FlowCredentialIdentity::CONTEXT_KEY]);
		$this->assertSame('bram', $context['runAs']);
	}//end testTheRunsIdentityWinsOverTheContext()

	/**
	 * A run queued before the column existed uses its acting user.
	 *
	 * @return void
	 */
	public function testAnOlderRunFallsBackToItsActingUser(): void {
		$run = new FlowRun();
		$run->setUuid('run-2');
		$run->setRunAs('bram');
		$run->setContext([FlowCredentialIdentity::CONTEXT_KEY => 'mallory']);

		$this->assertSame('bram', $this->contextOf(run: $run)[FlowCredentialIdentity::CONTEXT_KEY]);
	}//end testAnOlderRunFallsBackToItsActingUser()
}//end class
