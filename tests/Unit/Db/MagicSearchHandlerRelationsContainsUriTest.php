<?php

/**
 * `_relations_contains` finds a relation stored as an object URL, on every dialect.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md#requirement-incoming-references-are-found-on-every-supported-database
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The reverse view of a record referenced through a `uri` property (dossiq
 * `caseObject.objectUrl`) found nothing: the relation is the URL, the filter
 * matched only the bare uuid.
 */
class MagicSearchHandlerRelationsContainsUriTest extends TestCase {

	/**
	 * The condition and the bound values the filter adds for one uuid.
	 *
	 * @param AbstractPlatform $platform The connection's platform.
	 * @param string           $uuid     The referenced uuid.
	 *
	 * @return array{sql: string, values: array<string, string>}
	 */
	private function filterFor(AbstractPlatform $platform, string $uuid): array {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$logger  = $this->createMock(LoggerInterface::class);
		$handler = new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer($logger)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);

		$values = [];
		$sql    = '';
		$qb     = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(
			function ($value) use (&$values): string {
				$name          = ':p'.count($values);
				$values[$name] = $value;
				return $name;
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			function (string $condition) use (&$sql, $qb) {
				$sql = $condition;
				return $qb;
			}
		);

		(new ReflectionMethod(MagicSearchHandler::class, 'applyRelationsContainsFilter'))->invoke($handler, $qb, $uuid);

		return ['sql' => $sql, 'values' => $values];
	}//end filterFor()

	public function testMariaDbMatchesTheUuidAndAUrlEndingInIt(): void {
		$filter = $this->filterFor(new MariaDBPlatform(), 'a1b2-c3');

		$this->assertSame([':p0' => 'a1b2-c3', ':p1' => '%/a1b2-c3'], $filter['values']);
		$this->assertSame(
			"(JSON_SEARCH(t._relations, 'one', :p0) IS NOT NULL OR JSON_SEARCH(t._relations, 'one', :p1) IS NOT NULL)",
			$filter['sql']
		);
	}//end testMariaDbMatchesTheUuidAndAUrlEndingInIt()

	public function testPostgresMatchesAUrlInBothRelationShapes(): void {
		$filter = $this->filterFor(new PostgreSQLPlatform(), 'a1b2-c3');

		$this->assertSame([':p0' => 'a1b2-c3', ':p1' => '%/a1b2-c3'], $filter['values']);
		$sql = preg_replace('/\s+/', ' ', $filter['sql']);
		$this->assertStringContainsString('t._relations @> to_jsonb(:p0::text)', $sql);
		$this->assertStringContainsString('jsonb_array_elements_text(t._relations) AS rel(v) WHERE rel.v LIKE :p1', $sql);
		$this->assertStringContainsString('WHERE kv.value = :p0 OR kv.value LIKE :p1', $sql);
	}//end testPostgresMatchesAUrlInBothRelationShapes()

	public function testWildcardsInTheValueMatchOnlyThemselves(): void {
		$filter = $this->filterFor(new MariaDBPlatform(), 'a%b_c\\d');

		$this->assertSame('%/a\\%b\\_c\\\\d', $filter['values'][':p1']);
		$this->assertSame('a%b_c\\d', $filter['values'][':p0']);
	}//end testWildcardsInTheValueMatchOnlyThemselves()
}//end class
