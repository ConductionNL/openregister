<?php

/**
 * Tests for ReportFailureResponses: the status and body of each report failure.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-9
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Search\Controller\Support\ReportFailureResponses;
use OCA\OpenRegister\Search\Controller\Support\ReportRenderRequest;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for ReportFailureResponses.
 */
class ReportFailureResponsesTest extends TestCase {

	private LoggerInterface&MockObject $logger;
	private ReportFailureResponses $failures;

	protected function setUp(): void {
		parent::setUp();
		$this->logger   = $this->createMock(LoggerInterface::class);
		$this->failures = new ReportFailureResponses(logger: $this->logger);
	}

	public function testAMissingDashboardIsNotFoundAndNamesIt(): void {
		$response = $this->failures->loadFailureResponse(identifier: 'd-1', error: new DoesNotExistException('gone'));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Dashboard not found', 'identifier' => 'd-1'], $response->getData());
	}

	public function testAnyOtherLoadFailureIsLoggedAndAnsweredGenerically(): void {
		$this->logger->expects($this->once())->method('error');

		$response = $this->failures->loadFailureResponse(identifier: 'd-1', error: new RuntimeException('/var/secret.sql'));

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to load dashboard'], $response->getData());
	}

	public function testARenderFailureAnswersByItsKind(): void {
		$request = new ReportRenderRequest(identifier: 'd-1', format: 'docx');

		$invalid = $this->failures->renderFailureResponse(request: $request, error: new InvalidArgumentException('bad format'));
		$this->assertSame(422, $invalid->getStatus());
		$this->assertSame(['error' => 'bad format'], $invalid->getData());

		$office = $this->failures->renderFailureResponse(request: $request, error: new OfficeServerRequiredException());
		$this->assertSame(OfficeServerRequiredException::HTTP_STATUS, $office->getStatus());

		$this->logger->expects($this->once())->method('error');
		$other = $this->failures->renderFailureResponse(request: $request, error: new RuntimeException('boom'));
		$this->assertSame(500, $other->getStatus());
		$this->assertStringNotContainsString('boom', (string)json_encode($other->getData()));
	}
}
