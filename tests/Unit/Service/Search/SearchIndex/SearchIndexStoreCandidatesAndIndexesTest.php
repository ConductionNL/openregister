<?php

/**
 * SearchIndexStore on PostgreSQL: the candidate-schema query and the indexes over the text.
 *
 * SearchIndexStoreTest covers the writes and the answers off PostgreSQL; nothing ran
 * candidateSchemas with schemas to narrow, nor ensureIndexes where the index lives.
 * These read the raw SQL and parameters the connection receives, with the pg_trgm and
 * accent-folding probes answered through the connection's prepared statements.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore
 */
class SearchIndexStoreCandidatesAndIndexesTest extends TestCase {

	/**
	 * Raw statements the connection ran: [sql, params].
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	private array $statements = [];

	/**
	 * Raw queries the connection ran: [sql, params].
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	private array $queries = [];

	/**
	 * The probe statements the connection prepared.
	 *
	 * @var array<int, string>
	 */
	private array $prepared = [];

	/**
	 * Warnings the store logged.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * A PostgreSQL connection whose probes answer as told.
	 *
	 * @param bool                 $trigrams   Whether pg_trgm is installed.
	 * @param bool                 $folding    Whether the accent-folding function exists.
	 * @param array<int, mixed>    $schemaRows The schema ids the candidate query answers.
	 * @param array<string, true>  $failing    CREATE INDEX statements (by a fragment) that throw.
	 *
	 * @return IDBConnection&MockObject
	 */
	private function postgres(bool $trigrams = true, bool $folding = true, array $schemaRows = [], array $failing = []): IDBConnection&MockObject {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($trigrams, $folding): IPreparedStatement {
				$this->prepared[] = $sql;
				$count = (str_contains($sql, 'pg_trgm') === true) ? (int) $trigrams : (int) $folding;
				$result = $this->createMock(IResult::class);
				$result->method('fetchOne')->willReturn($count);
				$stmt = $this->createMock(IPreparedStatement::class);
				$stmt->method('execute')->willReturn($result);

				return $stmt;
			}
		);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params = []) use ($schemaRows): IResult {
				$this->queries[] = [$sql, $params];
				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->with(\PDO::FETCH_COLUMN)->willReturn($schemaRows);

				return $result;
			}
		);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql, array $params = []) use ($failing): int {
				foreach (array_keys($failing) as $fragment) {
					if (str_contains($sql, $fragment) === true) {
						throw new RuntimeException('permission denied to create index');
					}
				}

				$this->statements[] = [$sql, $params];
				return 0;
			}
		);

		return $db;
	}

	/**
	 * The store over a connection, with an active text search configuration.
	 *
	 * @param IDBConnection $db       The connection.
	 * @param string|null   $stemming The active configuration.
	 *
	 * @return SearchIndexStore
	 */
	private function store(IDBConnection $db, ?string $stemming = null): SearchIndexStore {
		$textSearch = $this->createMock(TextSearchConfiguration::class);
		$textSearch->method('active')->willReturn($stemming);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->warnings[] = [(string) $message, $context];
			}
		);

		return new SearchIndexStore(db: $db, textSearch: $textSearch, logger: $logger);
	}

	/**
	 * Folded and unstemmed: one accent-folded substring match over the asked schemas.
	 *
	 * @return void
	 */
	public function testCandidateSchemasMatchesTheFoldedTextOfTheAskedSchemas(): void {
		$ids = $this->store($this->postgres(schemaRows: ['3', 7]))
			->candidateSchemas(schemaIds: ['3', 7], term: 'bezwaar');

		$this->assertSame([3, 7], $ids);
		$this->assertSame(
			[[
				'SELECT DISTINCT schema_id FROM *PREFIX*openregister_search_index WHERE schema_id IN (?, ?)'
				.' AND (openregister_fold(search_text::text) LIKE openregister_fold(?))',
				[3, 7, '%bezwaar%'],
			]],
			$this->queries
		);
	}

	/**
	 * Unfolded and stemmed: a case-insensitive match, or the stemmed words.
	 *
	 * @return void
	 */
	public function testCandidateSchemasAlsoMatchesTheStemmedWords(): void {
		$ids = $this->store($this->postgres(folding: false, schemaRows: []), stemming: 'dutch')
			->candidateSchemas(schemaIds: [4], term: 'besluiten');

		$this->assertSame([], $ids);
		$this->assertSame(
			[[
				'SELECT DISTINCT schema_id FROM *PREFIX*openregister_search_index WHERE schema_id IN (?)'
				." AND (search_text::text ILIKE ? OR to_tsvector('dutch', COALESCE(CAST(search_text AS TEXT), ''))"
				." @@ plainto_tsquery('dutch', ?))",
				[4, '%besluiten%', 'besluiten'],
			]],
			$this->queries
		);
	}

	/**
	 * The 'simple' configuration does not stem, so it adds no full-text clause.
	 *
	 * @return void
	 */
	public function testTheSimpleConfigurationAddsNoStemmedClause(): void {
		$this->store($this->postgres(), stemming: 'simple')->candidateSchemas(schemaIds: [1], term: 'x');

		$this->assertCount(1, $this->queries);
		$this->assertStringNotContainsString('to_tsvector', $this->queries[0][0]);
		$this->assertSame([1, '%x%'], $this->queries[0][1]);
	}

	/**
	 * The folding is probed once per store, however often it is asked.
	 *
	 * @return void
	 */
	public function testTheFoldingIsProbedOnce(): void {
		$store = $this->store($this->postgres());
		$store->candidateSchemas(schemaIds: [1], term: 'a');
		$store->candidateSchemas(schemaIds: [2], term: 'b');

		$this->assertCount(2, $this->queries);
		$this->assertCount(1, $this->prepared);
		$this->assertStringContainsString('openregister_fold', $this->prepared[0]);
	}

	/**
	 * With pg_trgm and stemming: a trigram index over the folded text and a full-text index.
	 *
	 * @return void
	 */
	public function testEnsureIndexesCreatesTheTrigramAndFullTextIndexes(): void {
		$this->store($this->postgres(), stemming: 'dutch')->ensureIndexes();

		$this->assertSame(
			[
				[
					'CREATE INDEX IF NOT EXISTS *PREFIX*openregister_search_index_trgm_idx ON *PREFIX*openregister_search_index'
					.' USING GIN ((openregister_fold(search_text::text)) gin_trgm_ops)',
					[],
				],
				[
					'CREATE INDEX IF NOT EXISTS *PREFIX*openregister_search_index_fts_dutch_idx ON *PREFIX*openregister_search_index'
					." USING GIN ((to_tsvector('dutch', COALESCE(CAST(search_text AS TEXT), ''))))",
					[],
				],
			],
			$this->statements
		);
		$this->assertSame([], $this->warnings);
	}

	/**
	 * Without accent folding the trigram index is over the plain text.
	 *
	 * @return void
	 */
	public function testTheTrigramIndexFollowsAnUnfoldedText(): void {
		$this->store($this->postgres(folding: false))->ensureIndexes();

		$this->assertSame(
			[[
				'CREATE INDEX IF NOT EXISTS *PREFIX*openregister_search_index_trgm_idx ON *PREFIX*openregister_search_index'
				.' USING GIN ((search_text::text) gin_trgm_ops)',
				[],
			]],
			$this->statements
		);
	}

	/**
	 * Neither pg_trgm nor stemming: nothing to create.
	 *
	 * @return void
	 */
	public function testNoTrigramsAndNoStemmingCreatesNothing(): void {
		$this->store($this->postgres(trigrams: false), stemming: 'simple')->ensureIndexes();

		$this->assertSame([], $this->statements);
	}

	/**
	 * A refused CREATE INDEX is logged, and the next index is still created.
	 *
	 * @return void
	 */
	public function testARefusedIndexIsLoggedAndTheNextOneStillCreated(): void {
		$this->store($this->postgres(failing: ['_trgm_idx' => true]), stemming: 'english')->ensureIndexes();

		$this->assertCount(1, $this->statements);
		$this->assertStringContainsString('_fts_english_idx', $this->statements[0][0]);
		$this->assertSame(
			[['[SearchIndex] Could not create an index over the search text: {error}', ['error' => 'permission denied to create index']]],
			$this->warnings
		);
	}
}
