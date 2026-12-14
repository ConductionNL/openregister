<?php

/**
 * Direct tests for OpenConnectorHttpProvider::failed, ConfiguredSourceUpstream::list and
 * WriteBackTaskResolver::resolve, three public methods no unit test called by name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\ObjectSource\ConfiguredSourceUpstream;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCA\OpenRegister\Service\Task\WriteBack\WriteBackTaskResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SourceFailureAndTaskResolveDirectTest extends TestCase {

	/**
	 * @param array<string, mixed> $flags The flags.
	 *
	 * @return array<int, bool>
	 */
	private function bits(array $flags): array {
		return [$flags['appInstalled'], $flags['configured'], $flags['answered'], $flags['refused']];
	}

	public function testEachCauseSaysWhichPartOfTheRouteFailed(): void {
		$down = OpenConnectorHttpProvider::failed('src', ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN);
		$this->assertSame('src', $down['key']);
		$this->assertNull($down['record']);
		$this->assertSame([false, true, false, false], $this->bits($down));

		$this->assertSame(
			[true, false, false, false],
			$this->bits(OpenConnectorHttpProvider::failed('src', ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING))
		);
		$this->assertSame(
			[true, true, true, true],
			$this->bits(OpenConnectorHttpProvider::failed('src', ProviderUnavailableException::CAUSE_PROVIDER_AUTH)),
			'a refusal is an answer, not an outage'
		);
		$this->assertSame(
			[true, true, false, false],
			$this->bits(OpenConnectorHttpProvider::failed('src', ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN))
		);
	}

	public function testAConfiguredSourceListsNothingItself(): void {
		$upstream = new ConfiguredSourceUpstream('7');

		$this->assertSame([], $upstream->list(new ObjectRef(register: 'r', schema: 's', id: 'x'), ['q' => 'a']));
		$this->assertSame('openconnector-http:7', $upstream->getId());
	}

	public function testATaskIsResolvedByItsUuid(): void {
		$task   = new Task();
		$mapper = $this->createMock(TaskMapper::class);
		$mapper->expects($this->once())->method('findByUuid')->with('t-1')->willReturn($task);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame($task, (new WriteBackTaskResolver($mapper, $logger))->resolve('t-1', 'ines'));
	}

	public function testAMissingTaskIsLoggedAsARefusalAndRethrown(): void {
		$missing = new DoesNotExistException('gone');
		$mapper  = $this->createMock(TaskMapper::class);
		$mapper->method('findByUuid')->willThrowException($missing);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[TaskVtodoWriteBackGate] Refused: The calendar entry names a task that does not exist.',
			['task' => 't-9', 'actor' => null]
		);

		try {
			(new WriteBackTaskResolver($mapper, $logger))->resolve('t-9', null);
			$this->fail('expected the missing task to be rethrown');
		} catch (DoesNotExistException $caught) {
			$this->assertSame($missing, $caught);
		}
	}
}
