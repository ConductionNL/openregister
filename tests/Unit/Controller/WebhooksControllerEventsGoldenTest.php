<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\WebhooksControllerFactory;
use OCA\OpenRegister\Controller\WebhooksController;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Service\WebhookService;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Golden test for WebhooksController::events(): the full event catalogue,
 * its order and the response status, compared with
 * fixtures/webhooks-events-golden.json. Set UPDATE_GOLDEN=1 to rewrite the fixture.
 * Also pins that a write endpoint refuses when no session collaborators are wired.
 */
#[CoversClass(\OCA\OpenRegister\Controller\WebhooksController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Event\AppWebhookEvents::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookDesks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookFailedDelivery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookFailures::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookLogViews::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookOwned::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookPreviews::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookRedelivery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookRetries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\WebhookTestDelivery::class)]
class WebhooksControllerEventsGoldenTest extends TestCase {
	private const FIXTURE = __DIR__ . '/fixtures/webhooks-events-golden.json';

	public function testEventsMatchTheRecordedCatalogue(): void {
		$controller = WebhooksControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->createMock(WebhookMapper::class),
			$this->createMock(WebhookLogMapper::class),
			$this->createMock(WebhookService::class),
			$this->createMock(LoggerInterface::class)
		);

		$response = $controller->events();
		$actual = [
			'status' => $response->getStatus(),
			'data' => $response->getData(),
		];

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(
				self::FIXTURE,
				json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
			);
		}

		$expected = json_decode((string)file_get_contents(self::FIXTURE), true);
		$this->assertSame($expected, $actual);
	}

	public function testWriteEndpointsFailClosedWithoutTheSessionCollaborators(): void {
		$webhookMapper = $this->createMock(WebhookMapper::class);
		$webhookMapper->expects($this->never())->method('insert');
		$controller = WebhooksControllerFactory::create(
			$this->createMock(IRequest::class),
			$webhookMapper,
			$this->createMock(WebhookLogMapper::class),
			$this->createMock(WebhookService::class),
			$this->createMock(LoggerInterface::class)
		);

		$response = $controller->create();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'Administrator privileges are required to manage webhooks'], $response->getData());
	}
}
