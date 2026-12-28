<?php

/**
 * ObjectVectorizer: vectorizes objects in pages through the registered object strategy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectVectorizerInterface;

/**
 * Vectorizes one page of objects through VectorizationService's 'object'
 * strategy and counts the objects a run over a set of views covers.
 *
 * The count is scoped exactly as the strategy reads its pages: from the
 * database, without RBAC or multitenancy (the endpoints are admin-only), and
 * with the views as a required bound, so a view that cannot be applied fails
 * instead of counting every object.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
final class ObjectVectorizer implements ObjectVectorizerInterface {

	/**
	 * Constructor.
	 *
	 * @param VectorizationServiceInterface $vectorization The batch vectorizer with the object strategy.
	 * @param ObjectOperationsInterface     $objects       The object search the count runs on.
	 */
	public function __construct(
		private readonly VectorizationServiceInterface $vectorization,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * Vectorize one page of objects.
	 *
	 * @param array|null                            $views The view ids to limit the run to, null for every object
	 * @param array{batchSize: int, offset: int} $page  The number of objects in the page, and the number of
	 *                                                  objects earlier pages covered
	 *
	 * @return array{processed: int, vectorized: int, failed: int, errors: array} The counts of the page
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function vectorizeObjects(?array $views, array $page): array {
		$result = $this->vectorization->vectorizeBatch(
			'object',
			[
				'views' => $views,
				'batch_size' => max(1, $page['batchSize']),
				'offset' => max(0, $page['offset']),
			]
		);

		return self::summaryOf(result: $result);
	}//end vectorizeObjects()

	/**
	 * The run's counts and errors, from the batch result.
	 *
	 * @param array<string, mixed> $result The batch result.
	 *
	 * @return array{processed: int, vectorized: int, failed: int, errors: array}
	 */
	private static function summaryOf(array $result): array {
		return [
			'processed' => (int)($result['total_entities'] ?? 0),
			'vectorized' => (int)($result['vectorized'] ?? 0),
			'failed' => (int)($result['failed'] ?? 0),
			'errors' => (array)($result['errors'] ?? []),
		];
	}//end summaryOf()

	/**
	 * The number of objects a run over the views covers.
	 *
	 * @param array|null $views The view ids to limit the count to, null for every object
	 *
	 * @return int The number of objects
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function countObjects(?array $views): int {
		$count = $this->objects->searchObjects(
			query: [
				'_count' => true,
				'_source' => 'database',
			],
			_rbac: false,
			_multitenancy: false,
			// The view guard binds only when views are named: null is every object.
			options: new SearchOptions(views: $views, viewScopeRequired: empty($views) === false)
		);

		if (is_int($count) === true) {
			return $count;
		}

		return count($count);
	}//end countObjects()
}//end class
