<?php

/**
 * SipTransportSteps: the check before a transfer and the logging of a failed one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Service\Edepot\Transport\SipTransportSteps;
use OCA\OpenRegister\Service\Edepot\Transport\TransportResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A transfer needs a valid config and an existing SIP file; a failure is logged and reported.
 *
 * @spec exclude Pins the shared transport steps; the transport golden tests cover the scenarios.
 */
#[CoversClass(SipTransportSteps::class)]
#[UsesClass(TransportResult::class)]
final class SipTransportStepsTest extends TestCase {

	/**
	 * A transport that uses the trait, with a config check that records what it was given.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return object
	 */
	private function transport(LoggerInterface $logger): object {
		return new class ($logger) {
			use SipTransportSteps;

			/** @var array<int, array<string, mixed>> */
			public array $validated = [];

			public function __construct(private readonly LoggerInterface $logger) {
			}

			public function validateConfig(array $config): void {
				$this->validated[] = $config;
				if (isset($config['host']) === false) {
					throw new RuntimeException('host is required');
				}
			}

			public function send(string $sipFilePath, array $config): void {
				$this->assertSendable($sipFilePath, $config);
			}

			public function fail(\Throwable $cause, string $message): TransportResult {
				return $this->failedTransfer($cause, $message);
			}

			public function failTest(\Throwable $cause, string $message): bool {
				return $this->failedConnectionTest($cause, $message);
			}
		};
	}//end transport()

	public function testAValidConfigAndAnExistingFileMayBeSent(): void {
		$transport = $this->transport($this->createStub(LoggerInterface::class));

		$transport->send(__FILE__, ['host' => 'depot.example']);

		$this->assertSame([['host' => 'depot.example']], $transport->validated);
	}//end testAValidConfigAndAnExistingFileMayBeSent()

	public function testAnIncompleteConfigIsRefusedBeforeTheFileIsLookedAt(): void {
		$transport = $this->transport($this->createStub(LoggerInterface::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('host is required');

		$transport->send('/nonexistent/package.zip', []);
	}//end testAnIncompleteConfigIsRefusedBeforeTheFileIsLookedAt()

	public function testAMissingSipFileIsRefusedByName(): void {
		$transport = $this->transport($this->createStub(LoggerInterface::class));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('SIP file not found: /nonexistent/package.zip');

		$transport->send('/nonexistent/package.zip', ['host' => 'depot.example']);
	}//end testAMissingSipFileIsRefusedByName()

	public function testAFailedTransferIsLoggedAsAnErrorAndReportedWithItsCause(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Transfer failed', ['error' => 'connection reset']);

		$result = $this->transport($logger)->fail(new RuntimeException('connection reset'), 'Transfer failed');

		$this->assertFalse($result->isSuccess());
		$this->assertSame('connection reset', $result->getErrorMessage());
	}//end testAFailedTransferIsLoggedAsAnErrorAndReportedWithItsCause()

	public function testAFailedConnectionTestIsLoggedAsAWarningAndAnswersFalse(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Connection test failed', ['error' => 'timeout']);
		$logger->expects($this->never())->method('error');

		$this->assertFalse($this->transport($logger)->failTest(new RuntimeException('timeout'), 'Connection test failed'));
	}//end testAFailedConnectionTestIsLoggedAsAWarningAndAnswersFalse()
}//end class
