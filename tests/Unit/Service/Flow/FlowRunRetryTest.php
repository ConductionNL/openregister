<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

class FlowRunRetryTest extends TestCase {
	use \OCA\OpenRegister\Tests\Unit\Service\Flow\PublishedVersionDouble;

	private FlowRunMapper $mapper;
	private FlowRunService $service;

	protected function setUp(): void {
		$this->mapper = $this->createMock(FlowRunMapper::class);
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->mapper->method('update')->willReturnArgument(0);

		$this->service = new FlowRunService(
			stores: new FlowRunStores(
				mapper: $this->mapper,
				stateMapper: $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class)
			),
			walk: new FlowRunWalkServices(engine: $this->createMock(FlowEngine::class), registry: $this->createMock(FlowNodeRegistry::class)),
			logger: new NullLogger(),
			container: $this->noOrganisationContainer()
		);
	}

	/**
	 * A container that has no OrganisationService — the cron/unit case, where a
	 * queued run is recorded with no organisation rather than a guessed one.
	 */
	private function noOrganisationContainer(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		// Since versioning, queue() refuses a flow with no published version.
		// These fixtures are about what a run DOES, so they say version 1 is
		// live; the refusal itself has its own tests.
		$versions = $this->publishedVersionMapper();
		$pin = $this->pinReturning();
		$container->method('get')->willReturnCallback(
			function (string $id) use ($versions, $pin): object {
				if ($id === \OCA\OpenRegister\Db\FlowVersionMapperInterface::class) {
					return $versions;
				}

				if ($id === \OCA\OpenRegister\Service\Flow\FlowDefinitionPin::class) {
					return $pin;
				}

				throw new \RuntimeException('not available');
			}
		);

		return $container;
	}

	private function terminalRun(): FlowRun {
		$run = new FlowRun();
		$run->setUuid('orig-uuid');
		$run->setFlowId('f1');
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setSubjectUuid('subj-1');
		$run->setSubjectRegister('reg');
		$run->setSubjectSchema('sch');
		$run->setTriggeredBy('alice');
		$run->setContext(['runUuid' => 'orig-uuid', 'k' => 'v']);
		return $run;
	}

	/**
	 * Retry queues a NEW run — same flow, subject and user — and leaves the
	 * original exactly as it ended.
	 *
	 * @spec openspec/specs/flow-tooling/spec.md#scenario-retry-queues-a-fresh-run
	 */
	public function testRetryQueuesAFreshRunAgainstTheSameFlow(): void {
		$source = $this->terminalRun();

		$new = $this->service->retry($source);

		$this->assertNotNull($new);
		$this->assertNotSame('orig-uuid', $new->getUuid());
		$this->assertSame('f1', $new->getFlowId());
		$this->assertSame('subj-1', $new->getSubjectUuid());
		$this->assertSame('alice', $new->getTriggeredBy());
		$this->assertSame(FlowRun::STATUS_QUEUED, $new->getStatus());
		$this->assertSame('retry', $new->getTrigger());

		// The original is untouched — still failed.
		$this->assertSame(FlowRun::STATUS_FAILED, $source->getStatus());
	}

	/**
	 * Retried by someone else, the new run acts as that person, not as the
	 * original trigger: a run-share recipient retrying the owner's run must
	 * not get a run with the owner's rights.
	 *
	 * @return void
	 */
	public function testARetryActsAsWhoeverRetriesIt(): void {
		$new = $this->service->retry(run: $this->terminalRun(), retriedBy: 'carla');

		$this->assertNotNull($new);
		$this->assertSame('carla', $new->getTriggeredBy());
	}

	#[DataProvider('terminalStatuses')]
	public function testEveryTerminalStatusCanBeRetried(string $status): void {
		$run = $this->terminalRun();
		$run->setStatus($status);

		$this->assertNotNull($this->service->retry($run));
	}

	public static function terminalStatuses(): array {
		return [
			'completed' => [FlowRun::STATUS_COMPLETED],
			'stopped' => [FlowRun::STATUS_STOPPED],
			'dead_letter' => [FlowRun::STATUS_DEAD_LETTER],
			'failed' => [FlowRun::STATUS_FAILED],
		];
	}

	/**
	 * @spec openspec/specs/flow-tooling/spec.md#scenario-a-non-terminal-run-cannot-be-retried
	 */
	#[DataProvider('nonTerminalStatuses')]
	public function testANonTerminalRunCannotBeRetried(string $status): void {
		$run = $this->terminalRun();
		$run->setStatus($status);

		// Queued/running are already progressing; suspended resumes, not restarts.
		$this->assertNull($this->service->retry($run));
	}

	public static function nonTerminalStatuses(): array {
		return [
			'queued' => [FlowRun::STATUS_QUEUED],
			'running' => [FlowRun::STATUS_RUNNING],
			'suspended' => [FlowRun::STATUS_SUSPENDED],
		];
	}
}
