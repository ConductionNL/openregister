<?php

/**
 * The changed search builds its LIKE for each database platform.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailFilterTerm::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AuditTrailChangedSearchPlatformTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * The recorded andWhere of a changed search on a platform.
	 *
	 * @param object $platform The Doctrine platform.
	 * @param string $search   The search term.
	 *
	 * @return array<int, string> The recorded queries.
	 */
	private function queries(object $platform, string $search): array {
		$this->queryLog       = [];
		$this->builderCount   = 0;
		$this->parameterCount = 0;
		$this->queuedRows     = [[]];

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
		$db->method('getDatabasePlatform')->willReturn($platform);

		$mapper = new AuditTrailMapper(
			$db,
			new AuditTrailMapperServices(
				$this->createMock(ContainerInterface::class),
				new NullLogger(),
				$this->createMock(IUserSession::class),
				$this->createMock(IRequest::class)
			)
		);
		$mapper->findAll(search: $search);

		return $this->queryLog;
	}//end queries()

	public function testPostgresCastsTheJsonColumnAndUsesIlike(): void {
		$queries = $this->queries(platform: new PostgreSQLPlatform(), search: 'zaak');

		$this->assertContains('#1 andWhere(CAST(changed AS TEXT) ILIKE :p1)', $queries);
		$this->assertContains('#1 param :p1 = %zaak%, 2', $queries);
	}//end testPostgresCastsTheJsonColumnAndUsesIlike()

	public function testMysqlLowersBothSides(): void {
		$queries = $this->queries(platform: new MySQLPlatform(), search: 'zaak');

		$this->assertContains('#1 andWhere(LOWER(CAST(changed AS CHAR)) LIKE LOWER(:p1))', $queries);
	}//end testMysqlLowersBothSides()

	public function testSqliteNamesTheEscapeAndWildcardsAreEscaped(): void {
		$queries = $this->queries(platform: new SqlitePlatform(), search: '100%_x');

		$this->assertContains("#1 andWhere(LOWER(CAST(changed AS TEXT)) LIKE LOWER(:p1) ESCAPE '\\')", $queries);
		$this->assertContains('#1 param :p1 = %100\\%\\_x%, 2', $queries);
	}//end testSqliteNamesTheEscapeAndWildcardsAreEscaped()
}//end class
