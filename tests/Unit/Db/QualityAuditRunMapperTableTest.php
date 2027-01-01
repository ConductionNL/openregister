<?php

/**
 * QualityAuditRunMapper on the migrated quality-audit tables (unit-test-coverage, Db mapper handlers):
 * find() and persist()'s update path had no test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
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

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Db\QualityAuditRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\QualityAuditRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\QualityAuditRun::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class QualityAuditRunMapperTableTest extends TestCase {

	private QualityAuditRunMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$database = new MigratedSqliteDatabase(test: $this, tables: ['openregister_quality_audit_runs', 'openregister_quality_audit_failures']);
		$this->mapper = new QualityAuditRunMapper($database->idbConnection());
	}//end setUp()

	private function auditRun(int $auditId, string $startedAt): QualityAuditRun {
		$run = new QualityAuditRun();
		$run->setAuditId($auditId);
		$run->setStartedAt(new DateTime($startedAt));
		$run->setStartedBy('admin');
		$run->setEvaluated(0);
		$run->setFailed(0);
		return $run;
	}//end auditRun()

	public function testANewRunGetsAUuidAndReadsBackById(): void {
		$this->mapper->persist($this->auditRun(4, '2026-12-05 09:00:00'));
		$stored = $this->mapper->persist($this->auditRun(3, '2026-12-06 10:00:00'));

		$this->assertNotNull($stored->getId());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$stored->getUuid());
		$read = $this->mapper->find((int)$stored->getId());
		$this->assertSame($stored->getUuid(), $read->getUuid());
		$this->assertSame(3, $read->getAuditId());
		$this->assertSame('admin', $read->getStartedBy());
	}//end testANewRunGetsAUuidAndReadsBackById()

	public function testAGivenUuidIsKept(): void {
		$run = $this->auditRun(3, '2026-12-06 10:00:00');
		$run->setUuid('5e1f0000-0000-4000-8000-00000000a0d1');

		$this->assertSame('5e1f0000-0000-4000-8000-00000000a0d1', $this->mapper->persist($run)->getUuid());
	}//end testAGivenUuidIsKept()

	public function testPersistingAStoredRunUpdatesItInPlace(): void {
		$stored = $this->mapper->persist($this->auditRun(3, '2026-12-06 10:00:00'));
		$stored->setEvaluated(120);
		$stored->setFailed(6);
		$stored->setScore(0.95);
		$stored->setVerdict('passed');

		$again = $this->mapper->persist($stored);

		$this->assertSame($stored->getId(), $again->getId());
		$this->assertCount(1, $this->mapper->findByAudit(3, new ListQuery()));
		$read = $this->mapper->find((int)$stored->getId());
		$this->assertSame(120, $read->getEvaluated());
		$this->assertSame(6, $read->getFailed());
		$this->assertSame('passed', $read->getVerdict());
	}//end testPersistingAStoredRunUpdatesItInPlace()

	public function testAMissingRunIsNotFound(): void {
		$this->expectException(DoesNotExistException::class);
		$this->mapper->find(404);
	}//end testAMissingRunIsNotFound()
}//end class
