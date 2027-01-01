<?php

/**
 * The facet response cache in front of a magic-table list's `_facets`.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Serves a list read's facets from the facet response cache when nothing they derive from has changed.
 *
 * `GET /api/objects/{register}/{schema}?_facets=...` computed its facets straight
 * from the magic table on every call: one GROUP BY per facetable property (a
 * dossiq case list: 52 of them, ~65 ms), even when the same caller asked the same
 * question a second earlier. The facet response cache the spec requires
 * ("Multi-layered facet caching") already sits in front of FacetHandler; this
 * puts the list path behind the same cache, with the same key rules:
 *
 * - the key is RBAC-aware (FacetResponseCache::keyFor: user, organisation,
 *   filters, facet config), and here additionally carries the caller's groups
 *   and active organisation, because a property-level read rule and the
 *   multitenancy filter both depend on them;
 * - the key carries the per-(register, schema) freshness token, which every
 *   object write moves, so a facet computed before a write is never served
 *   after it; the TTL only bounds how long an unread entry lives;
 * - paging is not part of the question: page 2 shares page 1's facets.
 *
 * The cached value is the facets array exactly as computed, so a hit answers
 * byte-identically to the miss that stored it.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
 */
final class ListFacetCache {

	/**
	 * The wrapper key the facets are stored under, so the response cache's own hit metadata never lands in them.
	 *
	 * @var string
	 */
	private const SLOT = 'listFacets';

	/**
	 * Constructor.
	 *
	 * @param FacetResponseCache $responses    The facet response cache.
	 * @param IUserSession       $userSession  The caller.
	 * @param IGroupManager      $groupManager The caller's groups.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
	 */
	public function __construct(
		private readonly FacetResponseCache $responses,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The facets of a list query, from the cache or computed and stored.
	 *
	 * @param array{query: array<string, mixed>, organisation: string|null} $question The list's search query, `_facets` included,
	 *                                                                                and the caller's active organisation uuid (null for none).
	 * @param callable(): array<mixed>                                       $compute  Computes the facets on a miss.
	 *
	 * @return array<mixed> The facets.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
	 */
	public function facets(array $question, callable $compute): array {
		$key    = $this->keyFor(query: $question['query'], organisation: $question['organisation']);
		$cached = $this->responses->get(cacheKey: $key);
		if (is_array($cached) === true && is_array($cached[self::SLOT] ?? null) === true) {
			return $cached[self::SLOT];
		}

		$facets = $compute();
		$this->responses->put(cacheKey: $key, result: [self::SLOT => $facets]);

		return $facets;
	}//end facets()

	/**
	 * The response cache key of a list query for this caller.
	 *
	 * @param array<string, mixed> $query        The list's search query.
	 * @param string|null          $organisation The caller's active organisation uuid.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
	 */
	public function keyFor(array $query, ?string $organisation): string {
		$question = $query;
		unset($question['_limit'], $question['_offset'], $question['_page'], $question['_facetable']);
		$question['_listFacetCaller'] = ['groups' => $this->callerGroups(), 'organisation' => $organisation];

		return $this->responses->keyFor(facetQuery: $question, facetConfig: ['_facets' => ($query['_facets'] ?? null)]);
	}//end keyFor()

	/**
	 * The caller's group ids, sorted, or none for an anonymous caller.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function callerGroups(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}

		$groups = array_values(array_map('strval', $this->groupManager->getUserGroupIds($user)));
		sort($groups);

		return $groups;
	}//end callerGroups()
}//end class
