<?php

/**
 * Unit test for the pending retries in a webhook's statistics.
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A webhook's statistics count only that webhook's pending retries, for an administrator as for its owner.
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class WebhookLogViewsPendingRetriesTest extends TestCase {

	/**
	 * Both kinds of caller.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function callers(): array {
		return [
			'an administrator'    => ['admin', true],
			'the non-admin owner' => ['anna', false],
		];
	}//end callers()

	#[DataProvider('callers')]
	public function testPendingRetriesCountOnlyTheWebhooksOwnFailedDeliveries(string $uid, bool $admin): void {
		$stats = $this->views(uid: $uid, admin: $admin)->statsOf(3);

		$this->assertSame(2, $stats['pendingRetries']);
		$this->assertSame(['total' => 5, 'successful' => 3, 'failed' => 2, 'pendingRetries' => 2], $stats);
	}

	public function testAWebhookWithoutPendingRetriesShowsNoneEvenForAnAdministrator(): void {
		$stats = $this->views(uid: 'admin', admin: true)->statsOf(7);

		$this->assertSame(0, $stats['pendingRetries']);
	}

	/**
	 * The views over webhook 3 with two failed deliveries waiting and webhook 4 with one.
	 *
	 * @param string $uid   The caller.
	 * @param bool   $admin Whether the caller is an administrator.
	 *
	 * @return WebhookLogViews The views.
	 */
	private function views(string $uid, bool $admin): WebhookLogViews {
		$webhook = new Webhook();
		$webhook->setId(3);
		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->method('find')->willReturn($webhook);

		$logs = $this->createMock(WebhookLogMapperInterface::class);
		$logs->method('getStatistics')->willReturn(['total' => 5, 'successful' => 3, 'failed' => 2]);
		$logs->method('findFailedForRetry')->willReturn([self::failed(1, 3), self::failed(2, 4), self::failed(3, 3)]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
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
