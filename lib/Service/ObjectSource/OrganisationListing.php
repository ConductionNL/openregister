<?php

/**
 * OrganisationListing — which organisations the acting user sees through the
 * `nc-organisation` projection, and how a search term narrows them.
 *
 * Split out of {@see OrganisationObjectSourceProvider} to keep that class under
 * the coupling limit. The scoping rule is unchanged: an administrator sees every
 * organisation; anyone else sees the ones they belong to plus the ones an app
 * has published (REQ-ORP-108); an anonymous caller sees only the published ones.
 * A failing read fails closed to an empty list.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use Throwable;

/**
 * Lists and filters the organisations visible to the acting user.
 *
 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
 */
class OrganisationListing {

	/**
	 * Wire the projection's services.
	 *
	 * @param OrganisationSourceContext $context The mapper, acting user, logger and publication.
	 *
	 * @return void
	 */
	public function __construct(private readonly OrganisationSourceContext $context) {
	}//end __construct()

	/**
	 * Read one organisation by uuid, following a merge to its survivor.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return Organisation|null The organisation, or null when it cannot be read.
	 */
	public function followed(string $uuid): ?Organisation {
		try {
			return $this->context->organisationMapper->findByUuidFollowingMerge(uuid: $uuid);
		} catch (Throwable $e) {
			$this->context->logger->debug('[ObjectSource:organisation-source] could not read organisation: ' . $e->getMessage());
			return null;
		}
	}//end followed()

	/**
	 * The organisations visible to the acting user, failing closed to an empty list.
	 *
	 * @param array<string, mixed> $query Query (filters/search/limit/offset).
	 *
	 * @return array<int, Organisation> The visible organisations.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 */
	public function visible(array $query): array {
		$acting = $this->context->actingUser->userSession->getUser();
		if ($acting === null) {
			return $this->pageOf(rows: $this->withPublished(found: [], query: $query), query: $query);
		}

		$found = $this->ownOrAll(uid: $acting->getUID(), query: $query);
		if ($found === null) {
			return [];
		}

		if ($found['all'] === true) {
			return $found['rows'];
		}

		return $this->withPublished(found: $found['rows'], query: $query);
	}//end visible()

	/**
	 * The search term of a query, or ''.
	 *
	 * @param array<string, mixed> $query Query (filters/search).
	 *
	 * @return string The term.
	 */
	private static function searchOf(array $query): string {
		return (string)($query['filters']['search'] ?? $query['_search'] ?? $query['search'] ?? '');
	}//end searchOf()

	/**
	 * The limit/offset slice of a query's page, for a caller whose rows were not paged at the source.
	 *
	 * @param array<int, Organisation> $rows  The rows.
	 * @param array<string, mixed>     $query Query (limit/offset).
	 *
	 * @return array<int, Organisation> The slice.
	 */
	private function pageOf(array $rows, array $query): array {
		return array_slice($rows, max(0, (int)($query['offset'] ?? 0)), max(0, (int)($query['limit'] ?? 200)));
	}//end pageOf()

	/**
	 * An administrator's page of every organisation, or a member's own ones; null when the read fails.
	 *
	 * @param string               $uid   The acting user's id.
	 * @param array<string, mixed> $query Query (search/limit/offset).
	 *
	 * @return array{all: bool, rows: array<int, Organisation>}|null The rows, or null on failure (fails closed).
	 */
	private function ownOrAll(string $uid, array $query): ?array {
		try {
			$mapper = $this->context->organisationMapper;
			if ($this->context->actingUser->groupManager->isAdmin($uid) === true) {
				$page = $mapper->findAll(limit: (int)($query['limit'] ?? 200), offset: (int)($query['offset'] ?? 0), filters: []);
				return ['all' => true, 'rows' => array_values(self::matching(organisations: $page, search: self::searchOf(query: $query)))];
			}

			return ['all' => false, 'rows' => $mapper->findByUserId($uid)];
		} catch (Throwable $e) {
			$this->context->logger->warning('[ObjectSource:organisation-source] could not list organisations: ' . $e->getMessage());
			return null;
		}
	}//end ownOrAll()

	/**
	 * The caller's own organisations plus the ones an app has published (REQ-ORP-108), narrowed by the search.
	 *
	 * @param array<int, Organisation> $found The caller's own organisations, none for an anonymous caller.
	 * @param array<string, mixed>     $query Query (search).
	 *
	 * @return array<int, Organisation> The visible organisations.
	 */
	private function withPublished(array $found, array $query): array {
		$published = ($this->context->publication?->publishedOrganisations(own: $found) ?? []);

		$all = array_merge(array_values($found), $published);

		return array_values(self::matching(organisations: $all, search: self::searchOf(query: $query)));
	}//end withPublished()

	/**
	 * Filter organisations by a search term over the fields a person would type.
	 *
	 * A merged-away organisation is excluded: it is not a usable reference target,
	 * and offering it in a picker invites a reference to a record that no longer
	 * owns anything.
	 *
	 * @param array<int, Organisation> $organisations The candidates.
	 * @param string                   $search        The search term, or ''.
	 *
	 * @return array<int, Organisation> The matches.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-carries-the-identity-facet-only-req-orp-102
	 */
	public static function matching(array $organisations, string $search): array {
		$live = array_filter($organisations, self::isLive(...));

		if ($search === '') {
			return $live;
		}

		$needle = mb_strtolower($search);

		return array_filter(
			$live,
			static fn (Organisation $organisation): bool => self::mentions(organisation: $organisation, needle: $needle)
		);
	}//end matching()

	/**
	 * Whether a candidate is an organisation that has not been merged away.
	 *
	 * @param mixed $organisation The candidate.
	 *
	 * @return bool
	 */
	private static function isLive(mixed $organisation): bool {
		return ($organisation instanceof Organisation && $organisation->isMerged() === false);
	}//end isLive()

	/**
	 * Whether the organisation's name, OIN, RSIN or KvK number contains the lower-cased needle.
	 *
	 * @param Organisation $organisation The organisation.
	 * @param string       $needle       The lower-cased search term.
	 *
	 * @return bool
	 */
	private static function mentions(Organisation $organisation, string $needle): bool {
		foreach ([$organisation->getName(), $organisation->getOin(), $organisation->getRsin(), $organisation->getKvk()] as $field) {
			if ($field !== null && str_contains(mb_strtolower((string)$field), $needle) === true) {
				return true;
			}
		}

		return false;
	}//end mentions()
}//end class
