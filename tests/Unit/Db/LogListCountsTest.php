<?php

/**
 * The webhook and endpoint log lists count their totals in the database.
 *
 * Runs the counts and the unbounded list reads over migrated in-memory SQLite
 * tables: each count equals the number of rows its list returns.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-log-lists-count-in-the-database/tasks.md#task-1.1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EndpointLogMapper;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\TestCase;

/**
 * countAll(), countByWebhook() and countByEndpoints() count what the lists list.
 */
class LogListCountsTest extends TestCase {

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: ['openregister_webhook_logs', 'openregister_endpoint_logs']);
		foreach ([1, 1, 2, 3, 1] as $index => $owner) {
			$this->database->insert(
				'openregister_webhook_logs',
				[
					'id'          => $index + 1,
					'webhook'     => $owner,
					'event_class' => 'Event',
					'url'         => 'https://hooks.example.org/in',
					'method'      => 'POST',
					'success'     => 1,
					'attempt'     => 1,
					'created'     => sprintf('2026-10-14 11:%02d:00', $index),
				]
			);
			$this->database->insert(
				'openregister_endpoint_logs',
				[
					'id'          => $index + 1,
					'uuid'        => sprintf('cccccccc-cccc-4ccc-8ccc-%012d', $index + 1),
					'endpoint_id' => $owner,
					'created'     => sprintf('2026-10-14 11:%02d:00', $index),
				]
			);
		}
	}

	public function testWebhookLogCountsEqualTheirLists(): void {
		$mapper = new WebhookLogMapper($this->database->idbConnection());

		$this->assertSame(count($mapper->findAll()), $mapper->countAll());
		$this->assertSame(5, $mapper->countAll());
		$this->assertSame(count($mapper->findByWebhook(1, ListQuery::unbounded())), $mapper->countByWebhook(1));
		$this->assertSame(3, $mapper->countByWebhook(1));
		$this->assertSame(0, $mapper->countByWebhook(9));
	}

	public function testEndpointLogCountsEqualTheirLists(): void {
		$mapper = new EndpointLogMapper($this->database->idbConnection());

		$this->assertSame(count($mapper->findAll()), $mapper->countAll());
		$this->assertSame(count($mapper->findByEndpoints([1, 3], ListQuery::unbounded())), $mapper->countByEndpoints([1, 3]));
		$this->assertSame(4, $mapper->countByEndpoints([1, 3]));
		$this->assertSame(0, $mapper->countByEndpoints([]));
		[$page, $total] = $mapper->findPage([1, 2, 3], new ListQuery(limit: 2, offset: 0));
		$this->assertCount(2, $page);
		$this->assertSame(5, $total);
	}
}//end class
