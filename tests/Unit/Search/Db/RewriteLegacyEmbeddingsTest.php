<?php

/**
 * RewriteLegacyEmbeddings: legacy rows become JSON, the cursor resumes (#14265).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Db;

use OCA\OpenRegister\Search\Db\RewriteLegacyEmbeddings;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The repair step over a fake vectors table.
 */
class RewriteLegacyEmbeddingsTest extends TestCase {

	/** @var array<int, mixed> id => stored embedding */
	private array $table = [];

	/** @var array<string, string> */
	private array $config = [];

	/**
	 * Legacy rows are rewritten as JSON; JSON and unreadable rows are left; the cursor ends 'done'.
	 *
	 * @return void
	 */
	public function testLegacyRowsBecomeJsonAndTheTableIsMarkedDone(): void {
		$this->table = [
			3 => serialize([0.5, -1.0]),
			5 => '[1.0,0.0]',
			8 => 'garbage',
			9 => serialize([2.0]),
		];

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Rewrote 2 embedding(s) as JSON. All embeddings are JSON.');
		$this->step()->run($output);

		$this->assertSame([3 => '[0.5,-1.0]', 5 => '[1.0,0.0]', 8 => 'garbage', 9 => '[2.0]'], $this->table);
		$this->assertSame('done', $this->config[RewriteLegacyEmbeddings::CURSOR_KEY]);
	}//end testLegacyRowsBecomeJsonAndTheTableIsMarkedDone()

	/**
	 * A finished table is not scanned again.
	 *
	 * @return void
	 */
	public function testADoneTableIsLeftAlone(): void {
		$this->config[RewriteLegacyEmbeddings::CURSOR_KEY] = 'done';
		$this->table = [1 => serialize([1.0])];

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->step()->run($output);

		$this->assertSame([1 => serialize([1.0])], $this->table);
	}//end testADoneTableIsLeftAlone()

	/**
	 * A run resumes after the stored cursor.
	 *
	 * @return void
	 */
	public function testARunResumesAfterTheCursor(): void {
		$this->config[RewriteLegacyEmbeddings::CURSOR_KEY] = '4';
		$this->table = [2 => serialize([1.0]), 7 => serialize([3.0])];

		$this->step()->run($this->createMock(IOutput::class));

		$this->assertSame([2 => serialize([1.0]), 7 => '[3.0]'], $this->table);
	}//end testARunResumesAfterTheCursor()

	/**
	 * The step over the fake table and config.
	 *
	 * @return RewriteLegacyEmbeddings
	 */
	private function step(): RewriteLegacyEmbeddings {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default): string => $this->config[$key] ?? $default
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn(true);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());

		return new RewriteLegacyEmbeddings(db: $db, appConfig: $config);
	}//end step()

	/**
	 * A query builder that answers the step's select and update against $this->table.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$state = (object)['params' => [], 'set' => null, 'update' => false];
		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('gt')->willReturn('gt');
		$expr->method('eq')->willReturn('eq');
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value) use ($state): string {
				$state->params[] = $value;
				return ':p' . count($state->params);
			}
		);
		foreach (['select', 'from', 'where', 'orderBy', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('update')->willReturnCallback(
			function () use ($qb, $state): IQueryBuilder {
				$state->update = true;
				return $qb;
			}
		);
		$qb->method('set')->willReturnCallback(
			function (string $column, string $placeholder) use ($qb, $state): IQueryBuilder {
				$state->set = $placeholder;
				return $qb;
			}
		);
		$qb->method('executeQuery')->willReturnCallback(
			function () use ($state): IResult {
				$after = (int)$state->params[0];
				$rows = [];
				foreach ($this->table as $id => $embedding) {
					if ($id > $after) {
						$rows[] = ['id' => $id, 'embedding' => $embedding];
					}
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($rows);
				return $result;
			}
		);
		$qb->method('executeStatement')->willReturnCallback(
			function () use ($state): int {
				[$json, $id] = $state->params;
				$this->table[(int)$id] = $json;
				return 1;
			}
		);

		return $qb;
	}//end queryBuilder()
}//end class
