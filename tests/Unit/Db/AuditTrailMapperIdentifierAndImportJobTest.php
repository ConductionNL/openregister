<?php

/**
 * AuditTrailMapper: entries mentioning an identifier, grouped per schema, and the entries of an import job.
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

use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * findByIdentifier() and findByImportJobId().
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
final class AuditTrailMapperIdentifierAndImportJobTest extends TestCase {
	use RecordsQueries;

	/**
	 * The mapper over the recording connection.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(): AuditTrailMapper {
		return new AuditTrailMapper(
			$this->recordingDb(),
			new AuditTrailMapperServices($this->createStub(ContainerInterface::class), $this->createStub(LoggerInterface::class), $this->createStub(IUserSession::class), $this->createStub(IRequest::class))
		);
	}//end mapper()

	public function testEntriesMentioningAnIdentifierAreGroupedPerSchemaNewestFirst(): void {
		$this->results[] = [
			['id' => 3, 'schema' => '12'],
			['id' => 2, 'schema' => '14'],
			['id' => 1, 'schema' => '12'],
			['id' => 0],
		];

		$grouped = $this->mapper()->findByIdentifier('999_99');

		$this->assertSame(['12', '14', 'unknown'], array_map('strval', array_keys($grouped)));
		$this->assertSame([3, 1], array_column($grouped['12'], 'id'));
		$this->assertSame(
			'select(*) from(openregister_audit_trails) where(like(changed, :p0)) orderBy(created, DESC) executeQuery()',
			$this->sql()
		);
		$this->assertSame('%999\_99%', $this->bound(':p0'), 'the identifier is matched literally');
	}//end testEntriesMentioningAnIdentifierAreGroupedPerSchemaNewestFirst()

	public function testAnImportJobsEntriesOfOneActionOrAllOldestFirst(): void {
		$mapper = $this->mapper();
		$mapper->findByImportJobId('job-1');
		$mapper->findByImportJobId('job-1', 'update');
		$mapper->findByImportJobId('job-1', null);

		$this->assertSame(
			'select(*) from(openregister_audit_trails) where(eq(import_job_id, :p0)) andWhere(eq(action, :p1)) orderBy(created, ASC) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame(['job-1', IQueryBuilder::PARAM_STR], $this->params[':p0']);
		$this->assertSame('create', $this->bound(':p1'), 'creates by default');
		$this->assertSame('update', $this->bound(':p3'));
		$this->assertSame('select(*) from(openregister_audit_trails) where(eq(import_job_id, :p4)) orderBy(created, ASC) executeQuery()', $this->sql(2));
	}//end testAnImportJobsEntriesOfOneActionOrAllOldestFirst()
}//end class
