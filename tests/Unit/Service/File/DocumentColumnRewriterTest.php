<?php

/**
 * DocumentColumnRewriterTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentColumnRewriter;
use OCA\OpenRegister\Service\File\DocumentReferenceMap;
use OCA\OpenRegister\Service\File\DocumentStoreMoveContent;
use OCA\OpenRegister\Service\File\DocumentStoreMovePlatform;
use OCA\OpenRegister\Service\File\DocumentStoreObjects;
use OCA\OpenRegister\Service\File\DocumentVersions;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Share\IManager as IShareManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pointing the stored file and folder ids at the copies a document store move made.
 */
#[CoversClass(DocumentColumnRewriter::class)]
#[UsesClass(DocumentReferenceMap::class)]
#[UsesClass(DocumentStoreMoveContent::class)]
#[UsesClass(DocumentStoreMovePlatform::class)]
class DocumentColumnRewriterTest extends TestCase {

	/**
	 * The updates the rewriter ran, one entry per executed statement.
	 *
	 * @var array<int, array{table: string, column: string, set: array{0: mixed, 1: mixed}, where: array<int, array{0: string, 1: mixed, 2: mixed}>}>
	 */
	private array $statements = [];

	/**
	 * A rewriter over a database that holds only these tables, recording every update it is asked to run.
	 *
	 * @param array<int, string> $tables The tables that exist.
	 *
	 * @return DocumentColumnRewriter
	 */
	private function rewriter(array $tables): DocumentColumnRewriter {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturnCallback(
			static fn (string $table): bool => in_array($table, $tables, true)
		);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());

		$platform = new DocumentStoreMovePlatform(
			$this->createMock(IRootFolder::class),
			$this->createMock(IAppConfig::class),
			$db,
			$this->createMock(IShareManager::class),
			$this->createMock(ISystemTagObjectMapper::class)
		);
		$content  = new DocumentStoreMoveContent($this->createMock(DocumentVersions::class), $this->createMock(DocumentStoreObjects::class));

