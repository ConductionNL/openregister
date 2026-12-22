<?php

/**
 * OpenRegister ReferenceOptionsSources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schemas\ReferenceOptionsReaderInterface;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The two storage reads of a reference-options answer: the stored record the
 * choices depend on, and the objects of the referenced schema.
 *
 * Split from {@see ReferenceOptionsAnswer}, which decides what to answer.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class ReferenceOptionsSources {

	/**
	 * Hold the services.
	 *
	 * @param LoggerInterface                 $logger The logger.
	 * @param Closure                         $lookup Reads the stored record of an ask.
	 * @param ObjectOperationsInterface       $search Searches the referenced schema.
	 * @param ReferenceOptionsReaderInterface $reader The plan reader.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly Closure $lookup,
		private readonly ObjectOperationsInterface $search,
		private readonly ReferenceOptionsReaderInterface $reader,
	) {
	}//end __construct()

	/**
	 * The record as it stands, or nothing when it cannot be read.
	 *
	 * @param ReferenceOptionsAsk $ask The record.
	 *
	 * @return array<string, mixed> The stored object data.
	 *
	 * @throws MultipleObjectsReturnedException When the identifier matches several records.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function storedRecord(ReferenceOptionsAsk $ask): array {
		try {
			$stored = ($this->lookup)($ask);
		} catch (MultipleObjectsReturnedException $e) {
			throw $e;
		} catch (Throwable $e) {
			$context = ['file' => __FILE__, 'line' => __LINE__, 'id' => $ask->id, 'error' => $e->getMessage()];
			$this->logger->debug(message: '[ObjectsController] No stored record for a reference-options read; using the draft alone', context: $context);
			return [];
		}

		return ($stored?->getObject() ?? []);
	}//end storedRecord()

	/**
	 * Search the REFERENCED register and schema, with a failure logged.
	 *
	 * Without pointing the service there the search would run against the
	 * record's own schema and answer a confidently wrong list. `_rbac` stays on:
	 * a picker is not a way to see objects you may not see.
	 *
	 * @param ReferenceOptionsAsk  $ask    The record and property.
	 * @param array<string, mixed> $plan   The reader's plan.
	 * @param mixed                $limit  The requested `_limit`.
	 * @param mixed                $offset The requested `_offset`.
	 *
	 * @return array<string, mixed>|null The paginated options, or null when the search failed.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function options(ReferenceOptionsAsk $ask, array $plan, mixed $limit, mixed $offset): ?array {
		try {
			$page  = new ListQuery(limit: $this->reader->limitFor(requested: $limit), offset: (int)($offset ?? 0));
			$query = $this->reader->queryFor(plan: $plan, page: $page);

			$this->search->setRegister(($plan['target']['register'] ?? $ask->register));
			$this->search->setSchema($plan['target']['schema']);

			return $this->search->searchObjectsPaginated(query: $query);
		} catch (Throwable $e) {
			$context = ['file' => __FILE__, 'line' => __LINE__, 'property' => $ask->property, 'error' => $e->getMessage()];
			$this->logger->warning(message: '[ObjectsController] A reference-options read failed', context: $context);
			return null;
		}
	}//end options()
}//end class
