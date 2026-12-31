<?php

/**
 * ExportRunMapper: the run by uuid, runs due for the sweep, and a file's open run.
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
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * findByUuid(), findDueForSweep() and findOpenForFile(); the actor listing has its own tests.
 */
#[CoversClass(\OCA\OpenRegister\Db\ExportRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
final class ExportRunMapperSweepAndFileReadsTest extends TestCase {
	use RecordsQueries;

	public function testARunIsFoundByUuidOrIsMissing(): void {
		$this->results[] = [['id' => 6, 'uuid' => 'run-1']];
		$mapper = new ExportRunMapper($this->recordingDb());

		$this->assertSame(6, $mapper->findByUuid('run-1')->getId());
		$this->assertStringEndsWith('where(eq(uuid, :p0)) executeQuery()', $this->sql(0));

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid('run-2');
	}//end testARunIsFoundByUuidOrIsMissing()

	public function testTheSweepTakesAvailableRunsPastTheirExpiryOldestFirst(): void {
		$now = new DateTime('2026-12-06 12:00:00');
		$mapper = new ExportRunMapper($this->recordingDb());

		$mapper->findDueForSweep($now);
		$mapper->findDueForSweep($now, 10);

		$this->assertSame(
			'select(*) from(openregister_export_runs) where(isNotNull(expires_at)) andWhere(lte(expires_at, :p0)) andWhere(eq(status, :p1)) orderBy(expires_at, ASC) setMaxResults(100) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame([$now, IQueryBuilder::PARAM_DATETIME_MUTABLE], $this->params[':p0']);
		$this->assertSame(ExportRun::STATUS_AVAILABLE, $this->bound(':p1'));
		$this->assertStringContainsString('setMaxResults(10)', $this->sql(1));
	}//end testTheSweepTakesAvailableRunsPastTheirExpiryOldestFirst()

	public function testAFilesOpenRunIsItsNewestAvailableOne(): void {
		$this->results[] = [['id' => 9], ['id' => 4]];
		$this->results[] = [];
		$mapper = new ExportRunMapper($this->recordingDb());

		$this->assertSame(9, $mapper->findOpenForFile(301)?->getId());
		$this->assertNull($mapper->findOpenForFile(302), 'a file without an available run has none open');

		$this->assertSame(
			'select(*) from(openregister_export_runs) where(eq(file_id, :p0)) andWhere(eq(status, :p1)) orderBy(id, DESC) setMaxResults(1) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame([301, IQueryBuilder::PARAM_INT], $this->params[':p0']);
		$this->assertSame(ExportRun::STATUS_AVAILABLE, $this->bound(':p1'));
	}//end testAFilesOpenRunIsItsNewestAvailableOne()
}//end class
