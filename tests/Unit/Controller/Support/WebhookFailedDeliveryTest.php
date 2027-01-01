<?php

/**
 * Unit test for WebhookFailedDelivery.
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

use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhookFailedDelivery;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\WebhookService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The 500 answer of a failed delivery, with the newest log entry's error when there is one.
 */
#[CoversClass(WebhookFailedDelivery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookLog::class)]
final class WebhookFailedDeliveryTest extends TestCase {

	/**
	 * The page the mapper was asked for, per call.
	 *
	 * @var array<int, array{webhookId: int, limit: int|null, offset: int|null}>
	 */
	private array $asked = [];

	/**
	 * A failed-delivery answerer whose log mapper holds `$logs` for every webhook.
	 *
	 * @param array<int, WebhookLog> $logs The newest log entries first.
	 *
	 * @return WebhookFailedDelivery
	 */
	private function delivery(array $logs): WebhookFailedDelivery {
		$logMapper = $this->createMock(WebhookLogMapperInterface::class);
		$logMapper->method('findByWebhook')->willReturnCallback(function (int $webhookId, ?ListQuery $page = null) use ($logs): array {
			$this->asked[] = ['webhookId' => $webhookId, 'limit' => $page?->limit, 'offset' => $page?->offset];
			return $logs;
		});

		$mappers = new WebhooksMappers(
			$this->createMock(WebhookMapperInterface::class),
			$logMapper,
			$this->createMock(WebhookService::class),
			$this->createMock(LoggerInterface::class)
		);

		return new WebhookFailedDelivery(new WebhooksControllerServices($mappers, new TasksPlatform()));
	}//end delivery()

	/**
	 * A log entry with the given outcome.
	 *
	 * @param string|null $error      The recorded error message.
	 * @param int|null    $statusCode The receiver's HTTP status.
	 * @param string|null $body       The receiver's response body.
	 *
	 * @return WebhookLog
	 */
	private static function log(?string $error, ?int $statusCode, ?string $body): WebhookLog {
		$log = new WebhookLog();
		$log->setErrorMessage($error);
		$log->setStatusCode($statusCode);
		$log->setResponseBody($body);
		return $log;
	}//end log()

	public function testWithoutALogTheAnswerCarriesTheGivenMessage(): void {
		$response = $this->delivery([])->response(7, 'Webhook delivery failed');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => 'Webhook delivery failed'], $response->getData());
		$this->assertSame([['webhookId' => 7, 'limit' => 1, 'offset' => 0]], $this->asked, 'only the newest log entry is read');
	}

	public function testTheNewestLogsErrorAndReceiverAnswerReplaceTheMessage(): void {
		$response = $this->delivery([self::log('Connection refused', 502, 'Bad gateway')])->response(7, 'Webhook delivery failed');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(
			[
				'success'       => false,
				'message'       => 'Connection refused',
				'error_details' => ['status_code' => 502, 'response_body' => 'Bad gateway'],
			],
			$response->getData()
		);
	}

	public function testALogWithoutAnErrorKeepsTheGivenMessage(): void {
		$response = $this->delivery([self::log(null, 404, null)])->response(3, 'Webhook delivery failed');

		$this->assertSame(
			[
				'success'       => false,
				'message'       => 'Webhook delivery failed',
				'error_details' => ['status_code' => 404, 'response_body' => null],
			],
			$response->getData()
		);
	}

	public function testALogWithoutAStatusCodeAddsNoErrorDetails(): void {
		$response = $this->delivery([self::log('Timed out after 30 seconds', null, null)])->response(3, 'Webhook delivery failed');

		$this->assertSame(['success' => false, 'message' => 'Timed out after 30 seconds'], $response->getData());
	}

	public function testOnlyTheNewestOfSeveralLogsCounts(): void {
		$logs = [self::log('Newest failure', 500, 'oops'), self::log('Older failure', 400, 'bad')];

		$response = $this->delivery($logs)->response(3, 'Webhook delivery failed');

		$this->assertSame('Newest failure', $response->getData()['message']);
		$this->assertSame(500, $response->getData()['error_details']['status_code']);
	}
}//end class
