<?php

/**
 * WebhookMapper: the enabled reads, the event match and a missing table.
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
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * find(), findAll(), findEnabled(), findEnabledForInterceptionScan(), findForEvent() and the array writes.
 */
#[CoversClass(\OCA\OpenRegister\Db\WebhookMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
final class WebhookMapperEnabledReadsTest extends TestCase {
	use RecordsQueries;

	/**
	 * How many times the organisation filter was applied.
	 *
	 * @var int
	 */
	private int $organisationFilters = 0;

	/**
	 * A mapper over the given connection with the organisation filter counted.
	 *
	 * @param IDBConnection|null $db The connection; the recording one by default.
	 *
	 * @return WebhookMapper
	 */
	private function mapper(?IDBConnection $db=null): WebhookMapper {
		$mapper = $this->getMockBuilder(WebhookMapper::class)
			->setConstructorArgs([
				$db ?? $this->recordingDb(),
				new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
				$this->createMock(IAppConfig::class),
			])
			->onlyMethods(['applyOrganisationFilter'])
			->getMock();
		$mapper->method('applyOrganisationFilter')->willReturnCallback(
			function (): void {
				$this->organisationFilters++;
			}
		);

		return $mapper;
	}//end mapper()

	/**
	 * A connection on which every query fails, as before the migrations ran.
	 *
	 * @return IDBConnection
	 */
	private function missingTable(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('no such table'));

