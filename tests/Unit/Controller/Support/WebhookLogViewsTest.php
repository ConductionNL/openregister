<?php

/**
 * Unit test for WebhookLogViews.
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
use OCA\OpenRegister\Controller\Support\WebhookLogQuery;
use OCA\OpenRegister\Controller\Support\WebhookLogViews;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\WebhookService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Reading webhook delivery logs: per webhook, all of them, or only the caller's own.
 */
#[CoversClass(WebhookLogViews::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookLogQuery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookLog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class WebhookLogViewsTest extends TestCase {

	/**
	 * The webhook mapper.
	 *
	 * @var WebhookMapperInterface&MockObject
	 */
	private WebhookMapperInterface&MockObject $mapper;

	/**
	 * The log mapper; the class, because `getStatistics()` is not on its interface.
	 *
	 * @var WebhookLogMapper&MockObject
	 */
	private WebhookLogMapper&MockObject $logs;

	protected function setUp(): void {
		$this->mapper = $this->createMock(WebhookMapperInterface::class);
		$this->logs   = $this->getMockBuilder(WebhookLogMapper::class)->disableOriginalConstructor()->getMock();
	}//end setUp()

	private function views(string $uid, bool $admin=false): WebhookLogViews {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		$mappers  = new WebhooksMappers($this->mapper, $this->logs, $this->createMock(WebhookService::class), $this->createMock(LoggerInterface::class));
		$services = new WebhooksControllerServices($mappers, new TasksPlatform($session, $groups));

		return new WebhookLogViews(new WebhookAccess($services), $services);
	}//end views()

	private static function log(int $id, int $webhook, bool $success): WebhookLog {
		$log = new WebhookLog();
		$log->setId($id);
		$log->setWebhook($webhook);
		$log->setSuccess($success);
		return $log;
	}//end log()

	private static function webhook(int $id): Webhook {
		$webhook = new Webhook();
		$webhook->setId($id);
		return $webhook;
	}//end webhook()

	private static function query(?int $webhookId=null, ?bool $success=null, int $limit=50, int $offset=0): WebhookLogQuery {
		$query            = new WebhookLogQuery();
		$query->webhookId = $webhookId;
		$query->success   = $success;
		$query->limit     = $limit;
		$query->offset    = $offset;
		return $query;
	}//end query()

	/**
	 * Logs per webhook for findByWebhook().
	 *
	 * @param array<int, array<int, WebhookLog>> $byWebhook The logs, by webhook id.
	 *
	 * @return void
	 */
	private function logsByWebhook(array $byWebhook): void {
		$this->logs->method('findByWebhook')->willReturnCallback(static fn (int $webhookId): array => ($byWebhook[$webhookId] ?? []));
	}//end logsByWebhook()

	public function testTheLogsOfAWebhookAreReadAfterItIsFound(): void {
		$page = new ListQuery(limit: 10, offset: 20);
		$this->mapper->expects($this->once())->method('find')->with(3)->willReturn(self::webhook(3));
		$this->logs->expects($this->once())->method('findByWebhook')->with(3, $page)->willReturn([self::log(1, 3, true)]);

		$this->assertCount(1, $this->views('admin', admin: true)->logsOf(3, $page));
	}

	public function testTheStatisticsOfAWebhookCountOnlyItsOwnPendingRetriesForANonAdmin(): void {
		$this->mapper->method('find')->willReturn(self::webhook(3));
		$this->logs->method('getStatistics')->with(3)->willReturn(['total' => 5, 'successful' => 3, 'failed' => 2]);
		$this->logs->method('findFailedForRetry')->willReturn([self::log(1, 3, false), self::log(2, 4, false), self::log(3, 3, false)]);

		$stats = $this->views('anna')->statsOf(3);

		$this->assertSame(['total' => 5, 'successful' => 3, 'failed' => 2, 'pendingRetries' => 2], $stats);
	}

	public function testTheOwnedLogsAreTheCallersWebhooksLogsNewestFirstAndPaged(): void {
		$this->mapper->expects($this->once())->method('findOwnedBy')->with('anna')->willReturn([self::webhook(3), self::webhook(4)]);
		$this->logsByWebhook([3 => [self::log(1, 3, true), self::log(5, 3, false)], 4 => [self::log(2, 4, true)], 9 => [self::log(9, 9, true)]]);

		$response = $this->views('anna')->ownedLogs(self::query(limit: 2, offset: 0));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(3, $response->getData()['total']);
		$this->assertSame([5, 2], array_map(static fn (WebhookLog $log): int => $log->getId(), $response->getData()['results']));
	}

	public function testTheOwnedLogsCanBeNarrowedToAnOutcome(): void {
		$this->mapper->method('findOwnedBy')->willReturn([self::webhook(3)]);
		$this->logsByWebhook([3 => [self::log(1, 3, true), self::log(5, 3, false), self::log(6, 3, false)]]);

		$response = $this->views('anna')->ownedLogs(self::query(success: false));

		$this->assertSame(2, $response->getData()['total']);
		$this->assertSame([6, 5], array_map(static fn (WebhookLog $log): int => $log->getId(), $response->getData()['results']));
	}

	public function testAnotherPersonsWebhookLogsAnswerNotFound(): void {
		$this->mapper->method('findOwnedBy')->willReturn([self::webhook(3)]);
		$this->logs->expects($this->never())->method('findByWebhook');

		$response = $this->views('anna')->ownedLogs(self::query(webhookId: 9));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Webhook not found'], $response->getData());
	}

	public function testTheLogsOfAnOwnedWebhookArePagedByTheMapper(): void {
		$this->mapper->method('findOwnedBy')->willReturn([self::webhook(3)]);
		$this->logs->method('findByWebhook')->willReturnCallback(function (int $webhookId, ListQuery $page): array {
			$this->assertSame([3, 5, 10], [$webhookId, $page->limit, $page->offset]);
			return [self::log(7, 3, true)];
		});
		$this->logs->method('countByWebhook')->with(3)->willReturn(11);

		$response = $this->views('anna')->ownedLogs(self::query(webhookId: 3, limit: 5, offset: 10));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(11, $response->getData()['total']);
	}

	public function testAllLogsArePagedAndCounted(): void {
		$this->logs->expects($this->once())->method('findAll')->with(20, 40)->willReturn([self::log(1, 3, true)]);
		$this->logs->method('countAll')->willReturn(41);

		$page = $this->views('admin', admin: true)->logPage(self::query(limit: 20, offset: 40));

		$this->assertSame(41, $page['total']);
		$this->assertCount(1, $page['results']);
	}

	public function testAnOutcomeFilterCountsOnlyTheMatchingLogsOfThatWebhook(): void {
		$this->logsByWebhook([3 => [self::log(1, 3, true), self::log(2, 3, false), self::log(4, 3, false)]]);
		$this->logs->method('countByWebhook')->willReturn(3);
		$this->logs->method('findAll')->willReturn([self::log(1, 3, true), self::log(2, 3, false), self::log(4, 3, false), self::log(8, 6, false)]);

		$page = $this->views('admin', admin: true)->logPage(self::query(webhookId: 3, success: false));

		$this->assertSame(2, $page['total']);
		$this->assertSame([2, 4], array_map(static fn (WebhookLog $log): int => $log->getId(), $page['results']));
	}

	public function testAnOutcomeFilterOverAllLogsCountsEveryMatchingLog(): void {
		$all = [self::log(1, 3, true), self::log(2, 3, false), self::log(8, 6, false)];
		$this->logs->method('findAll')->willReturn($all);
		$this->logs->method('countAll')->willReturn(3);

		$page = $this->views('admin', admin: true)->logPage(self::query(success: true));

		$this->assertSame(1, $page['total']);
		$this->assertSame([1], array_map(static fn (WebhookLog $log): int => $log->getId(), $page['results']));
	}
}//end class
