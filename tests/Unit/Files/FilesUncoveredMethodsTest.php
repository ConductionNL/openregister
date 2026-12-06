<?php

/**
 * FilesUncoveredMethodsTest
 *
 * The public methods in lib/Files that no test executed, measured with pcov
 * over every test that names the module (6383 tests):
 * FileChunkSearch::searchFileChunks and ::fileIdsWithChunks,
 * FileMapper::depublishFile, ObjectFileMoveCounts::sentence and
 * NoteService::countNotesForObject.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Files\Db\FileChunkSearch;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Files\Repair\ObjectFileMoveCounts;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * Chunk search scoped to files, chunked-file lookup, share depublication and the move tally sentence.
 */
class FilesUncoveredMethodsTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Log lines.
	 *
	 * @var array<int, string>
	 */
	private array $logLines = [];

	/**
	 * A recording connection on the given platform, with an empty log.
	 *
	 * @param bool $postgres Whether the platform is PostgreSQL.
	 *
	 * @return IDBConnection
	 */
	private function database(bool $postgres = false): IDBConnection {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$db->method('escapeLikeParameter')->willReturnCallback(static fn (string $value): string => addcslashes($value, '\\_%'));
		$platform = MySQLPlatform::class;
		if ($postgres === true) {
			$platform = PostgreSQLPlatform::class;
		}

		$db->method('getDatabasePlatform')->willReturn($this->createMock($platform));

		return $db;
	}//end database()

	/**
	 * A logger that keeps its lines.
	 *
	 * @return AbstractLogger
	 */
	private function logger(): AbstractLogger {
		return new class($this->logLines) extends AbstractLogger {
			/**
			 * Collects lines.
			 *
			 * @param array $lines The shared list.
			 */
			public function __construct(private array &$lines) {
			}//end __construct()

			/**
			 * Record one line.
			 *
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = (string) $level . ' ' . (string) $message;
			}//end log()
		};
	}//end logger()

	/**
	 * The recorded calls, one per line.
	 *
	 * @return string
	 */
	private function log(): string {
		return implode("\n", $this->queryLog);
	}//end log()

	/**
	 * Outside PostgreSQL the search is a case-insensitive substring match on the given files, oldest chunk first.
	 *
	 * @return void
	 */
	public function testSearchOutsidePostgresIsAnUnrankedSubstringMatch(): void {
		$search = new FileChunkSearch($this->database(), $this->logger());
		$this->queuedRows = [[
			['source_id' => '7', 'text_content' => 'het besluit'],
			['source_id' => 9, 'text_content' => null],
			['source_id' => 7, 'text_content' => 2026],
		]];

		$hits = $search->searchFileChunks('  besluit_1 ', [7, '9', 'x', 0, -3, 7], 0);

		$this->assertSame(
			[
				['fileId' => 7, 'rank' => 0.0, 'text' => 'het besluit'],
				['fileId' => 9, 'rank' => 0.0, 'text' => ''],
				['fileId' => 7, 'rank' => 0.0, 'text' => '2026'],
			],
			$hits
		);
		$log = $this->log();
		$this->assertStringContainsString('eq(source_type, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = file', $log);
		$this->assertStringContainsString('in(source_id, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = [7,9]', $log);
		$this->assertStringContainsString('iLike(text_content, :p3, NULL)', $log);
		$this->assertStringContainsString(':p3 = %besluit\\_1%', $log);
		$this->assertStringContainsString('orderBy(id, ASC)', $log);
		$this->assertStringContainsString('setMaxResults(1)', $log);
	}//end testSearchOutsidePostgresIsAnUnrankedSubstringMatch()

	/**
	 * On PostgreSQL the search is ranked full text over the given files, best first, with the words bound.
	 *
	 * @return void
	 */
	public function testSearchOnPostgresIsRankedFullText(): void {
		$db = $this->database(true);
		$sent = [];
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([['source_id' => 4, 'text_content' => 'zaak', 'score' => '0.75']]);
		$db->method('executeQuery')->willReturnCallback(
			static function (string $sql, array $params) use (&$sent, $result): IResult {
				$sent[] = [$sql, $params];
				return $result;
			}
		);
		$search = new FileChunkSearch($db, $this->logger());

		$hits = $search->searchFileChunks('zaak', [4, 5], 3);

		$this->assertSame([['fileId' => 4, 'rank' => 0.75, 'text' => 'zaak']], $hits);
		$this->assertCount(1, $sent);
		$this->assertSame(['query' => 'zaak'], $sent[0][1]);
		$this->assertStringContainsString("source_id IN (4,5)", $sent[0][0]);
		$this->assertStringContainsString('ORDER BY score DESC', $sent[0][0]);
		$this->assertStringContainsString('LIMIT 3', $sent[0][0]);
		$this->assertStringContainsString('*PREFIX*openregister_chunks', $sent[0][0]);
		$this->assertSame('', $this->log(), 'no substring query on PostgreSQL');
	}//end testSearchOnPostgresIsRankedFullText()

	/**
	 * No words or no usable file ids search nothing.
	 *
	 * @return void
	 */
	public function testSearchWithoutWordsOrFilesReadsNothing(): void {
		$search = new FileChunkSearch($this->database(), $this->logger());

		$this->assertSame([], $search->searchFileChunks('   ', [1], 5));
		$this->assertSame([], $search->searchFileChunks('zaak', ['x', 0], 5));
		$this->assertSame('', $this->log());
	}//end testSearchWithoutWordsOrFilesReadsNothing()

	/**
	 * A failing search is logged and answers no hits.
	 *
	 * @return void
	 */
	public function testAFailingSearchIsLoggedAndEmpty(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('db gone'));
		$search = new FileChunkSearch($db, $this->logger());

		$this->assertSame([], $search->searchFileChunks('zaak', [1], 5));
		$this->assertSame(['warning [FileChunkSearch] Scoped file content search failed; returning empty result'], $this->logLines);
	}//end testAFailingSearchIsLoggedAndEmpty()

	/**
	 * The files that have chunks, distinct, as integers, among the given ids.
	 *
	 * @return void
	 */
	public function testFileIdsWithChunksAreDistinctIntegers(): void {
		$search = new FileChunkSearch($this->database(), $this->logger());
		$this->queuedRows = [['7', 9, '7']];

		$this->assertSame([7, 9], $search->fileIdsWithChunks([7, 9, 'nope']));
		$log = $this->log();
		$this->assertStringContainsString('selectDistinct(source_id)', $log);
		$this->assertStringContainsString(':p1 = file', $log);
		$this->assertStringContainsString('in(source_id, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = [7,9]', $log);
	}//end testFileIdsWithChunksAreDistinctIntegers()

	/**
	 * No usable ids read nothing; files without chunks give none.
	 *
	 * @return void
	 */
	public function testFileIdsWithChunksOfNothingReadsNothing(): void {
		$search = new FileChunkSearch($this->database(), $this->logger());

		$this->assertSame([], $search->fileIdsWithChunks(['a', 0]));
		$this->assertSame('', $this->log());

		$this->queuedRows = [[]];
		$this->assertSame([], $search->fileIdsWithChunks([3]), 'files without chunks');
	}//end testFileIdsWithChunksOfNothingReadsNothing()

	/**
	 * Depublishing deletes the file's public link shares only and reports the count.
	 *
	 * @return void
	 */
	public function testDepublishDeletesOnlyPublicLinkShares(): void {
		$mapper = new FileMapper($this->database(), $this->createMock(ShareUrlBuilder::class));

		$this->assertSame(['deleted_shares' => 1, 'file_id' => 42], $mapper->depublishFile(42));
		$log = $this->log();
		$this->assertStringContainsString('delete(share', $log);
		$this->assertStringContainsString('eq(file_source, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = 42, 1', $log);
		$this->assertStringContainsString('eq(share_type, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = 3, 1', $log);
		$this->assertStringContainsString('executeStatement()', $log);
	}//end testDepublishDeletesOnlyPublicLinkShares()

	/**
	 * The move tally reads as one sentence in a fixed order.
	 *
	 * @return void
	 */
	public function testMoveCountsReadAsASentence(): void {
		$this->assertSame(
			'2 folders moved, 5 files moved, 1 published links re-owned, 3 left where they are',
			(new ObjectFileMoveCounts())->sentence(['foldersLeft' => 3, 'sharesReowned' => 1, 'filesMoved' => 5, 'foldersMoved' => 2])
		);
	}//end testMoveCountsReadAsASentence()
}//end class
