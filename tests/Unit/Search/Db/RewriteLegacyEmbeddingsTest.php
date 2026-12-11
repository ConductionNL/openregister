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

	/** Whether the select fails. */
	private bool $failRead = false;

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
	 * The step names itself in the upgrade output.
	 *
	 * @return void
	 */
	public function testTheStepHasAName(): void {
		$this->assertSame('Store OpenRegister embeddings as JSON', $this->step()->getName());
	}//end testTheStepHasAName()

	/**
	 * A failing read is a warning, and the cursor is left for the next upgrade.
	 *
	 * @return void
	 */
	public function testAFailedReadWarnsAndKeepsTheCursor(): void {
		$this->config[RewriteLegacyEmbeddings::CURSOR_KEY] = '4';
		$this->failRead = true;

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with(
			'Embeddings could not be rewritten as JSON now (database gone); the next upgrade retries. Both formats are read.'
		);
		$output->expects($this->never())->method('info');
		$this->step()->run($output);

		$this->assertSame('4', $this->config[RewriteLegacyEmbeddings::CURSOR_KEY]);
	}//end testAFailedReadWarnsAndKeepsTheCursor()

	/**
	 * A full batch with the budget spent stops there and reports the table as not done.
	 *
	 * @return void
	 */
	public function testASpentBudgetStopsAfterAFullBatch(): void {
		for ($id = 1; $id <= 250; $id++) {
			$this->table[$id] = serialize([(float)$id]);
		}

		[$rewritten, $last, $complete] = $this->step()->convert(afterId: 0, budget: 0.0);

		$this->assertSame([200, 200, false], [$rewritten, $last, $complete]);
		$this->assertSame('[200.0]', $this->table[200]);
		$this->assertSame(serialize([201.0]), $this->table[201], 'rows after the batch wait for the next run');
	}//end testASpentBudgetStopsAfterAFullBatch()

	/**
	 * A stream column is read before it is checked; a legacy-looking value that does not unserialize is left.
	 *
	 * @return void
	 */
	public function testAStreamIsReadAndAnUnreadableLegacyValueIsLeft(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, serialize([4.0, 2.0]));
		rewind($stream);
		$this->table = [1 => $stream, 2 => 'a:2:{broken'];

		$this->assertSame([1, 2, true], $this->step()->convert(afterId: 0, budget: 60.0));
		$this->assertSame('[4.0,2.0]', $this->table[1]);
		$this->assertSame('a:2:{broken', $this->table[2]);
	}//end testAStreamIsReadAndAnUnreadableLegacyValueIsLeft()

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
		$state = (object)['params' => [], 'set' => null, 'update' => false, 'limit' => null];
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
		$qb->method('setMaxResults')->willReturnCallback(
			function (?int $limit) use ($qb, $state): IQueryBuilder {
				$state->limit = $limit;
				return $qb;
			}
		);
		foreach (['select', 'from', 'where', 'orderBy'] as $fluent) {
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
				if ($this->failRead === true) {
					throw new \RuntimeException('database gone');
				}

				$after = (int)$state->params[0];
				$rows = [];
				foreach ($this->table as $id => $embedding) {
					if ($id > $after) {
						$rows[] = ['id' => $id, 'embedding' => $embedding];
					}
				}

				if ($state->limit !== null) {
					$rows = array_slice($rows, 0, $state->limit);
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
