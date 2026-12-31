<?php

/**
 * Unit tests for WebhookMapper::updateStatistics() run as SQL against the
 * table the migrations build: a delivery increments the counters in the row
 * itself (so two deliveries at once both count), stamps only its own outcome
 * column and leaves every other webhook alone.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\TenantedTable;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\WebhookMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\ViewMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\EntityRbacTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
final class WebhookMapperWriteCountersTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private WebhookMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase($this, ['openregister_webhooks']);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'multitenancy') ? '{"enabled":false}' : $default
		);

		$this->mapper = new WebhookMapper(
			new TenantedTable($this->database->idbConnection(), new MapperTenancy($this->createMock(IDBConnection::class), $this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class))),
			$appConfig
		);

		foreach (['hook-a', 'hook-b'] as $name) {
			$this->database->insert('openregister_webhooks', ['uuid' => $name, 'name' => $name, 'url' => 'https://receiver.example/' . $name]);
		}
	}//end setUp()

	/**
	 * The stored row of one webhook, by name.
	 *
	 * @param string $name The webhook's name.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $name): array {
		$row = $this->database->connection()->fetchAssociative('SELECT * FROM openregister_webhooks WHERE name = ?', [$name]);
		$this->assertIsArray($row);
		return $row;
	}//end row()

	/**
	 * The webhook entity, by name, as the delivery job holds it.
	 *
	 * @param string $name The webhook's name.
	 *
	 * @return Webhook
	 */
	private function hook(string $name): Webhook {
		foreach ($this->mapper->findAll(ListQuery::unbounded()) as $hook) {
			if ($hook->getName() === $name) {
				return $hook;
			}
		}

		$this->fail('no webhook ' . $name);
	}//end hook()

	public function testASuccessIncrementsTheRowAndStampsOnlyTheSuccess(): void {
		$this->mapper->updateStatistics($this->hook('hook-a'), true);

		$row = $this->row('hook-a');
		$this->assertSame(1, (int) $row['total_deliveries']);
		$this->assertSame(1, (int) $row['successful_deliveries']);
		$this->assertSame(0, (int) $row['failed_deliveries']);
		$this->assertNotNull($row['last_triggered_at']);
		$this->assertNotNull($row['last_success_at']);
		$this->assertNull($row['last_failure_at']);
	}

	public function testAFailureIncrementsTheRowAndStampsOnlyTheFailure(): void {
		$this->mapper->updateStatistics($this->hook('hook-a'), false);

		$row = $this->row('hook-a');
		$this->assertSame(1, (int) $row['total_deliveries']);
		$this->assertSame(0, (int) $row['successful_deliveries']);
		$this->assertSame(1, (int) $row['failed_deliveries']);
		$this->assertNull($row['last_success_at']);
		$this->assertNotNull($row['last_failure_at']);
	}

	public function testTwoDeliveriesFromStaleCopiesBothCount(): void {
		// Two delivery jobs load the webhook before either writes: the SQL increment, not the
		// entity's own counter, decides the stored total.
		$first  = $this->hook('hook-a');
		$second = $this->hook('hook-a');

		$this->mapper->updateStatistics($first, true);
		$this->mapper->updateStatistics($second, false);

		$row = $this->row('hook-a');
		$this->assertSame(2, (int) $row['total_deliveries']);
		$this->assertSame(1, (int) $row['successful_deliveries']);
		$this->assertSame(1, (int) $row['failed_deliveries']);
	}

	public function testOtherWebhooksAreLeftAlone(): void {
		$this->mapper->updateStatistics($this->hook('hook-a'), true);

		$row = $this->row('hook-b');
		$this->assertSame(0, (int) $row['total_deliveries']);
		$this->assertSame(0, (int) $row['successful_deliveries']);
		$this->assertNull($row['last_triggered_at']);
	}
}//end class
