<?php

/**
 * Unit test for WebhookRetries and WebhookRedelivery.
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
use OCA\OpenRegister\Controller\Support\WebhookAccess;
use OCA\OpenRegister\Controller\Support\WebhookOwnership;
use OCA\OpenRegister\Controller\Support\WebhookRedelivery;
use OCA\OpenRegister\Controller\Support\WebhookRetries;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\OwnedWebhookView;
use OCA\OpenRegister\Service\Webhook\OwnedWebhookValidator;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Retrying a failed webhook delivery: who may, which logs can be retried, and what is sent again.
 */
#[CoversClass(WebhookRetries::class)]
#[CoversClass(WebhookRedelivery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookLog::class)]
final class WebhookRetriesTest extends TestCase {

	/**
	 * The deliveries handed to the webhook service.
	 *
	 * @var array<int, WebhookDelivery>
	 */
	private array $delivered = [];

	/**
	 * Retries for a caller.
	 *
	 * @param array{uid?: string|null, admin?: bool, right?: bool|null} $caller   Who calls.
	 * @param WebhookLog|\Exception                                     $log      What the log mapper's find() answers or throws.
	 * @param Webhook                                                   $webhook  The webhook the log belongs to.
	 * @param bool                                                      $delivers Whether delivering succeeds.
	 *
	 * @return WebhookRetries
	 */
	private function retries(array $caller, WebhookLog|\Exception $log, Webhook $webhook, bool $delivers=true): WebhookRetries {
		$uid  = ($caller['uid'] ?? null);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(($caller['admin'] ?? false));

		$ownership = null;
		if (($caller['right'] ?? null) !== null) {
			$view = $this->createMock(OwnedWebhookView::class);
			$view->method('holdsTheRight')->willReturn($caller['right']);
			$ownership = new WebhookOwnership($view, $this->createMock(OwnedWebhookValidator::class));
		}

		$logMapper = $this->createMock(WebhookLogMapperInterface::class);
		if ($log instanceof \Exception) {
			$logMapper->method('find')->willThrowException($log);
		} else {
			$logMapper->method('find')->willReturn($log);
		}

		$logMapper->method('findByWebhook')->willReturn([]);
		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->method('find')->willReturn($webhook);
		$service = $this->createMock(WebhookService::class);
		$service->method('deliverWebhook')->willReturnCallback(function (WebhookDelivery $delivery) use ($delivers): bool {
			$this->delivered[] = $delivery;
			return $delivers;
		});

		$mappers  = new WebhooksMappers($mapper, $logMapper, $service, $this->createMock(LoggerInterface::class));
		$services = new WebhooksControllerServices($mappers, new TasksPlatform($session, $groups), null, $ownership);

		return new WebhookRetries(new WebhookAccess($services), $services);
	}//end retries()

	private static function webhook(string $owner): Webhook {
		$webhook = new Webhook();
		$webhook->setId(4);
		$webhook->setOwner($owner);
		return $webhook;
	}//end webhook()

	private static function failedLog(?string $requestBody, ?string $payload=null, int $attempt=1): WebhookLog {
		$log = new WebhookLog();
		$log->setWebhook(4);
		$log->setSuccess(false);
		$log->setEventClass('OCA\\OpenRegister\\Event\\ObjectCreatedEvent');
		$log->setRequestBody($requestBody);
		$log->setPayload($payload);
		$log->setAttempt($attempt);
		return $log;
	}//end failedLog()

	private function assertAnswer(int $status, array $data, JSONResponse $response): void {
		$this->assertSame($status, $response->getStatus());
		$this->assertSame($data, $response->getData());
	}//end assertAnswer()

	public function testACallerWithoutTheOwnerRightIsForbidden(): void {
		$retries = $this->retries(['uid' => 'anna', 'right' => false], self::failedLog('{"data":{"a":1}}'), self::webhook('anna'));

		$this->assertAnswer(403, ['error' => 'Administrator privileges are required to manage webhooks'], $retries->retry(9));
		$this->assertSame([], $this->delivered);
	}