		return $db;
	}//end missingTable()

	public function testEnabledWebhooksAreOrganisationScopedButTheInterceptionScanIsNot(): void {
		$this->results = [[], [['id' => 1]], [['id' => 1], ['id' => 2]]];
		$mapper = $this->mapper();

		$this->assertCount(1, $mapper->findEnabled());
		$this->assertSame(1, $this->organisationFilters);
		$this->assertCount(2, $mapper->findEnabledForInterceptionScan());
		$this->assertSame(1, $this->organisationFilters, 'the scan sees every organisation');

		$this->assertSame('select(COUNT(*)) from(openregister_webhooks) setMaxResults(1) executeQuery()', $this->sql(0), 'the table probe');
		$this->assertSame('select(*) from(openregister_webhooks) where(eq(enabled, :p0)) executeQuery()', $this->sql(1));
		$this->assertSame([true, IQueryBuilder::PARAM_BOOL], $this->params[':p0']);
		$this->assertSame(expected: $this->sql(1), actual: str_replace(':p1', ':p0', $this->sql(2)), message: 'the table is probed once per mapper');
	}//end testEnabledWebhooksAreOrganisationScopedButTheInterceptionScanIsNot()

	/**
	 * Every object event asks for the enabled webhooks; one request reads them once.
	 *
	 * @return void
	 */
	public function testOneRequestReadsTheEnabledWebhooksOnceForEveryEvent(): void {
		$this->results = [[], [['id' => 1, 'events' => '[]']]];
		$mapper = $this->mapper();

		$this->assertCount(expectedCount: 1, haystack: $mapper->findForEvent(eventClass: 'OCA\\X\\Creating'));
		$this->assertCount(expectedCount: 1, haystack: $mapper->findForEvent(eventClass: 'OCA\\X\\Created'));
		$this->assertCount(expectedCount: 1, haystack: $mapper->findEnabled());

		$executed = array_filter(
			array: $this->queries,
			callback: static fn (array $calls): bool => in_array(needle: 'executeQuery()', haystack: $calls, strict: true)
		);
		$this->assertCount(expectedCount: 2, haystack: $executed, message: 'one table probe and one read for three asks');
		$this->assertSame(expected: 3, actual: $this->organisationFilters, message: 'the organisation filter is still applied to every ask');
	}//end testOneRequestReadsTheEnabledWebhooksOnceForEveryEvent()

	/**
	 * A write through the mapper drops what it held, so the next ask reads the table again.
	 *
	 * @return void
	 */
	public function testAWriteThroughTheMapperReadsTheEnabledWebhooksAgain(): void {
		$this->results = [[], [['id' => 1]], [['id' => 1], ['id' => 2]], [['id' => 2]]];
		$mapper = $this->mapper();

		$this->assertCount(expectedCount: 1, haystack: $mapper->findEnabled());
		$mapper->disableOwnedBy(uid: 'alice');
		$this->assertCount(expectedCount: 2, haystack: $mapper->findEnabled(), message: 'read again after an owner\'s webhooks were disabled');

		$webhook = Webhook::fromRow(row: ['id' => 2]);
		$mapper->updateStatistics(webhook: $webhook, success: true);
		$this->assertCount(expectedCount: 1, haystack: $mapper->findEnabled(), message: 'read again after a delivery was counted');
	}//end testAWriteThroughTheMapperReadsTheEnabledWebhooksAgain()

	public function testAWebhookMatchesAnEventByNameByPatternOrByListeningToAll(): void {
		$this->results = [
			[],
			[
				['id' => 1, 'events' => '[]'],
				['id' => 2, 'events' => json_encode(['OCA\\X\\Created'])],
				['id' => 3, 'events' => json_encode(['OCA\\X\\*'])],
				['id' => 4, 'events' => json_encode(['OCA\\Y\\Created'])],
			],
		];

		$matched = $this->mapper()->findForEvent('OCA\\X\\Created');

		$this->assertSame([1, 2, 3], array_values(array_map(static fn (Webhook $w): int => $w->getId(), $matched)));
	}//end testAWebhookMatchesAnEventByNameByPatternOrByListeningToAll()

	public function testFindReadsOneWebhookOfTheOrganisation(): void {
		$this->results = [[], [['id' => 5]]];

		$this->assertSame(5, $this->mapper()->find(5)->getId());
		$this->assertSame('select(*) from(openregister_webhooks) where(eq(id, :p0)) executeQuery()', $this->sql(1));
		$this->assertSame(1, $this->organisationFilters);
	}//end testFindReadsOneWebhookOfTheOrganisation()

	public function testFindAllPagesAndScopesToTheOrganisation(): void {
		$this->results = [[], [['id' => 5], ['id' => 6]]];

		$this->assertCount(2, $this->mapper()->findAll(new ListQuery(limit: 10, offset: 20)));
		$this->assertSame('select(*) from(openregister_webhooks) setMaxResults(10) setFirstResult(20) executeQuery()', $this->sql(1));
		$this->assertSame(1, $this->organisationFilters);
	}//end testFindAllPagesAndScopesToTheOrganisation()

	public function testAMissingTableReadsAsNoWebhooksAndFindSaysToMigrate(): void {
		$mapper = $this->mapper($this->missingTable());

		$this->assertSame([], $mapper->findAll(new ListQuery(limit: 10, offset: 0)));
		$this->assertSame([], $mapper->findEnabled());
		$this->assertSame([], $mapper->findEnabledForInterceptionScan());
		$this->assertSame([], $mapper->findForEvent('OCA\\X\\Created'));

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('Webhook table does not exist. Please run migrations.');
		$mapper->find(5);
	}//end testAMissingTableReadsAsNoWebhooksAndFindSaysToMigrate()

	public function testTheArrayWritesHydrateAndInsertOrUpdateTheStoredWebhook(): void {
		$stored = new Webhook();
		$stored->setId(5);
		$stored->setName('Oud');
		$stored->setUrl('https://receiver.example/oud');
		$writes = [];
		$mapper = $this->getMockBuilder(WebhookMapper::class)
			->setConstructorArgs([
				$this->recordingDb(),
				new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
				$this->createMock(IAppConfig::class),
			])
			->onlyMethods(['find', 'insert', 'update'])
			->getMock();
		$mapper->method('find')->with(5)->willReturn($stored);
		$mapper->method('insert')->willReturnCallback(
			function (Webhook $webhook) use (&$writes): Webhook {
				$writes[] = 'insert';
				return $webhook;
			}
		);
		$mapper->method('update')->willReturnCallback(
			function (Webhook $webhook) use (&$writes): Webhook {
				$writes[] = 'update';
				return $webhook;
			}
		);

		$created = $mapper->createFromArray(['name' => 'Nieuw', 'url' => 'https://receiver.example/nieuw']);
		$updated = $mapper->updateFromArray(5, ['name' => 'Hernoemd']);

		$this->assertSame('Nieuw', $created->getName());
		$this->assertSame($stored, $updated);
		$this->assertSame('Hernoemd', $updated->getName());
		$this->assertSame('https://receiver.example/oud', $updated->getUrl(), 'a field not given stays');
		$this->assertSame(['insert', 'update'], $writes);
	}//end testTheArrayWritesHydrateAndInsertOrUpdateTheStoredWebhook()
}//end class
