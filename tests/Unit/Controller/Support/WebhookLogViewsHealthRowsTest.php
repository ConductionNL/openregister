<?php

/**
 * Unit test for the per-webhook health rows read.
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
use OCA\OpenRegister\Controller\Support\WebhookLogViews;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\WebhookService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One read answers every webhook's delivered, failed and pending-retry counts, for an administrator or an owner.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-health-monitoring-must-track-delivery-statistics
 */
#[CoversClass(WebhookLogViews::class)]
#[UsesClass(TasksPlatform::class)]
#[UsesClass(WebhookAccess::class)]
#[UsesClass(WebhooksControllerServices::class)]
#[UsesClass(WebhooksMappers::class)]
#[UsesClass(Webhook::class)]
#[UsesClass(WebhookLog::class)]
final class WebhookLogViewsHealthRowsTest extends TestCase {

	public function testAnAdministratorGetsOneRowPerWebhookWithItsOwnCounts(): void {
		$rows = $this->views(admin: true)->healthRows();

		$this->assertSame(2, $rows['total']);
		$this->assertSame(
			[
				['id' => 3, 'name' => 'Orders', 'successful' => 3, 'failed' => 2, 'pendingRetries' => 2],
				['id' => 4, 'name' => 'https://example.test/hook', 'successful' => 3, 'failed' => 2, 'pendingRetries' => 1],
			],
			$rows['results']
		);
	}

	public function testAnOwnerGetsOnlyTheirOwnWebhooks(): void {
		$rows = $this->views(admin: false)->healthRows();

		$this->assertSame(1, $rows['total']);
		$this->assertSame([4], array_column($rows['results'], 'id'));
	}

	public function testNoWebhookGivesNoRows(): void {
		$rows = $this->views(admin: true, webhooks: [])->healthRows();

		$this->assertSame(['results' => [], 'total' => 0], $rows);
	}

	/**
	 * The views over webhook 3 (two failed deliveries waiting) and webhook 4 (one, no name).
	 *
	 * @param bool                $admin    Whether the caller is an administrator.
	 * @param array<Webhook>|null $webhooks The webhooks the administrator sees; null for the two.
	 *
	 * @return WebhookLogViews The views.
	 */
	private function views(bool $admin, ?array $webhooks = null): WebhookLogViews {
		$orders = new Webhook();
		$orders->setId(3);
		$orders->setName('Orders');
		$orders->setUrl('https://example.test/orders');
		$unnamed = new Webhook();
		$unnamed->setId(4);
		$unnamed->setName('');
		$unnamed->setUrl('https://example.test/hook');

		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->method('findAll')->willReturn($webhooks ?? [$orders, $unnamed]);
		$mapper->method('findOwnedBy')->willReturn([$unnamed]);

		$logs = $this->createMock(WebhookLogMapperInterface::class);
		$logs->method('getStatistics')->willReturn(['total' => 5, 'successful' => 3, 'failed' => 2]);
		$logs->method('findFailedForRetry')->willReturn([self::failed(1, 3), self::failed(2, 4), self::failed(3, 3)]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($admin === true ? 'admin' : 'anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		$mappers  = new WebhooksMappers($mapper, $logs, $this->createMock(WebhookService::class), $this->createMock(LoggerInterface::class));
		$services = new WebhooksControllerServices($mappers, new TasksPlatform($session, $groups));

		return new WebhookLogViews(new WebhookAccess($services), $services);
	}//end views()

	private static function failed(int $id, int $webhook): WebhookLog {
		$log = new WebhookLog();
		$log->setId($id);
		$log->setWebhook($webhook);
		$log->setSuccess(false);
		return $log;
	}//end failed()
}//end class
