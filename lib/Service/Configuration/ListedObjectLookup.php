<?php

/**
 * Finds the stored object a listed seed was imported as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;

/**
 * Looks a listed (`components.objects`) seed up by register, schema and slug.
 *
 * The search ignores RBAC and multitenancy, as everywhere in the trusted
 * import path, and asks for one result. Every step is logged at debug level.
 *
 * Moved out of ImportHandler unchanged, log lines included.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ListedObjectLookup
{

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Searches the stored objects.
	 * @param LoggerInterface           $logger        The logger.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * The stored object with a listed object's register, schema and slug, or null.
	 *
	 * The search bypasses RBAC and multitenancy so an object is found whatever
	 * the organisation context, which keeps an import from creating a
	 * duplicate with the same UUID.
	 *
	 * @param ListedSeed $seed The listed object's target.
	 *
	 * @return mixed The stored object (an array or ObjectEntity), or null.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function existingListedObject(ListedSeed $seed): mixed {
		$search = $this->listedObjectSearch(seed: $seed);
		$results = $this->objectService->searchObjects(query: $search, _rbac: false, _multitenancy: false);
		if ($this->loggedResultCount(results: $results) > 0) {
			return $results[0];
		}

		$this->logNoExistingListedObject(seed: $seed);
		return null;
	}//end existingListedObject()

	/**
	 * How many objects a listed-object search found, logged.
	 *
	 * @param mixed $results The search answer: a list of objects, or anything else for none.
	 *
	 * @return int The number of objects found.
	 */
	private function loggedResultCount(mixed $results): int {
		$resultCount = 0;
		if (is_array($results) === true) {
			$resultCount = count($results);
		}

		$this->logger->debug(
			message: "[ImportHandler] Found $resultCount results",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return $resultCount;
	}//end loggedResultCount()

	/**
	 * Log that a listed object has no stored counterpart yet, so it will be created.
	 *
	 * Debug: fires once PER OBJECT during an import, and says only that the
	 * normal path was taken. The import's per-phase summaries are the
	 * info-level story.
	 *
	 * @param ListedSeed $seed The listed object's target.
	 *
	 * @return void
	 */
	private function logNoExistingListedObject(ListedSeed $seed): void {
		$this->logger->debug(
			message: '[ImportHandler] No existing object found - will create new object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'registerId' => $seed->register->getId(),
				'schemaId' => $seed->schema->getId(),
				'slug' => $seed->slug,
			]
		);
	}//end logNoExistingListedObject()

	/**
	 * The search for the stored object with a listed object's register, schema and slug.
	 *
	 * @param ListedSeed $seed The listed object's target.
	 *
	 * @return array<string, mixed>
	 */
	private function listedObjectSearch(ListedSeed $seed): array {
		$registerId = $seed->register->getId();
		$schemaId = $seed->schema->getId();
		$slug = $seed->slug;
		$search = [
			'@self' => [
				'register' => (int)$registerId,
				'schema' => (int)$schemaId,
				'slug' => $slug,
			],
			'_limit' => 1,
		];
		$this->logListedObjectSearch(search: $search);

		return $search;
	}//end listedObjectSearch()

	/**
	 * Log, at debug level, the search that looks a listed seed object up.
	 *
	 * @param array $search The search filter, with register, schema and slug under `@self`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function logListedObjectSearch(array $search): void {
		$registerId = $search['@self']['register'];
		$schemaId   = $search['@self']['schema'];
		$slug       = $search['@self']['slug'];
		$this->logger->debug(
			message: '[ImportHandler] Import object search filter',
			context: ['file' => __FILE__, 'line' => __LINE__, 'filter' => $search]
		);
		$this->logger->debug(
			message: "[ImportHandler] Searching: register=$registerId, schema=$schemaId, slug=$slug",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logListedObjectSearch()
}//end class