		return new DocumentColumnRewriter(content: $content, platform: $platform);
	}//end rewriter()

	/**
	 * A recorded equality condition as field, value and parameter type.
	 *
	 * @param string $encoded The condition the expression builder double returned.
	 *
	 * @return array{0: string, 1: mixed, 2: mixed}
	 */
	private static function condition(string $encoded): array {
		[$field, $parameter] = json_decode($encoded, true);
		[$value, $type]      = json_decode((string)$parameter, true);

		return [$field, $value, $type];
	}//end condition()

	/**
	 * A query builder that records the update it is given when it executes.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$statement = ['table' => '', 'column' => '', 'set' => [null, null], 'where' => []];
		$expr      = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			static fn (string $field, mixed $value): string => json_encode([$field, $value])
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static fn (mixed $value, mixed $type=null): string => json_encode([$value, $type])
		);
		$qb->method('update')->willReturnCallback(
			function (string $table) use ($qb, &$statement): IQueryBuilder {
				$statement['table'] = $table;
				return $qb;
			}
		);
		$qb->method('set')->willReturnCallback(
			function (string $column, mixed $value) use ($qb, &$statement): IQueryBuilder {
				$statement['column'] = $column;
				$statement['set']    = json_decode((string)$value, true);
				return $qb;
			}
		);
		$qb->method('where')->willReturnCallback(
			function (mixed $condition) use ($qb, &$statement): IQueryBuilder {
				$statement['where'][] = self::condition(encoded: (string)$condition);
				return $qb;
			}
		);
		$qb->method('andWhere')->willReturnCallback(
			function (mixed $condition) use ($qb, &$statement): IQueryBuilder {
				$statement['where'][] = self::condition(encoded: (string)$condition);
				return $qb;
			}
		);
		$qb->method('executeStatement')->willReturnCallback(
			function () use (&$statement): int {
				$this->statements[] = $statement;
				return 1;
			}
		);

		return $qb;
	}//end queryBuilder()

	public function testAFileIdIsRewrittenAsAnIntegerInTheColumnsThatHoldFileIds(): void {
		$this->rewriter(tables: ['openregister_file_texts'])->rewrite(copy: ['moved' => [10 => 20], 'kinds' => [10 => DocumentReferenceMap::KIND_FILE]]);

		$this->assertCount(1, $this->statements);
		$this->assertSame('openregister_file_texts', $this->statements[0]['table']);
		$this->assertSame('file_id', $this->statements[0]['column']);
		$this->assertSame([20, IQueryBuilder::PARAM_INT], $this->statements[0]['set']);
		$this->assertSame([['file_id', 10, IQueryBuilder::PARAM_INT]], $this->statements[0]['where']);
	}//end testAFileIdIsRewrittenAsAnIntegerInTheColumnsThatHoldFileIds()

	public function testAFolderIdIsRewrittenAsAStringInTheFolderColumns(): void {
		$this->rewriter(tables: ['openregister_objects'])->rewrite(copy: ['moved' => [5 => 6], 'kinds' => [5 => DocumentReferenceMap::KIND_FOLDER]]);

		$this->assertCount(1, $this->statements);
		$this->assertSame('openregister_objects', $this->statements[0]['table']);
		$this->assertSame('folder', $this->statements[0]['column']);
		$this->assertSame(['6', IQueryBuilder::PARAM_STR], $this->statements[0]['set']);
		$this->assertSame([['folder', '5', IQueryBuilder::PARAM_STR]], $this->statements[0]['where']);
	}//end testAFolderIdIsRewrittenAsAStringInTheFolderColumns()

	public function testATableThatDoesNotExistIsLeftAlone(): void {
		$kinds = [10 => DocumentReferenceMap::KIND_FILE, 5 => DocumentReferenceMap::KIND_FOLDER];
		$this->rewriter(tables: [])->rewrite(copy: ['moved' => [10 => 20, 5 => 6], 'kinds' => $kinds]);

		$this->assertSame([], $this->statements);
	}//end testATableThatDoesNotExistIsLeftAlone()

	public function testAnIdOfTheOtherKindIsNotRewrittenInAColumn(): void {
		$this->rewriter(tables: ['openregister_file_texts'])->rewrite(copy: ['moved' => [5 => 6], 'kinds' => [5 => DocumentReferenceMap::KIND_FOLDER]]);

		$this->assertSame([], $this->statements);
	}//end testAnIdOfTheOtherKindIsNotRewrittenInAColumn()

	public function testAnIdWithoutAKindIsNotRewritten(): void {
		$this->rewriter(tables: ['openregister_file_texts', 'openregister_objects'])->rewrite(copy: ['moved' => [7 => 8], 'kinds' => []]);

		$this->assertSame([], $this->statements);
	}//end testAnIdWithoutAKindIsNotRewritten()

	public function testAColumnWithAFilterOnlyRewritesTheRowsThatMatchIt(): void {
		$this->rewriter(tables: ['openregister_chunks'])->rewrite(copy: ['moved' => [10 => 20], 'kinds' => [10 => DocumentReferenceMap::KIND_FILE]]);

		$this->assertCount(1, $this->statements);
		$this->assertSame('source_id', $this->statements[0]['column']);
		$this->assertSame(
			[['source_id', 10, IQueryBuilder::PARAM_INT], ['source_type', 'file', IQueryBuilder::PARAM_STR]],
			$this->statements[0]['where']
		);
	}//end testAColumnWithAFilterOnlyRewritesTheRowsThatMatchIt()

	public function testEveryMovedIdIsRewrittenInEveryColumnOfItsKind(): void {
		$kinds = [1 => DocumentReferenceMap::KIND_FILE, 3 => DocumentReferenceMap::KIND_FILE];
		$this->rewriter(tables: ['openregister_custody'])->rewrite(copy: ['moved' => [1 => 2, 3 => 4], 'kinds' => $kinds]);

		// The custody table carries two file columns, so each of the two ids is rewritten twice.
		$this->assertCount(4, $this->statements);
		$columns = array_map(static fn (array $statement): string => $statement['column'], $this->statements);
		$this->assertSame(['original_file_id', 'original_file_id', 'copy_file_id', 'copy_file_id'], $columns);
	}//end testEveryMovedIdIsRewrittenInEveryColumnOfItsKind()
}//end class
