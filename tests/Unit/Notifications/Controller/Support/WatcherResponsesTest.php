<?php

/**
 * WatcherResponses: the empty success, refusals and generic failure of the watcher endpoints.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the watcher responses.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Notifications\Controller\Support\WatcherResponses;
use OCP\AppFramework\Http;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the status and body of every answer, and that internals stay out of the 500.
 */
class WatcherResponsesTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	private WatcherResponses $responses;

	protected function setUp(): void {
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->responses = new WatcherResponses(logger: $this->logger);
	}

	public function testNoContentIsAnEmpty204(): void {
		$response = $this->responses->noContent();

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
		$this->assertSame([], $response->getData());
	}

	public function testForbiddenCarriesTheRefusalMessageWithA403(): void {
		$response = $this->responses->forbidden(new NotAuthorizedException('You may not watch this object'));

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['message' => 'You may not watch this object'], $response->getData());
	}

	public function testUnknownUserIsA400(): void {
		$response = $this->responses->unknownUser();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'Unknown user'], $response->getData());
	}

	public function testUnexpectedLogsTheFailureAndAnswersAGeneric500(): void {
		$failure = new RuntimeException('SQLSTATE[42P01]: table oc_watchers missing');

		$this->logger->expects($this->once())
			->method('error')
			->with(
				'[ObjectWatchersController] watch: SQLSTATE[42P01]: table oc_watchers missing',
				$this->callback(static fn (array $context): bool => ($context['exception'] ?? null) === $failure)
			);

		$response = $this->responses->unexpected($failure, 'watch');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Could not complete the watcher request'], $response->getData());
		$this->assertStringNotContainsString('SQLSTATE', json_encode($response->getData()));
	}
}
