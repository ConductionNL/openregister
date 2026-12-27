<?php

/**
 * OpenRegister ObjectsChunkSearch
 *
 * The unified search provider searches its schemas in chunks, so one query
 * never names hundreds of schemas. This class runs a page window over those
 * chunks, keeps going when one chunk fails, and merges the rows into one page
 * in the pipeline's order (declared order date first, then the row's own
 * dates). The log lines keep the provider's prefix.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;

/**
 * Searches a page over schema chunks and merges the rows.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class ObjectsChunkSearch {
	/**
	 * The object service, resolved on first use.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Bundle the collaborators.
	 *
	 * @param ContainerInterface    $container The container the object service is resolved from.
	 * @param ObjectsProviderOutput $output    The logger and the order-date declarations.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectsProviderOutput $output,
	) {
	}//end __construct()

	/**
	 * The object service for search operations.
	 *
	 * @return ObjectOperationsInterface The object service.
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->objectService ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * Run the pipeline search per schema chunk and merge the pages.
	 *
	 * One chunk pages inside the pipeline, exactly as before. Several
	 * chunks each answer the head of their OWN ordering up to the end of
	 * the requested page, because the page boundary only exists after the
	 * merge; the merge re-sorts the combined head the way the pipeline
	 * orders a cross-schema page (`_search_score DESC, _uuid ASC`, which
	 * reaches the rendered row as `@self.relevance` and `@self.id`) and
	 * slices the page out of it. The pipeline caps one call at its maximum
	 * page size, so a merged page whose end lies beyond that cap is served
	 * from a truncated head; at 25 entries per page that is page 41.
	 *
	 * A chunk that throws is logged at ERROR level with the schema ids it
	 * spanned and skipped. The other chunks still answer.
	 *
	 * @param ListQuery              $query        The page window (limit, offset); its filters are the pipeline
	 *                                             query without limit, offset or schema list.
	 * @param array<int, int[]|null> $schemaChunks Schema-id chunks; a null chunk means the query already names its schema.
	 *
	 * @return array{results: array<int, mixed>, total: int} The page rows in pipeline order, and the summed total.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function searchChunks(ListQuery $query, array $schemaChunks): array {
		$chunkCount = count($schemaChunks);
		$searched = $this->searchEachChunk(fetch: $this->fetchWindow(query: $query, chunkCount: $chunkCount), schemaChunks: $schemaChunks);
		if ($chunkCount === 1) {
			return $searched;
		}

		return ['results' => $this->mergedPage(rows: $searched['results'], query: $query), 'total' => $searched['total']];
	}//end searchChunks()

	/**
	 * Every chunk's rows, in chunk order, and the summed total.
	 *
	 * @param ListQuery              $fetch        The window each chunk is asked for.
	 * @param array<int, int[]|null> $schemaChunks Schema-id chunks.
	 *
	 * @return array{results: array<int, mixed>, total: int} The rows and the total.
	 */
	private function searchEachChunk(ListQuery $fetch, array $schemaChunks): array {
		$chunkCount = count($schemaChunks);
		$rows = [];
		$total = 0;

		foreach ($schemaChunks as $index => $chunk) {
			$page = $this->searchChunk(
				chunkQuery: $this->chunkQuery(fetch: $fetch, chunk: $chunk),
				where: ['chunk' => ($index + 1), 'chunks' => $chunkCount, 'schemas' => $chunk]
			);
			$rows = array_merge($rows, array_values($page['results'] ?? []));

			$total += (int)($page['total'] ?? 0);
		}

		return ['results' => $rows, 'total' => $total];
	}//end searchEachChunk()

	/**
	 * The window each chunk is asked for.
	 *
	 * One chunk pages inside the pipeline: it is asked for the page itself.
	 * Several chunks each answer the head of their own ordering up to the end
	 * of the requested page, because the page boundary only exists after the
	 * merge.
	 *
	 * @param ListQuery $query      The requested page.
	 * @param int       $chunkCount How many chunks the search fans out over.
	 *
	 * @return ListQuery The window each chunk is asked for.
	 */
	private function fetchWindow(ListQuery $query, int $chunkCount): ListQuery {
		if ($chunkCount === 1) {
			return $query;
		}

		return new ListQuery(limit: (($query->offset ?? 0) + $query->limit), offset: 0, filters: $query->filters);
	}//end fetchWindow()

	/**
	 * The pipeline query for one schema chunk.
	 *
	 * @param ListQuery      $fetch The window the chunk is asked for, with the pipeline query as its filters.
	 * @param array<int>|null $chunk The schema ids of the chunk; null means the query already names its schema.
	 *
	 * @return array<string, mixed> The pipeline query.
	 */
	private function chunkQuery(ListQuery $fetch, ?array $chunk): array {
		$chunkQuery = $fetch->filters;
		if ($chunk !== null) {
			$chunkQuery['@self']['schema'] = $chunk;
		}

		$chunkQuery['_limit'] = $fetch->limit;
		$chunkQuery['_offset'] = ($fetch->offset ?? 0);

		return $chunkQuery;
	}//end chunkQuery()

	/**
	 * Run the pipeline search for one chunk; a chunk that throws answers nothing.
	 *
	 * The failure is logged at ERROR level with the schema ids the chunk
	 * spanned, so a broken table is a gap in the page, never a silent "no
	 * results" for the whole section.
	 *
	 * @param array<string, mixed> $chunkQuery The pipeline query for the chunk.
	 * @param array<string, mixed> $where      The log context naming the chunk (chunk, chunks, schemas).
	 *
	 * @return array<string, mixed> The pipeline page, or an empty array when the chunk failed.
	 */
	private function searchChunk(array $chunkQuery, array $where): array {
		try {
			return $this->objects()->searchObjectsPaginated(query: $chunkQuery, _rbac: true, _multitenancy: true);
		} catch (\Throwable $e) {
			$this->output->logger->error(
				'[ObjectsProvider] OpenRegister search failed for schema chunk {chunk} of {chunks}; the other chunks still answer: {error}',
				array_merge($where, ['error' => $e->getMessage(), 'exception' => $e])
			);

			return [];
		}
	}//end searchChunk()

	/**
	 * Re-sort the merged chunk heads the way the pipeline orders a page, and slice the page out.
	 *
	 * @param array<int, mixed> $rows  The rows of every chunk head.
	 * @param ListQuery         $query The requested page.
	 *
	 * @return array<int, mixed> The page rows.
	 */
	private function mergedPage(array $rows, ListQuery $query): array {
		usort($rows, fn (mixed $a, mixed $b): int => $this->compareRows(a: $a, b: $b));

		return array_slice($rows, ($query->offset ?? 0), $query->limit);
	}//end mergedPage()

	/**
	 * Order two result rows the way the pipeline orders a cross-schema page.
	 *
	 * Relevance descending, then the ordering date the row's schema declares
	 * (newest first, a row without one after those with one), then uuid
	 * ascending as the stable tiebreaker. A schema that declares no date
	 * leaves its rows ordered exactly as before.
	 *
	 * @param mixed $a A rendered row (array) or an ObjectEntity.
	 * @param mixed $b A rendered row (array) or an ObjectEntity.
	 *
	 * @return int Negative when $a sorts first, positive when $b does.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function compareRows(mixed $a, mixed $b): int {
		[$scoreA, $uuidA] = $this->orderKey(row: $a);
		[$scoreB, $uuidB] = $this->orderKey(row: $b);
		if ($scoreA !== $scoreB) {
			return $scoreB <=> $scoreA;
		}

		$dateA = $this->declaredOrderDate(row: $a);
		$dateB = $this->declaredOrderDate(row: $b);
		if ($dateA !== $dateB) {
			return (($dateB ?? PHP_INT_MIN) <=> ($dateA ?? PHP_INT_MIN));
		}

		return strcmp($uuidA, $uuidB);
	}//end compareRows()

	/**
	 * The ordering date a row's schema declares, as a timestamp, or null.
	 *
	 * @param mixed $row A rendered row (array) or an ObjectEntity.
	 *
	 * @return int|null The timestamp, or null when the schema declares none or the row has none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-schema-declares-its-result-title-subline-and-ordering-date-req-psp-002
	 */
	private function declaredOrderDate(mixed $row): ?int {
		if ($this->output->declarations === null) {
			return null;
		}

		if ($row instanceof ObjectEntity) {
			$row = $row->jsonSerialize();
		}

		$schemaId = self::rowSchemaId(row: $row);
		if ($schemaId === null) {
			return null;
		}

		return $this->output->declarations->orderDate(schemaId: $schemaId, object: $row);
	}//end declaredOrderDate()

	/**
	 * The schema id under a rendered row's `@self`, or null when the row carries none.
	 *
	 * @param mixed $row A rendered row.
	 *
	 * @return int|null The schema id.
	 */
	private static function rowSchemaId(mixed $row): ?int {
		if (is_array($row) === false) {
			return null;
		}

		$self = $row['@self'] ?? [];
		if (is_array($self) === false) {
			return null;
		}

		$schema = ($self['schema'] ?? null);
		if (is_numeric($schema) === false) {
			return null;
		}

		return (int)$schema;
	}//end rowSchemaId()

	/**
	 * The (relevance, uuid) pair a row is ordered on.
	 *
	 * @param mixed $row A rendered row (array) or an ObjectEntity.
	 *
	 * @return array{0: float, 1: string} Relevance (0 when absent) and uuid ('' when absent).
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function orderKey(mixed $row): array {
		if ($row instanceof ObjectEntity) {
			return [(float)($row->getRelevance() ?? 0), (string)($row->getUuid() ?? '')];
		}

		if (is_array($row) === false) {
			return [0.0, ''];
		}

		return $this->rowOrderKey(row: $row);
	}//end orderKey()

	/**
	 * The order key of a row array: its relevance and id, read from `@self` first.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array{0: float, 1: string} The relevance and the id.
	 */
	private function rowOrderKey(array $row): array {
		$self = $row['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		$score = $self['relevance'] ?? $row['relevance'] ?? 0;
		$uuid  = $self['id'] ?? $row['id'] ?? $self['uuid'] ?? '';

		return [(float)$score, (string)$uuid];
	}//end rowOrderKey()
}//end class
