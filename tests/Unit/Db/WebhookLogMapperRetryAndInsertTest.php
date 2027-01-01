<?php

/**
 * WebhookLogMapper: one log by id, the failed logs due for retry, and the created stamp on insert.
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

use DateTime;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * find(), findFailedForRetry() and insert().
 */
#[CoversClass(\OCA\OpenRegister\Db\WebhookLogMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookLog::class)]
final class WebhookLogMapperRetryAndInsertTest extends TestCase {
	use RecordsQueries;

	public function testALogIsFoundByIdOrIsMissing(): void {
		$this->results = [[['id' => 11]], []];
		$mapper = new WebhookLogMapper($this->recordingDb());

		$this->assertSame(11, $mapper->find(11)->getId());
		$this->assertSame('select(*) from(openregister_webhook_logs) where(eq(id, :p0)) executeQuery()', $this->sql(0));
		$this->assertSame([11, IQueryBuilder::PARAM_INT], $this->params[':p0']);

		$this->expectException(DoesNotExistException::class);
		$mapper->find(12);
	}//end testALogIsFoundByIdOrIsMissing()

	public function testFailedLogsAreRetriedWhenTheirRetryTimeHasComeEarliestFirst(): void {
		$before = new DateTime('2026-12-06 12:00:00');

		(new WebhookLogMapper($this->recordingDb()))->findFailedForRetry($before);

		$this->assertSame(
			'select(*) from(openregister_webhook_logs) where(eq(success, :p0)) andWhere(isNotNull(next_retry_at)) andWhere(lte(next_retry_at, :p1)) orderBy(next_retry_at, ASC) executeQuery()',
			$this->sql()
		);
		$this->assertSame([false, IQueryBuilder::PARAM_BOOL], $this->params[':p0']);
		$this->assertSame([$before, IQueryBuilder::PARAM_DATETIME_MUTABLE], $this->params[':p1']);
	}//end testFailedLogsAreRetriedWhenTheirRetryTimeHasComeEarliestFirst()

	public function testAnInsertedLogIsStampedNowWhateverItCarried(): void {
		$log = new WebhookLog();
		$log->setCreated(new DateTime('2020-01-01'));

		$inserted = (new WebhookLogMapper($this->recordingDb()))->insert($log);

		$this->assertSame(42, $inserted->getId());
		$this->assertNotSame('2020-01-01', $inserted->getCreated()?->format('Y-m-d'));
		$this->assertStringStartsWith('insert(openregister_webhook_logs)', $this->sql());
		$this->assertStringContainsString('setValue(created,', $this->sql());
	}//end testAnInsertedLogIsStampedNowWhateverItCarried()
}//end class
