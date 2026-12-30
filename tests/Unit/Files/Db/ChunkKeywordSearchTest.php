<?php

/**
 * Unit tests for ChunkKeywordSearch: the ranked, stemmed, unranked and degraded keyword searches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Files\Db\ChunkKeywordSearch;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ChunkKeywordSearch::class)]
#[UsesClass(KeywordChunkSearch::class)]
final class ChunkKeywordSearchTest extends TestCase {

	private IDBConnection&MockObject $db;

	private LoggerInterface&MockObject $logger;

	/**
	 * The statements the database was asked to run.
	 *
	 * @var list<array{sql: string, params: array<string, mixed>}>
	 */
	private array $statements = [];

	protected function setUp(): void {
		parent::setUp();
		$this->db     = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function onPostgres(array $rows): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$this->db->method('executeQuery')->willReturnCallback(function (string $sql, array $params = []) use ($rows): IResult {
			$this->statements[] = ['sql' => $sql, 'params' => $params];
			$result = $this->createMock(IResult::class);
			$result->method('fetchAll')->willReturn($rows);
			return $result;
		});
	}

	private function search(?string $stemming = null): ChunkKeywordSearch {
		$textSearch = null;
		if ($stemming !== null) {
			$textSearch = $this->createMock(TextSearchConfiguration::class);
			$textSearch->method('active')->willReturn($stemming);
		}

		return new ChunkKeywordSearch(db: $this->db, logger: $this->logger, textSearch: $textSearch);
	}

	public function testRankedSearchShapesEachRowAsAHitAndNamesAnArchiveMember(): void {
		$this->onPostgres([
			['id' => 1, 'source_type' => 'file', 'source_id' => 7, 'text_content' => 'jaarverslag', 'chunk_index' => 2, 'position_reference' => '{"member":"docs/a.pdf"}', 'score' => '0.75'],
			['id' => 2, 'source_type' => null, 'source_id' => 8, 'text_content' => 'verslag', 'chunk_index' => 0, 'position_reference' => null, 'score' => 0.25],
		]);

		$hits = $this->search()->search(search: new KeywordChunkSearch(query: 'verslag', limit: 3, filters: ['source_type' => 'file']));

		$this->assertCount(1, $this->statements);
		$sql = $this->statements[0]['sql'];
		$this->assertStringContainsString("to_tsvector('simple', text_content) @@ plainto_tsquery('simple', :query)", $sql);
		$this->assertStringContainsString('source_type = :sourceType', $sql);
		$this->assertStringContainsString('ORDER BY score DESC', $sql);
		$this->assertSame(['query' => 'verslag', 'sourceType' => 'file'], $this->statements[0]['params']);

		$this->assertSame(
			['entity_type' => 'file', 'entity_id' => '7', 'score' => 0.75, 'chunk_text' => 'jaarverslag', 'chunk_index' => 2, 'metadata' => ['member' => 'docs/a.pdf']],
			$hits[0]
		);
		$this->assertSame('file', $hits[1]['entity_type']);
		$this->assertSame([], $hits[1]['metadata']);
	}

	public function testAStemmingConfigurationAddsAStemmedArmToMatchAndRank(): void {
		$this->onPostgres([]);

		$this->search(stemming: 'dutch')->search(search: new KeywordChunkSearch(query: 'fietsen', limit: 5));

		$sql = $this->statements[0]['sql'];
		$this->assertStringContainsString("OR to_tsvector('dutch', text_content) @@ plainto_tsquery('dutch', :query))", $sql);
		$this->assertStringContainsString('GREATEST(ts_rank(', $sql);
	}

	public function testTheSimpleConfigurationAddsNoStemmedArm(): void {
		$this->onPostgres([]);

		$this->search(stemming: 'simple')->search(search: new KeywordChunkSearch(query: 'fietsen', limit: 5));

		$this->assertStringNotContainsString('GREATEST', $this->statements[0]['sql']);
	}

	public function testTermGroupsAreOredWithinAndAndedAcross(): void {
		$this->onPostgres([]);

		$this->search()->search(search: new KeywordChunkSearch(query: 'fiets lamp', limit: 5, termGroups: [['fiets', 'rijwiel'], ['lamp']]));

		$this->assertStringContainsString(
			"((plainto_tsquery('simple', :term0x0) || plainto_tsquery('simple', :term0x1)) && (plainto_tsquery('simple', :term1x0)))",
			$this->statements[0]['sql']
		);
		$this->assertSame(['term0x0' => 'fiets', 'term0x1' => 'rijwiel', 'term1x0' => 'lamp'], $this->statements[0]['params']);
	}

	public function testOffPostgresWithoutTheFallbackNothingRunsAndAWarningIsLogged(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$this->db->expects($this->never())->method('executeQuery');
		$this->db->expects($this->never())->method('getQueryBuilder');
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('Ranked keyword search unavailable'));

		$this->assertSame([], $this->search()->search(search: new KeywordChunkSearch(query: 'term', limit: 5)));
	}

	public function testAFailedRankedQueryIsAnsweredEmptyWithAWarning(): void {
		$this->db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$this->db->method('executeQuery')->willThrowException(new RuntimeException('relation missing'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('Keyword search query failed'), $this->callback(static fn (array $context): bool => $context['error'] === 'relation missing'));

		$this->assertSame([], $this->search()->search(search: new KeywordChunkSearch(query: 'term', limit: 5)));
	}
}
