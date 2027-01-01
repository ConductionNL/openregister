<?php

/**
 * Unit test for WebhookFailures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhookActionRef;
use OCA\OpenRegister\Controller\Support\WebhookFailures;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\WebhookService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The webhooks controller's failure answers and log lines, worded per action.
 */
#[CoversClass(WebhookFailures::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookActionRef::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookFailuresTest extends TestCase {

	/**
	 * A logger that keeps every line it was given.
	 *
	 * @var AbstractLogger It keeps every line in its public `lines`.
	 */
	private AbstractLogger $logger;

	protected function setUp(): void {
		$this->logger = new class extends AbstractLogger {
			/** @var array<int, array{level: string, message: string, context: array<string, mixed>}> */
			public array $lines = [];

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->lines[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
			}
		};
	}//end setUp()

	private function failures(): WebhookFailures {
		$mappers = new WebhooksMappers(
			$this->createMock(WebhookMapperInterface::class),
			$this->createMock(WebhookLogMapperInterface::class),
			$this->createMock(WebhookService::class),
			$this->logger
		);

		return new WebhookFailures(new WebhooksControllerServices($mappers, new TasksPlatform()));
	}//end failures()

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function actions(): array {
		return [
			'show'     => ['show', 'Error retrieving webhook', 'Failed to retrieve webhook'],
			'destroy'  => ['destroy', 'Error deleting webhook', 'Failed to delete webhook'],
			'logs'     => ['logs', 'Error retrieving webhook logs', 'Failed to retrieve webhook logs'],
			'logStats' => ['logStats', 'Error retrieving webhook log statistics', 'Failed to retrieve webhook log statistics'],
		];
	}//end actions()

	#[DataProvider('actions')]
	public function testAFailedActionOnAWebhookIsLoggedWithItsIdAndAnswered500(string $action, string $logLine, string $error): void {
		$response = $this->failures()->failedOn(new WebhookActionRef($action, 42), new Exception('database gone'));

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => $error], $response->getData());
		$this->assertCount(1, $this->logger->lines);
		$line = $this->logger->lines[0];
		$this->assertSame('error', $line['level']);
		$this->assertSame('[WebhooksController] '.$logLine.': database gone', $line['message']);
		$this->assertSame(42, $line['context']['id']);
		$this->assertArrayHasKey('trace', $line['context']);
		$this->assertArrayHasKey('file', $line['context']);
	}

	public function testAFailedListingIsLoggedWithoutAnIdAndWordedPerListing(): void {
		$failures = $this->failures();

		$index = $failures->listingFailed('index', new Exception('timeout'));
		$owned = $failures->listingFailed('ownedIndex', new Exception('timeout'));

		$this->assertSame(500, $index->getStatus());
		$this->assertSame(['error' => 'Failed to list webhooks'], $index->getData());
		$this->assertSame(['error' => 'Failed to list webhooks'], $owned->getData());
		$this->assertSame('[WebhooksController] Error listing webhooks: timeout', $this->logger->lines[0]['message']);
		$this->assertSame('[WebhooksController] Error listing owned webhooks: timeout', $this->logger->lines[1]['message']);
		$this->assertArrayNotHasKey('id', $this->logger->lines[0]['context']);
	}

	public function testAnsweredIsA500WithTheGivenData(): void {
		$response = $this->failures()->answered(['error' => 'Something broke', 'hint' => 'retry']);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Something broke', 'hint' => 'retry'], $response->getData());
	}

	public function testLoggedKeepsTheCallersContextNextToTheSourceLocation(): void {
		$this->failures()->logged('Delivery broke', ['id' => 9]);

		$this->assertSame('error', $this->logger->lines[0]['level']);
		$this->assertSame('Delivery broke', $this->logger->lines[0]['message']);
		$this->assertSame(9, $this->logger->lines[0]['context']['id']);
		$this->assertIsInt($this->logger->lines[0]['context']['line']);
	}

	public function testAChangedWebhookIsLoggedAsInfoNamingIt(): void {
		$webhook = new Webhook();
		$webhook->setId(5);
		$webhook->setName('Zaak gesloten');

		$this->failures()->logChanged('Webhook updated', $webhook);

		$line = $this->logger->lines[0];
		$this->assertSame('info', $line['level']);
		$this->assertSame('Webhook updated', $line['message']);
		$this->assertSame(5, $line['context']['id']);
		$this->assertSame('Zaak gesloten', $line['context']['name']);
	}
}//end class
