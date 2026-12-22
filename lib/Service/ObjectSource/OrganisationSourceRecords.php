<?php

/**
 * OrganisationSourceRecords — reads and guards the organisations behind the
 * `nc-organisation` projection.
 *
 * {@see OrganisationObjectSourceProvider} shapes organisations into virtual
 * objects; this class does the organisation side of each call: the scoped
 * lookup, the listing, the create through `OrganisationService`, the write guard
 * and the delete refusal. Split out so the provider couples only to the
 * object-source contract and this one collaborator.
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
use OCA\OpenRegister\Exception\SourcedObjectNotFoundException;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The organisation side of the `nc-organisation` projection.
 *
 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
 */
final class OrganisationSourceRecords {

	/**
	 * Who may read and write which organisation.
	 *
	 * @var OrganisationSourceAccess
	 */
	private readonly OrganisationSourceAccess $access;

	/**
	 * Constructor.
	 *
	 * @param OrganisationMapperInterface  $organisationMapper  Reads organisations.
	 * @param OrganisationActingUser       $actingUser          The acting user and group membership.
	 * @param LoggerInterface              $logger              Logs refusals and read failures.
	 * @param OrganisationServiceInterface $organisationService Creates organisations through their lifecycle.
	 * @param OrganisationPublication|null $publication         Organisations apps published, when wired.
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisationMapper,
		private readonly OrganisationActingUser $actingUser,
		private readonly LoggerInterface $logger,
		private readonly OrganisationServiceInterface $organisationService,
		private readonly ?OrganisationPublication $publication=null,
	) {
		$this->access = new OrganisationSourceAccess(
			actingUser: $actingUser,
			organisationService: $organisationService,
			logger: $logger,
			publication: $publication
		);
	}//end __construct()

	/**
	 * The organisation behind an id, following merges, when the acting user may read it.
	 *
	 * Absent, unreadable and denied all answer null, so the projection is not an
	 * enumeration oracle.
	 *
	 * @param string $id The organisation uuid.
	 *
	 * @return Organisation|null The organisation, or null.
	 *
	 * @spec openspec/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 */
	public function readable(string $id): ?Organisation {
		try {
			$organisation = $this->organisationMapper->findByUuidFollowingMerge(uuid: $id);
		} catch (Throwable $e) {
			$this->logger->debug('[ObjectSource:organisation-source] could not read organisation: ' . $e->getMessage());
			return null;
		}

		if ($this->access->mayRead(organisation: $organisation) === false) {
			return null;
		}

		return $organisation;
	}//end readable()

	/**
	 * Whether the acting user may write this organisation.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return bool True for an administrator of the organisation.
	 *
	 * @spec openspec/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 */
	public function mayWrite(Organisation $organisation): bool {
		return $this->access->mayWrite(organisation: $organisation);
	}//end mayWrite()

	/**
	 * The organisations visible to the acting user, failing closed to an empty list.
	 *
	 * @param array<string, mixed> $query Query (filters/search/limit/offset).
	 *
	 * @return array<int, Organisation> The visible organisations.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 */
	public function listed(array $query): array {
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
	}//end listed()

	/**
	 * Create an organisation from object data, refusing without an acting user or a name.
	 *
	 * @param array<string, mixed> $data The validated object data.
	 *
	 * @return Organisation The created organisation; the caller applies the projected fields.
	 *
	 * @throws RuntimeException When there is no acting user or the name is empty.
	 *
	 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-can-be-created-through-the-projection-req-orp-104
	 */
	public function created(array $data): Organisation {
		if ($this->actingUser->userSession->getUser() === null) {
			throw new RuntimeException('An organisation cannot be created without an acting user.');
		}

		$name = trim((string)($data['name'] ?? ''));
		if ($name === '') {
			// Refused rather than defaulted. `createOrganisation()` derives the
			// slug from the name, so an empty one would produce a tenant with an
			// empty slug that the next create then collides with.
			throw new RuntimeException('An organisation needs a name.');
		}

		$organisation = $this->organisationService->createOrganisation(
			details: new NewOrganisation(name: $name, description: (string)($data['description'] ?? ''))
		);

		return $organisation;
	}//end created()

	/**
	 * The organisation a write addresses, refused when absent, merged away or not administered by the acting user.
	 *
	 * @param string $id The organisation uuid.
	 *
	 * @return Organisation The organisation the acting user may write.
	 *
	 * @throws SourcedObjectNotFoundException When the organisation is absent or not administered by the acting user.
	 * @throws RuntimeException              When the organisation was merged away.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id is the interface's name.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 */
	public function writable(string $id): Organisation {
		try {
			$organisation = $this->organisationMapper->findByUuid(uuid: $id);
		} catch (Throwable $e) {
			throw new SourcedObjectNotFoundException(message: sprintf('Organisation "%s" does not exist.', $id), code: 0, previous: $e);
		}

		// NOT `findByUuidFollowingMerge()`, which the read side uses. Following a
		// merge on a WRITE would silently edit the survivor while the caller
		// believes it is editing the record it addressed.
		if ($organisation->isMerged() === true) {
			throw new RuntimeException(
				sprintf('Organisation "%s" has been merged away and cannot be written.', $id)
			);
		}

		if ($this->access->mayWrite(organisation: $organisation) === false) {
			// Deliberately the same message shape as the absent case above would
			// give an outsider nothing to distinguish them by — but an
			// administrator reading the log needs the difference, so it is logged.
			$this->logger->info(
				'[ObjectSource:organisation-source] write on organisation ' . $id . ' refused: acting user is not its administrator'
			);
			throw new SourcedObjectNotFoundException(message: sprintf('Organisation "%s" does not exist.', $id));
		}

		return $organisation;
	}//end writable()

	/**
	 * Refuse deleting an organisation through the object API.
	 *
	 * @param string $id The organisation uuid.
	 *
	 * @return never
	 *
	 * @throws RuntimeException Always.
	 *
	 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-cannot-be-deleted-through-the-projection-req-orp-106
	 */
	public function refuseRemoval(string $id): never {
		throw new RuntimeException(self::undeletableMessage(id: $id));
	}//end refuseRemoval()

	/**
	 * Why an organisation cannot be deleted through the object API.
	 *
	 * @param string $id The organisation uuid.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id is the interface's name.
	 */
	private static function undeletableMessage(string $id): string {
		return sprintf(
			'Organisation "%s" cannot be deleted through the object API: it is a tenant boundary, '
			.'and every object scoped to it would be orphaned. Merge it instead.',
			$id
		);
	}//end undeletableMessage()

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
	private static function isLive($organisation): bool {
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
