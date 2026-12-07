<?php

/**
 * A `_relations.<field>` filter matches the id under that field only, on both platforms.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler
 * @uses \OCA\OpenRegister\Db\MagicMapper\ArrayElementFilter
 * @uses \OCA\OpenRegister\Db\MagicMapper\DeletedLens
 * @uses \OCA\OpenRegister\Db\MagicMapper\DraftListRequest
 * @uses \OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift
 * @uses \OCA\OpenRegister\Db\MagicMapper\LifecycleColumns
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicReadTable
 * @uses \OCA\OpenRegister\Db\MagicMapper\ObjectFilterRun
 * @uses \OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacAccessCall
 * @uses \OCA\OpenRegister\Db\MagicMapper\RbacFilterCall
 * @uses \OCA\OpenRegister\Db\MagicMapper\ReadPosture
 * @uses \OCA\OpenRegister\Db\MagicMapper\RelationFieldMatch
 * @uses \OCA\OpenRegister\Db\MagicMapper\RegistryLens
 * @uses \OCA\OpenRegister\Db\MagicMapper\TableFilterRun
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\DateTimeNormalizer
 * @uses \OCA\OpenRegister\Service\Object\DraftListLens
 * @uses \OCA\OpenRegister\Service\Object\DraftListing
 * @uses \OCA\OpenRegister\Service\Object\DraftStatusPolicy
 * @uses \OCA\OpenRegister\Service\Object\PreservedListLens
 * @uses \OCA\OpenRegister\Service\Object\PreservedListing
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\Search\SearchGrammar
 */
class MagicSearchHandlerRelationFieldFilterTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A handler on a recording connection.
	 *
	 * @param AbstractPlatform $platform The database platform.
	 *
	 * @return MagicSearchHandler The handler.
	 */
	private function handler(AbstractPlatform $platform): MagicSearchHandler {
		$logger = $this->createMock(LoggerInterface::class);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new MagicSearchHandler(
			$db,
			$logger,
			$this->createMock(MagicRbacHandler::class),
			$this->createMock(MagicOrganizationHandler::class),
			new SchemaTypeConverter(),
			new DateTimeNormalizer($logger),
			$this->createMock(RelatedRowQueryApplier::class)
		);
	}//end handler()

	/**
	 * The filtered query of the table `magic` for the given request.
	 *
	 * @param array<string, mixed> $query    The request query.
	 * @param AbstractPlatform     $platform The database platform.
	 *
	 * @return void
	 */
	private function filter(array $query, AbstractPlatform $platform): void {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setProperties(['title' => ['type' => 'string']]);
		$this->handler($platform)->buildFilteredQuery(query: $query, table: new MagicReadTable(schema: $schema, registerId: 7, tableName: 'magic'));
	}//end filter()

	/**
	 * The lines of the log that mention a text.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int, string> The lines.
	 */
	private function linesWith(string $text): array {
		return array_values(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, $text)));
	}//end linesWith()

	/**
	 * The relation filters of the log: the three bound values and the condition, whitespace folded.
	 *
	 * @return array<int, string> The lines.
	 */
	private function relationLines(): array {
		$lines = array_values(array_filter($this->queryLog, static fn (string $line): bool => str_contains($line, '_relations') || str_contains($line, 'param')));

		return array_map(static fn (string $line): string => (string) preg_replace('/\s+/', ' ', $line), $lines);
	}//end relationLines()

	/**
	 * On PostgreSQL the id must sit under the field (its own key or an indexed `field.n` key) or in a legacy array.
	 *
	 * @return void
	 */
	public function testOnPostgresTheIdIsMatchedUnderTheField(): void {
		$this->filter(['_relations.keywords' => 'kw-1'], new PostgreSQLPlatform());

		$this->assertSame(
			[
				'#1 param :p1 = kw-1, 2',
				'#1 param :p2 = keywords, 2',
				'#1 param :p3 = keywords.%, 2',
				"#1 andWhere(( (jsonb_typeof(t._relations) = 'object' AND EXISTS ( SELECT 1 FROM jsonb_each_text(t._relations) AS kv WHERE kv.value = :p1 AND (kv.key = :p2 OR kv.key LIKE :p3) )) OR (jsonb_typeof(t._relations) = 'array' AND t._relations @> to_jsonb(:p1::text)) ))",
			],
			$this->relationLines()
		);
	}//end testOnPostgresTheIdIsMatchedUnderTheField()

	/**
	 * On MariaDB and MySQL the same three shapes are matched through JSON paths.
	 *
	 * @return void
	 */
	public function testOnMysqlTheIdIsMatchedUnderTheFieldThroughJsonPaths(): void {
		$this->filter(['_relations.keywords' => 'kw-1'], new MySQLPlatform());

		$this->assertSame(
			[
				'#1 param :p1 = kw-1, 2',
				'#1 param :p2 = keywords, 2',
				'#1 param :p3 = keywords.%, 2',
				"#1 andWhere(( JSON_UNQUOTE(JSON_EXTRACT(t._relations, CONCAT('$.', :p2))) = :p1 OR JSON_SEARCH(t._relations, 'one', :p1, NULL, CONCAT('$.', :p3)) IS NOT NULL OR JSON_CONTAINS(t._relations, JSON_QUOTE(:p1)) ))",
			],
			$this->relationLines()
		);
	}//end testOnMysqlTheIdIsMatchedUnderTheFieldThroughJsonPaths()

}//end class
