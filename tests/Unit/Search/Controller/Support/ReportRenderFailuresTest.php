<?php

/**
 * ReportRenderFailures: the answers a report load or render failure gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Search\Controller\Support\ReportRenderFailures;
use OCA\OpenRegister\Search\Controller\Support\ReportRenderRequest;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Search\Controller\Support\ReportRenderFailures
 * @uses   \OCA\OpenRegister\Search\Controller\Support\ReportRenderRequest
 * @uses   \OCA\OpenRegister\Exception\OfficeServerRequiredException
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ReportRenderFailuresTest extends TestCase {

	/**
	 * A dashboard that does not exist is a 404 naming it, and nothing is logged.
	 *
	 * @return void
	 */
	public function testAMissingDashboardIsNotFound(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = (new ReportRenderFailures(logger: $logger))->loadFailure(identifier: 'sales', error: new DoesNotExistException('gone'));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Dashboard not found', 'identifier' => 'sales'], $response->getData());
	}//end testAMissingDashboardIsNotFound()

	/**
	 * Any other load failure is logged with its detail and answered with a generic 500.
	 *
	 * @return void
	 */
	public function testAnotherLoadFailureIsLoggedAndGeneric(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[ReportsController] Failed to load dashboard', ['identifier' => 'sales', 'error' => 'SQL near x']);

		$response = (new ReportRenderFailures(logger: $logger))->loadFailure(identifier: 'sales', error: new RuntimeException('SQL near x'));

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to load dashboard'], $response->getData(), 'the internal detail is not returned');
	}//end testAnotherLoadFailureIsLoggedAndGeneric()

	/**
	 * A validation error goes back to the caller verbatim as a 422, unlogged.
	 *
	 * @return void
	 */
	public function testAValidationErrorIsReturnedVerbatim(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = (new ReportRenderFailures(logger: $logger))->renderFailure(
			request: new ReportRenderRequest(identifier: 'sales', format: 'pdf'),
			error: new InvalidArgumentException('Unknown format "xls"')
		);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'Unknown format "xls"'], $response->getData());
	}//end testAValidationErrorIsReturnedVerbatim()

	/**
	 * A render that needs an office server answers with that refusal's own status and body.
	 *
	 * @return void
	 */
	public function testAMissingOfficeServerKeepsItsOwnAnswer(): void {
		$error    = new OfficeServerRequiredException();
		$response = (new ReportRenderFailures(logger: $this->createMock(LoggerInterface::class)))->renderFailure(
			request: new ReportRenderRequest(identifier: 'sales', format: 'docx'),
			error: $error
		);

		$this->assertSame(OfficeServerRequiredException::HTTP_STATUS, $response->getStatus());
		$this->assertSame($error->toResponseData(), $response->getData());
	}//end testAMissingOfficeServerKeepsItsOwnAnswer()

	/**
	 * Any other render failure is logged with the identifier and format and answered with a generic 500.
	 *
	 * @return void
	 */
	public function testAnotherRenderFailureIsLoggedAndGeneric(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[ReportsController] Render failed', ['identifier' => 'sales', 'format' => 'pdf', 'error' => 'disk full']);

		$response = (new ReportRenderFailures(logger: $logger))->renderFailure(
			request: new ReportRenderRequest(identifier: 'sales', format: 'pdf'),
			error: new RuntimeException('disk full')
		);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Render failed; see server logs for details'], $response->getData());
	}//end testAnotherRenderFailureIsLoggedAndGeneric()
}//end class
