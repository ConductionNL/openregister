<?php

/**
 * Rewrites PHP-serialized embeddings in openregister_vectors as JSON (#14265).
 *
 * Reads still accept the legacy format (EmbeddingCodec), so this step only
 * moves the stored data onto the documented contract. It works in id order
 * for up to two minutes per run and remembers where it stopped, so a large
 * table is finished over later upgrades without blocking one. Idempotent: a
 * JSON row is left alone, and a finished table is not scanned again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Search\Db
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

namespace OCA\OpenRegister\Search\Db;

use OCA\OpenRegister\Search\Service\Vectorization\EmbeddingCodec;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Converts legacy embeddings in batches, resuming from a stored id cursor.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
class RewriteLegacyEmbeddings implements IRepairStep {

	/**
	 * App config key: the last vector id checked, or 'done'.
	 */
	public const CURSOR_KEY = 'embedding_json_cursor';

	private const BATCH = 200;

	private const BUDGET_SECONDS = 120.0;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db        The database.
	 * @param IAppConfig    $appConfig Holds the cursor.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 */
	#[\Override]
	public function getName(): string {
		return 'Store OpenRegister embeddings as JSON';
	}//end getName()

	/**
	 * Convert legacy rows until the table is done or the budget is spent.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$cursor = $this->appConfig->getValueString('openregister', self::CURSOR_KEY, '0');
		if ($cursor === 'done' || $this->db->tableExists('openregister_vectors') === false) {
			return;
		}

		try {
			$outcome = $this->convert(afterId: (int)$cursor, budget: self::BUDGET_SECONDS);
		} catch (Throwable $e) {
			$output->warning('Embeddings could not be rewritten as JSON now (' . $e->getMessage() . '); the next upgrade retries. Both formats are read.');
			return;
		}

		$this->recordProgress(output: $output, outcome: $outcome);
	}//end run()

	/**
	 * Store where the next upgrade continues, and say how far this one got.
	 *
	 * @param IOutput                        $output  The repair output.
	 * @param array{0: int, 1: int, 2: bool} $outcome Rows rewritten, last id checked, whether the table is done.
	 *
	 * @return void
	 */
	private function recordProgress(IOutput $output, array $outcome): void {
		[$rewritten, $last, $complete] = $outcome;
		$cursor = (string)$last;
		$suffix = ' The next upgrade continues after vector '.$last.'; both formats are read until then.';
		if ($complete === true) {
			$cursor = 'done';
			$suffix = ' All embeddings are JSON.';
		}

		$this->appConfig->setValueString('openregister', self::CURSOR_KEY, $cursor);
		$output->info(sprintf('Rewrote %d embedding(s) as JSON.', $rewritten) . $suffix);
	}//end recordProgress()

	/**
	 * Convert rows after an id until none are left or the budget is spent.
	 *
	 * @param int   $afterId Only rows with a larger id.
	 * @param float $budget  Seconds to spend.
	 *
	 * @return array{0: int, 1: int, 2: bool} Rows rewritten, last id checked, whether the table is done.
	 */
	public function convert(int $afterId, float $budget): array {
		$deadline = microtime(true) + $budget;
		$rewritten = 0;
		do {
			$rows = $this->batch(afterId: $afterId);
			foreach ($rows as $row) {
				$afterId = (int)$row['id'];
				$rewritten += $this->rewriteRow(id: $afterId, stored: $row['embedding']);
			}

			if (count($rows) < self::BATCH) {
				return [$rewritten, $afterId, true];
			}
		} while (microtime(true) < $deadline);

		return [$rewritten, $afterId, false];
	}//end convert()

	/**
	 * The next rows in id order.
	 *
	 * @param int $afterId Only rows with a larger id.
	 *
	 * @return array<int, array<string, mixed>> Rows with id and embedding.
	 */
	private function batch(int $afterId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'embedding')
			->from('openregister_vectors')
			->where($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults(self::BATCH);
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end batch()

	/**
	 * Rewrite one row when it holds a readable legacy embedding.
	 *
	 * @param int   $id     The vector id.
	 * @param mixed $stored The stored column value.
	 *
	 * @return int 1 when rewritten, else 0 (JSON already, or unreadable: left for the search to skip and log).
	 */
	private function rewriteRow(int $id, mixed $stored): int {
		if (is_resource($stored) === true) {
			$stored = stream_get_contents($stored);
		}

		if (EmbeddingCodec::isLegacyValue(stored: $stored) === false) {
			return 0;
		}

		$embedding = EmbeddingCodec::decode(stored: $stored);
		if ($embedding === null) {
			return 0;
		}

		$this->writeJson(id: $id, embedding: $embedding);

		return 1;
	}//end rewriteRow()

	/**
	 * Store one embedding as JSON.
	 *
	 * @param int          $id        The vector id.
	 * @param array<mixed> $embedding The decoded embedding.
	 *
	 * @return void
	 */
	private function writeJson(int $id, array $embedding): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('openregister_vectors')
			->set('embedding', $qb->createNamedParameter(EmbeddingCodec::encode(embedding: $embedding), IQueryBuilder::PARAM_LOB))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}//end writeJson()
}//end class
