<?php

/**
 * ScheduledReportFailures answers each scheduled-report failure with the status it owes, and logs only the unexpected.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Notifications\Controller\Support\ScheduledReportFailures;
use OCA\OpenRegister\Service\Connection\ConnectionReportForbiddenException;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ScheduledReportFailures::class)]
#[UsesClass(ConnectionReportForbiddenException::class)]
class ScheduledReportFailuresTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	private function failures(): ScheduledReportFailures {
		$this->logger = $this->createMock(LoggerInterface::class);

		return new ScheduledReportFailures($this->logger);
	}

	public function testABadCreateIs422WithItsMessageAndAnythingElseIsALoggedGeneric500(): void {
		$failures = $this->failures();
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('Error creating scheduled report: disk full'));

		$bad = $failures->ofCreate(new InvalidArgumentException('cron is not valid'));
		$broken = $failures->ofCreate(new Exception('disk full'));

		$this->assertSame(422, $bad->getStatus());
		$this->assertSame(['error' => 'cron is not valid'], $bad->getData());
		$this->assertSame(500, $broken->getStatus());
		$this->assertSame(['error' => 'Failed to create scheduled report'], $broken->getData(), 'the internal message is not leaked');
	}

	public function testAnUpdateAnswersForbiddenMissingInvalidOrALoggedGeneric500(): void {
		$failures = $this->failures();
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('Error updating scheduled report: boom'), $this->callback(static fn (array $c): bool => $c['id'] === 7));

		$this->assertSame(403, $failures->ofUpdate(new ConnectionReportForbiddenException(), 7)->getStatus());
		$this->assertSame(404, $failures->ofUpdate(new DoesNotExistException('x'), 7)->getStatus());
		$this->assertSame(404, $failures->ofUpdate(new RuntimeException('x'), 7)->getStatus());
		$this->assertSame(422, $failures->ofUpdate(new InvalidArgumentException('bad'), 7)->getStatus());
		$this->assertSame(500, $failures->ofUpdate(new Exception('boom'), 7)->getStatus());
	}

	public function testADeleteAnswersMissingOrALoggedGeneric500(): void {
		$failures = $this->failures();
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('Error deleting scheduled report: boom'));

		$this->assertSame(404, $failures->ofDelete(new DoesNotExistException('x'), 3)->getStatus());
		$this->assertSame(['error' => 'Failed to delete scheduled report'], $failures->ofDelete(new Exception('boom'), 3)->getData());
	}

	public function testAccessAnswersMissingAndRethrowsEverythingElse(): void {
		$failures = $this->failures();

		$this->assertSame(['error' => 'Scheduled report not found'], $failures->ofAccess(new DoesNotExistException('x'))->getData());

		$this->expectExceptionMessage('db down');

		$failures->ofAccess(new Exception('db down'));
	}

	public function testTheConnectionReportRefusalIs403WithTheExceptionsOwnWording(): void {
		$response = $this->failures()->connectionReportForbidden();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame((new ConnectionReportForbiddenException())->getMessage(), $response->getData()['error']);
	}
}
