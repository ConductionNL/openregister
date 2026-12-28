<?php

/**
 * Unit tests for ExampleSetRunQueue: the job list, set lock and clock of an example-set run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminRuntime;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetLock;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunQueue;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The queue keeps the job list, lock and clock it was given, and the runtime carries it.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
#[CoversClass(ExampleSetRunQueue::class)]
#[CoversClass(ExampleSetAdminRuntime::class)]
final class ExampleSetRunQueueTest extends TestCase {

	/**
	 * Each collaborator is the one given, not a copy, and the runtime hands the same queue back.
	 *
	 * @return void
	 */
	public function testTheQueueKeepsItsCollaboratorsAndTheRuntimeCarriesIt(): void {
		$jobs = $this->createMock(IJobList::class);
		$lock = $this->createMock(ExampleSetLock::class);
		$time = $this->createMock(ITimeFactory::class);

		$queue   = new ExampleSetRunQueue(jobs: $jobs, lock: $lock, time: $time);
		$runtime = new ExampleSetAdminRuntime(
			appConfig: $this->createMock(IAppConfig::class),
			queue: $queue,
			crypto: $this->createMock(ICrypto::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame($jobs, $queue->jobs);
		$this->assertSame($lock, $queue->lock);
		$this->assertSame($time, $queue->time);
		$this->assertSame($queue, $runtime->queue);
	}//end testTheQueueKeepsItsCollaboratorsAndTheRuntimeCarriesIt()
}//end class