	public function testAnotherPersonsLogAnswersNotFoundWithoutTellingItsOutcome(): void {
		$log = self::failedLog('{"data":{"a":1}}');
		$log->setSuccess(true);
		$retries = $this->retries(['uid' => 'anna', 'right' => true], $log, self::webhook('bert'));

		$this->assertAnswer(404, ['error' => 'Webhook log not found'], $retries->retry(9));
		$this->assertSame([], $this->delivered);
	}

	public function testASuccessfulDeliveryIsNotRetried(): void {
		$log = self::failedLog('{"data":{"a":1}}');
		$log->setSuccess(true);

		$retries = $this->retries(['uid' => 'anna', 'right' => true], $log, self::webhook('anna'));

		$this->assertAnswer(400, ['error' => 'Cannot retry a successful webhook delivery'], $retries->retry(9));
		$this->assertSame([], $this->delivered);
	}

	public function testAMissingLogAnswersNotFound(): void {
		$retries = $this->retries(['uid' => 'admin', 'admin' => true], new DoesNotExistException('no log'), self::webhook('anna'));

		$this->assertAnswer(404, ['error' => 'Webhook log not found'], $retries->retry(9));
	}

	public function testAFailedLookupAnswers500(): void {
		$retries = $this->retries(['uid' => 'admin', 'admin' => true], new RuntimeException('db down'), self::webhook('anna'));

		$this->assertAnswer(500, ['error' => 'Failed to retry webhook'], $retries->retry(9));
	}

	public function testTheOwnerRetriesTheRecordedRequestAsTheNextAttempt(): void {
		$retries = $this->retries(['uid' => 'anna', 'right' => true], self::failedLog('{"data":{"zaak":"Z-1"}}', null, 2), self::webhook('anna'));

		$this->assertAnswer(200, ['success' => true, 'message' => 'Webhook retry delivered successfully'], $retries->retry(9));
		$this->assertCount(1, $this->delivered);
		$this->assertSame(4, $this->delivered[0]->webhook->getId());
		$this->assertSame(3, $this->delivered[0]->attempt);
		$this->assertSame('OCA\\OpenRegister\\Event\\ObjectCreatedEvent', $this->delivered[0]->event->name);
		$this->assertSame(['zaak' => 'Z-1'], $this->delivered[0]->event->payload, 'the `data` of the recorded request is sent again');
	}

	public function testWithoutARecordedRequestTheStoredPayloadIsSentWhole(): void {
		$retries = $this->retries(['uid' => 'admin', 'admin' => true], self::failedLog(null, '{"zaak":"Z-2"}'), self::webhook('anna'));

		$this->assertSame(200, $retries->retry(9)->getStatus());
		$this->assertSame(['zaak' => 'Z-2'], $this->delivered[0]->event->payload);
	}

	public function testALogWithoutAPayloadCannotBeRetried(): void {
		$retries = $this->retries(['uid' => 'admin', 'admin' => true], self::failedLog(null), self::webhook('anna'));

		$this->assertAnswer(400, ['error' => 'No payload available for retry'], $retries->retry(9));
		$this->assertSame([], $this->delivered);
	}

	public function testARecordedRequestThatIsNotJsonCannotBeRetried(): void {
		$retries = $this->retries(['uid' => 'admin', 'admin' => true], self::failedLog('not json', '{"zaak":"Z-2"}'), self::webhook('anna'));

		$this->assertAnswer(400, ['error' => 'No payload available for retry'], $retries->retry(9));
	}

	public function testAFailedRetryAnswers500(): void {
		$retries = $this->retries(['uid' => 'admin', 'admin' => true], self::failedLog('{"data":{"a":1}}'), self::webhook('anna'), delivers: false);

		$this->assertAnswer(500, ['success' => false, 'message' => 'Webhook retry delivery failed'], $retries->retry(9));
	}
}//end class
