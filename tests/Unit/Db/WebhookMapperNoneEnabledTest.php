<?php

/**
 * WebhookMapper: "no enabled webhook anywhere" answered across requests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Tests\Unit\Db\Tenancy\RecordingMapperTenancy;
use OCA\OpenRegister\Db\TenantedTable;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * findEnabled() and findForEvent() skip the table when the shared flag says no webhook is enabled.
 */
#[CoversClass(\OCA\OpenRegister\Db\WebhookMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
final class WebhookMapperNoneEnabledTest extends TestCase {
	use RecordsQueries;

	/**
	 * The shared flag, as the distributed cache holds it.
	 *
	 * @var bool|null
	 */
	private ?bool $anyEnabled = null;

	/**
	 * How many times the shared flags were cleared.
	 *
	 * @var int
	 */
	private int $invalidations = 0;

	/**
	 * A mapper over the recording connection, its organisation filter a no-op, with an in-memory flag cache.
	 *
	 * @return WebhookMapper
	 */
	private function mapper(): WebhookMapper {
		$cache = $this->createMock(WebhookInterceptionCacheInterface::class);
		$cache->method('anyEnabled')->willReturnCallback(
			function (callable $read): ?bool {
				$this->anyEnabled ??= $read();
				return $this->anyEnabled;
			}
		);
		$cache->method('invalidate')->willReturnCallback(
			function (): void {
				$this->invalidations++;
				$this->anyEnabled = null;
			}
		);

		return new WebhookMapper(new TenantedTable($this->recordingDb(), new RecordingMapperTenancy()), $this->createMock(IAppConfig::class), $cache);
	}//end mapper()

	/**
	 * How many queries ran.
	 *
	 * @return int
	 */
	private function executed(): int {
		return count(
			array_filter(
				array: $this->queries,
				callback: static fn (array $calls): bool => in_array(needle: 'executeQuery()', haystack: $calls, strict: true)
			)
		);
	}//end executed()

	/**
	 * With no enabled webhook in any organisation, the first request reads that once and later requests not at all.
	 *
	 * @return void
	 */
	public function testNoEnabledWebhookIsReadOnceAndThenAnsweredFromTheSharedFlag(): void {
		$this->results = [[], []];

		$this->assertSame([], $this->mapper()->findForEvent(eventClass: 'OCA\\X\\Created'));
		$this->assertSame('select(COUNT(*)) from(openregister_webhooks) setMaxResults(1) executeQuery()', $this->sql(0), 'the table probe');
		$this->assertSame('select(id) from(openregister_webhooks) where(eq(enabled, :p0)) setMaxResults(1) executeQuery()', $this->sql(1), 'one enabled row in any organisation');
		$this->assertSame(2, $this->executed(), 'the organisation-filtered read is not needed');
		$this->assertFalse($this->anyEnabled);

		// A later request: a fresh mapper, the shared flag still set.
		$this->assertSame([], $this->mapper()->findEnabled());
		$this->assertSame([], $this->mapper()->findForEvent(eventClass: 'OCA\\X\\Updated'));
		$this->assertSame(2, $this->executed(), 'no probe and no read once the flag says none');
	}//end testNoEnabledWebhookIsReadOnceAndThenAnsweredFromTheSharedFlag()

	/**
	 * With an enabled webhook somewhere, the organisation-filtered read runs as before.
	 *
	 * @return void
	 */
	public function testAnEnabledWebhookSomewhereKeepsTheOrganisationRead(): void {
		$this->results = [[], [['id' => 7]], [['id' => 7, 'events' => '[]']]];

		$this->assertCount(1, $this->mapper()->findForEvent(eventClass: 'OCA\\X\\Created'));
		$this->assertTrue($this->anyEnabled);
		$this->assertSame('select(*) from(openregister_webhooks) where(eq(enabled, :p1)) executeQuery()', $this->sql(2));
	}//end testAnEnabledWebhookSomewhereKeepsTheOrganisationRead()

	/**
	 * A missing table reads as "maybe": the shared flag is not set to none, and nothing is answered.
	 *
	 * @return void
	 */
	public function testAMissingTableNeverSetsTheSharedFlagToNone(): void {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		foreach (['select', 'from', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('executeQuery')->willThrowException(new \RuntimeException('no such table'));
		$db = $this->createMock(\OCP\IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$cache = $this->createMock(WebhookInterceptionCacheInterface::class);
		$cache->method('anyEnabled')->willReturnCallback(
			function (callable $read): ?bool {
				$this->anyEnabled ??= $read();
				return $this->anyEnabled;
			}
		);
		$mapper = new WebhookMapper(
			new TenantedTable($db, new MapperTenancy($this->createMock(IDBConnection::class), $this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class))),
			$this->createMock(IAppConfig::class),
			$cache,
		);

		$this->assertSame([], $mapper->findEnabled());
		$this->assertTrue($this->anyEnabled, 'a table that cannot be read is not known to hold no webhook');
	}//end testAMissingTableNeverSetsTheSharedFlagToNone()

	/**
	 * Disabling an owner's webhooks clears the shared flags along with what the mapper held.
	 *
	 * @return void
	 */
	public function testDisablingAnOwnersWebhooksClearsTheSharedFlag(): void {
		$this->results = [[]];
		$this->anyEnabled = true;

		$this->mapper()->disableOwnedBy(uid: 'alice');

		$this->assertSame(1, $this->invalidations);
		$this->assertNull($this->anyEnabled);
	}//end testDisablingAnOwnersWebhooksClearsTheSharedFlag()
}//end class
