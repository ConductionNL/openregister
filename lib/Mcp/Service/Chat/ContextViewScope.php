<?php

/**
 * OpenRegister Chat Context View Scope
 *
 * Keeps the RAG context of an agent with views to the objects inside those
 * views. Split out of ContextRetrievalHandler so that the handler keeps the
 * search and the context building, and this class keeps the view bound.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Chat;

use Exception;
use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;

/**
 * Drops the object results of a RAG search that lie outside an agent's views.
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
 */
final class ContextViewScope {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService The view-scoped object search.
	 * @param LoggerInterface           $logger        Logger.
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Drop every object result that lies outside the given views.
	 *
	 * Membership is asked of the view-scoped object search, with RBAC on and
	 * the view as a required bound, so a view the user cannot read or that
	 * cannot be resolved withholds the objects instead of widening the search.
	 * File results are not objects of a view and pass unchanged.
	 *
	 * @param array    $results The search results (entity_type, entity_id, metadata).
	 * @param string[] $views   The view ids that bound the search; empty means none is left.
	 *
	 * @return array The results without the objects outside the views.
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
	 */
	public function limit(array $results, array $views): array {
		$allowed = $this->uuidsInsideViews(uuids: $this->objectUuidsOf(results: $results), views: $views);

		return $this->resultsAllowed(results: $results, allowed: $allowed);
	}//end limit()

	/**
	 * The distinct object uuids of the results that are objects.
	 *
	 * @param array $results The search results.
	 *
	 * @return string[]
	 */
	private function objectUuidsOf(array $results): array {
		$uuids = [];
		foreach ($results as $result) {
			$uuid = $this->resultObjectUuid(result: $result);
			if ($uuid !== null) {
				$uuids[] = $uuid;
			}
		}

		return array_values(array_unique($uuids));
	}//end objectUuidsOf()

	/**
	 * The results that are no object, or an object whose uuid is allowed.
	 *
	 * @param array    $results The search results.
	 * @param string[] $allowed The object uuids inside the views.
	 *
	 * @return array
	 */
	private function resultsAllowed(array $results, array $allowed): array {
		$kept = [];
		foreach ($results as $result) {
			$uuid = $this->resultObjectUuid(result: $result);
			if ($uuid === null || in_array($uuid, $allowed, true) === true) {
				$kept[] = $result;
			}
		}

		return $kept;
	}//end resultsAllowed()

	/**
	 * The uuids among the given ones that lie inside the views.
	 *
	 * Asked of the view-scoped object search with RBAC on and the view as a
	 * required bound; a failing search withholds every object (fail closed).
	 *
	 * @param string[] $uuids The object uuids of the hits.
	 * @param string[] $views The view ids that bound the search; empty means none is left.
	 *
	 * @return string[] The uuids inside the views.
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
	 */
	private function uuidsInsideViews(array $uuids, array $views): array {
		if ($uuids === [] || $views === []) {
			return [];
		}

		try {
			return $this->foundUuids(uuids: $uuids, views: $views);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[ContextRetrievalHandler] Agent views could not be applied; objects withheld',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
		}

		return [];
	}//end uuidsInsideViews()

	/**
	 * The uuids the view-scoped object search finds among the given ones.
	 *
	 * @param string[] $uuids The object uuids of the hits.
	 * @param string[] $views The view ids that bound the search.
	 *
	 * @return string[] The uuids found; none when the search answers something other than a list.
	 *
	 * @throws Exception When the search fails.
	 */
	private function foundUuids(array $uuids, array $views): array {
		$found = $this->objectService->searchObjects(
			query: ['_limit' => count($uuids)],
			options: new SearchOptions(
				selection: new ObjectSelection(ids: $uuids),
				views: array_values($views),
				viewScopeRequired: true
			)
		);
		if (is_array($found) === false) {
			return [];
		}

		$allowed = [];
		foreach ($found as $object) {
			$allowed[] = $object->getUuid();
		}

		return $allowed;
	}//end foundUuids()

	/**
	 * The object uuid of a search result, or null when the result is not an object.
	 *
	 * @param mixed $result One search result.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-reads-only-the-views-it-is-granted
	 */
	private function resultObjectUuid(mixed $result): ?string {
		if (is_array($result) === false || ($result['entity_type'] ?? '') !== 'object') {
			return null;
		}

		// A hit without a uuid is an object that matches no uuid, so it is withheld.
		return (string) (self::resultMetadata(result: $result)['uuid'] ?? $result['entity_id'] ?? '');
	}//end resultObjectUuid()

	/**
	 * The metadata of a search result, decoded when it is stored as JSON.
	 *
	 * @param array $result One search result.
	 *
	 * @return mixed The metadata.
	 */
	private static function resultMetadata(array $result): mixed {
		$metadata = ($result['metadata'] ?? []);
		if (is_string($metadata) === true) {
			$metadata = (json_decode($metadata, true) ?? []);
		}

		return $metadata;
	}//end resultMetadata()
}//end class
