<?php

/**
 * SearchIndexStore on PostgreSQL: candidate schemas and index creation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchSql::class)]
class SearchIndexStorePostgresTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Raw statements the connection ran.
	 *
	 * @var string[]
	 */
	private array $statements = [];

	/**
	 * Fresh logger per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->statements = [];
	}//end setUp()

	/**
	 * A PostgreSQL connection whose extension probes answer as given.
	 *
	 * @param bool $extensions Whether unaccent and pg_trgm are installed
	 *
	 * @return IDBConnection&MockObject
	 */
	private function postgres(bool $extensions): IDBConnection&MockObject {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));
		$db->method('prepare')->willReturnCallback(
			function () use ($extensions): IPreparedStatement {
				$result = $this->createMock(IResult::class);
				$result->method('fetchOne')->willReturn($extensions === true ? '1' : '0');
				$stmt = $this->createMock(IPreparedStatement::class);
				$stmt->method('execute')->willReturn($result);
				return $stmt;
			}
		);

		return $db;
	}//end postgres()

	/**
	 * The store over a connection.
	 *
	 * @param IDBConnection $db       The connection
	 * @param string|null   $stemming The active text search configuration
	 *
	 * @return SearchIndexStore The store.
	 */
	private function store(IDBConnection $db, ?string $stemming): SearchIndexStore {
		$textSearch = $this->createMock(TextSearchConfiguration::class);
		$textSearch->method('active')->willReturn($stemming);

		return new SearchIndexStore(db: $db, textSearch: $textSearch, logger: $this->logger);
	}//end store()

	/**
	 * No schemas means no candidates and no query.
	 *
	 * @return void
	 */
	public function testNoSchemasMeansNoQuery(): void {
		$db = $this->postgres(true);
		$db->expects($this->never())->method('executeQuery');

		$this->assertSame([], $this->store($db, 'dutch')->candidateSchemas([], 'x'));
	}//end testNoSchemasMeansNoQuery()

	/**
	 * With stemming active the candidate query matches the folded text or the stemmed vector.
	 *
	 * @return void
	 */
	public function testCandidateSchemasMatchFoldedTextOrStemmedVector(): void {
		$db = $this->postgres(true);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->with(\PDO::FETCH_COLUMN)->willReturn(['3', '4']);
		$result->expects($this->once())->method('closeCursor');
		$db->expects($this->once())->method('executeQuery')
			->with(
				$this->callback(
					static fn (string $sql): bool => str_starts_with($sql, 'SELECT DISTINCT schema_id FROM *PREFIX*openregister_search_index WHERE schema_id IN (?, ?) AND (')
						&& str_contains($sql, ' OR ')
						&& str_contains($sql, "'dutch'")
						&& str_contains($sql, ' @@ ')
						&& str_ends_with($sql, ')')
				),
				[3, 4, '%fiets%', 'fiets']
			)
			->willReturn($result);

		$this->assertSame([3, 4], $this->store($db, 'dutch')->candidateSchemas(['3', 4], 'fiets'));
	}//end testCandidateSchemasMatchFoldedTextOrStemmedVector()

	/**
	 * Under the simple configuration only the folded text is matched.
	 *
	 * @return void
	 */
	public function testCandidateSchemasWithoutStemmingMatchTextOnly(): void {
		$db = $this->postgres(false);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([]);
		$db->expects($this->once())->method('executeQuery')
			->with($this->logicalNot($this->stringContains(' @@ ')), [7, '%x%'])
			->willReturn($result);

		$this->assertSame([], $this->store($db, 'simple')->candidateSchemas([7], 'x'));
	}//end testCandidateSchemasWithoutStemmingMatchTextOnly()

	/**
	 * With pg_trgm and stemming, both a trigram and a full-text index are created.
	 *
	 * @return void
	 */
	public function testEnsureIndexesCreatesTrigramAndFullTextIndexes(): void {
		$db = $this->postgres(true);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->statements[] = $sql;
				return 0;
			}
		);

		$this->store($db, 'dutch')->ensureIndexes();

		$this->assertCount(2, $this->statements);
		$this->assertStringStartsWith(
			'CREATE INDEX IF NOT EXISTS *PREFIX*openregister_search_index_trgm_idx ON *PREFIX*openregister_search_index USING GIN ((',
			$this->statements[0]
		);
		$this->assertStringEndsWith(') gin_trgm_ops)', $this->statements[0]);
		$this->assertStringStartsWith(
			'CREATE INDEX IF NOT EXISTS *PREFIX*openregister_search_index_fts_dutch_idx ON *PREFIX*openregister_search_index USING GIN ((',
			$this->statements[1]
		);
	}//end testEnsureIndexesCreatesTrigramAndFullTextIndexes()

	/**
	 * Without pg_trgm or stemming no index is created.
	 *
	 * @return void
	 */
	public function testEnsureIndexesCreatesNothingWithoutTrigramOrStemming(): void {
		$db = $this->postgres(false);
		$db->expects($this->never())->method('executeStatement');

		$this->store($db, null)->ensureIndexes();
		$this->assertSame([], $this->statements);
	}//end testEnsureIndexesCreatesNothingWithoutTrigramOrStemming()

	/**
	 * An index that cannot be created is logged and does not stop the next one.
	 *
	 * @return void
	 */
	public function testAFailingIndexIsLoggedAndTheNextStillTried(): void {
		$db = $this->postgres(true);
		$db->expects($this->exactly(2))->method('executeStatement')->willThrowException(new RuntimeException('no rights'));
		$this->logger->expects($this->exactly(2))->method('warning')
			->with('[SearchIndex] Could not create an index over the search text: {error}', ['error' => 'no rights']);

		$this->store($db, 'dutch')->ensureIndexes();
	}//end testAFailingIndexIsLoggedAndTheNextStillTried()
}//end class
