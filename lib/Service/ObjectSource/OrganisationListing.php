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
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Lists and filters the organisations visible to the acting user.
 *
 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
 */
class OrganisationListing {

	/**
	 * Wire the mapper and the acting-user services.
	 *
	 * @param OrganisationMapperInterface  $organisationMapper The organisation mapper.
	 * @param OrganisationActingUser       $actingUser         The acting user's session and the
	 *                                                         group manager for the admin check.
	 * @param LoggerInterface              $logger             Logger.
	 * @param OrganisationPublication|null $publication        Which organisations the apps
	 *                                                         publish (REQ-ORP-108); without
	 *                                                         it nothing is published.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisationMapper,
		private readonly OrganisationActingUser $actingUser,
		private readonly LoggerInterface $logger,
		private readonly ?OrganisationPublication $publication=null,
	) {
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
			return $this->organisationMapper->findByUuidFollowingMerge(uuid: $uuid);
		} catch (Throwable $e) {
			$this->logger->debug('[ObjectSource:organisation-source] could not read organisation: ' . $e->getMessage());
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
		$acting = $this->actingUser->userSession->getUser();

		$search = (string)($query['filters']['search'] ?? $query['_search'] ?? $query['search'] ?? '');
		$limit = (int)($query['limit'] ?? 200);
		$offset = (int)($query['offset'] ?? 0);

		$organisations = [];
		if ($acting !== null) {
			try {
				if ($this->actingUser->groupManager->isAdmin($acting->getUID()) === true) {
					$organisations = $this->organisationMapper->findAll(limit: $limit, offset: $offset, filters: []);
					return array_values(self::matching(organisations: $organisations, search: $search));
				}

				$organisations = $this->organisationMapper->findByUserId($acting->getUID());
			} catch (Throwable $e) {
				$this->logger->warning('[ObjectSource:organisation-source] could not list organisations: ' . $e->getMessage());
				return [];
			}
		}

		// Anyone who is not an administrator also lists what an app has
		// published (REQ-ORP-108): an anonymous caller sees only that.
		$published     = ($this->publication?->publishedOrganisations(own: $organisations) ?? []);
		$organisations = array_merge(array_values($organisations), $published);
		$visible       = array_values(self::matching(organisations: $organisations, search: $search));

		if ($acting === null) {
			return array_slice($visible, max(0, $offset), max(0, $limit));
		}

		return $visible;
	}//end visible()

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
