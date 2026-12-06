<?php

/**
 * OrganisationObjectSourceProvider — serves the `nc-organisation` virtual
 * schema's objects live from OpenRegister's own organisations.
 *
 * WHY THIS EXISTS
 * ---------------
 * Several apps grew their own `organization` SCHEMA because they needed to
 * reference an organisation from a property, and OpenRegister's Organisation is
 * an ENTITY with no object projection. A schema property written as
 * `{"$ref": "organization"}` resolves against a schema, so there was nothing for
 * it to point at, and each app declared its own copy instead. The slug is global
 * per organisation, so those copies collide.
 *
 * Projecting the organisation as a virtual object gives that `$ref` a target,
 * which is the one thing standing between the leaf copies and retirement.
 *
 * This follows {@see GroupObjectSourceProvider} and
 * {@see UserDirectoryObjectSourceProvider} exactly: OpenRegister already
 * projects identity entities this way, read-only, on the always-available
 * `directory` register, with the schema `nc-`-prefixed so it cannot collide
 * with a leaf app's own `organization`.
 *
 * WRITABLE, THROUGH THE LIFECYCLE RATHER THAN AROUND IT
 * -----------------------------------------------------
 * This was read-only, on the reasoning that a write path here would be a second
 * way to mutate a tenant, bypassing `OrganisationService`'s lifecycle. That
 * reasoning holds and the conclusion did not: a read-only projection cannot
 * replace the leaf copies, because the apps that declared them CREATE
 * organisations. Stackiq's setup walkthrough says "Click New and save an
 * organisation" and advances on `object-created`. Migrating that onto a
 * read-only schema would retire a working flow rather than move it.
 *
 * So the write path exists and goes THROUGH `OrganisationService::createOrganisation()`,
 * which is what makes it safe: slug generation, owner assignment, the admin-group
 * RBAC grant and slug-collision recovery all still happen. The provider adds only
 * the identity fields on top.
 *
 * `remove()` REFUSES. An organisation is the tenant boundary, so deleting one
 * through the object API would orphan every object scoped to it, from a caller
 * that thinks it is deleting a reference record. Merging is the operation that
 * exists for retiring an organisation, and it keeps the references pointing
 * somewhere real.
 *
 * The write is still gated twice over: the schema annotation must carry
 * `readOnly: false` (which `SeedDirectoryVirtualSchemas` sets for this schema and
 * no other), and `mayWrite()` below re-checks the acting user at write time.
 *
 * SCOPING
 * -------
 * An organisation IS the tenant boundary, so the projection is scoped to the
 * organisations the acting user actually belongs to. An admin sees all of them.
 * Absent and denied both return null, so the projection is not an enumeration
 * oracle for the instance's tenants.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Exception\SourcedObjectNotFoundException;
use RuntimeException;
use Throwable;

/**
 * Projects each organisation as a virtual object, readable by its members and
 * writable by its owner.
 *
 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
 */
class OrganisationObjectSourceProvider implements WritableObjectSourceProvider {

	use CountsThroughFindAll;

	/**
	 * The properties the projection exposes.
	 *
	 * Deliberately the identity facet and nothing else. The quota, authorization
	 * and lifecycle columns are tenancy administration: an object projection is
	 * for referencing an organisation from another record, not for managing one,
	 * and exposing them here would put tenant configuration behind the object API.
	 *
	 * @var array<int, string>
	 */
	private const PROJECTED = [
		'name',
		'description',
		'summary',
		'oin',
		'tooi',
		'rsin',
		'kvk',
		'pki',
		'image',
		'type',
		'registrationStatus',
	];

	/**
	 * Wire the mapper and the acting-user services.
	 *
	 * @param OrganisationMapperInterface  $organisationMapper  The organisation mapper.
	 * @param OrganisationActingUser       $actingUser          The acting user's session and the
	 *                                                          group manager for the admin check.
	 * @param LoggerInterface              $logger              Logger.
	 * @param OrganisationServiceInterface $organisationService The organisation lifecycle,
	 *                                                          which owns slug generation,
	 *                                                          owner assignment and the
	 *                                                          admin-group RBAC grant.
	 * @param IEventDispatcher|null        $eventDispatcher     Asks the apps which organisations
	 *                                                          they publish (REQ-ORP-108); without
	 *                                                          it nothing is published.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisationMapper,
		private readonly OrganisationActingUser $actingUser,
		private readonly LoggerInterface $logger,
		private readonly OrganisationServiceInterface $organisationService,
		private readonly ?IEventDispatcher $eventDispatcher=null,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The provider id.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	public function getId(): string {
		return 'organisation-source';
	}//end getId()

	/**
	 * {@inheritDoc}
	 *
	 * Organisations are OpenRegister's own, so this provider is always available.
	 *
	 * @return bool Always true.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	public function isEnabled(): bool {
		return true;
	}//end isEnabled()

	/**
	 * {@inheritDoc}
	 *
	 * Returns null when the organisation is absent OR the acting user may not
	 * read it, so the two are indistinguishable and the projection cannot be used
	 * to enumerate the instance's tenants.
	 *
	 * A merged-away organisation resolves to its survivor, so a reference stored
	 * before a merge keeps pointing at a real record.
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param string               $id       The organisation uuid.
	 *
	 * @return ObjectEntity|null The virtual object, or null when absent or denied.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $config reserved for future scoping options.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	public function find(SourcedTable $source, string $id): ?ObjectEntity {
		return $this->findOrganisation(binding: $source->binding(), id: $id);
	}//end find()

	/**
	 * Read one object for the bound register and schema.
	 *
	 * @param SourcedObjectBinding $binding The register and schema the objects belong to.
	 * @param string               $id      The object id.
	 *
	 * @return ObjectEntity|null The virtual object, or null when absent or denied.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 */
	private function findOrganisation(SourcedObjectBinding $binding, string $id): ?ObjectEntity {
		try {
			$organisation = $this->organisationMapper->findByUuidFollowingMerge(uuid: $id);
		} catch (Throwable $e) {
			$this->logger->debug('[ObjectSource:organisation-source] could not read organisation: ' . $e->getMessage());
			return null;
		}

		if ($this->mayRead(organisation: $organisation) === false) {
			return null;
		}

		// The reader's rights on this one record, as `@self.can`: only an
		// administrator of the organisation may write it (REQ-ORP-105), so a
		// detail page offers Edit to them alone. One record, one check; the
		// list path does not pay it per row.
		$entity   = $this->toObjectEntity(binding: $binding, organisation: $organisation);
		$mayWrite = $this->mayWrite(organisation: $organisation);
		$entity->setCan(['update' => $mayWrite, 'manage' => $mayWrite]);

		return $entity;
	}//end findOrganisation()

	/**
	 * {@inheritDoc}
	 *
	 * Honours `filters.search` / `_search`, `limit` and `offset`. An admin sees
	 * every organisation; anyone else sees the ones they belong to plus the ones
	 * an app has published (REQ-ORP-108), and an anonymous caller only the latter.
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $query    Query (filters/search/limit/offset).
	 *
	 * @return ObjectEntity[] The matching virtual objects.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $config reserved for future scoping options.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	public function findAll(SourcedTable $source, array $query = []): array {
		return $this->listOrganisations(binding: $source->binding(), query: $query);
	}//end findAll()

	/**
	 * Read one page of objects for the bound register and schema.
	 *
	 * @param SourcedObjectBinding $binding The register and schema the objects belong to.
	 * @param array<string, mixed> $query   Query (filters/search/limit/offset).
	 *
	 * @return ObjectEntity[] The matching virtual objects.
	 */
	private function listOrganisations(SourcedObjectBinding $binding, array $query): array {
		$objects = [];
		foreach ($this->readOrganisations(query: $query) as $organisation) {
			$objects[] = $this->toObjectEntity(binding: $binding, organisation: $organisation);
		}

		return $objects;
	}//end listOrganisations()

	/**
	 * {@inheritDoc}
	 *
	 * Creates the organisation through {@see OrganisationService::createOrganisation()}
	 * rather than through the mapper, so the slug, the owner, the admin users and
	 * the admin-group RBAC grant are all assigned the way they are for an
	 * organisation created anywhere else. A row written straight through the
	 * mapper would be a tenant nobody administers.
	 *
	 * The remaining identity fields are applied afterwards, because
	 * `createOrganisation()` takes only a name and a description.
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $data     The validated object data.
	 *
	 * @return ObjectEntity The created organisation, projected.
	 *
	 * @throws RuntimeException When there is no acting user, or `name` is missing.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $config reserved for future scoping options.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-an-organisation-can-be-created-through-the-projection-req-orp-104
	 */
	public function insert(SourcedTable $source, array $data): ObjectEntity {
		$organisation = $this->createdOrganisation(data: $data);

		return $this->toObjectEntity(binding: $source->binding(), organisation: $organisation);
	}//end insert()

	/**
	 * Create an organisation from object data, refusing without an acting user or a name.
	 *
	 * @param array<string, mixed> $data The validated object data.
	 *
	 * @return Organisation The created organisation, with its projected fields saved.
	 *
	 * @throws RuntimeException When there is no acting user or the name is empty.
	 */
	private function createdOrganisation(array $data): Organisation {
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

		return $this->applyProjectedFields(organisation: $organisation, data: array_diff_key($data, ['name' => true, 'description' => true]));
	}//end createdOrganisation()

	/**
	 * {@inheritDoc}
	 *
	 * Only the projected identity fields are written. Tenancy administration
	 * (quota, users, groups, authorization) is not projected and so cannot be
	 * reached here, which is the same boundary the read side draws.
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param string               $id       The organisation uuid.
	 * @param array<string, mixed> $data     The validated object data.
	 *
	 * @return ObjectEntity The updated organisation, projected.
	 *
	 * @throws RuntimeException When the organisation is absent, merged away, or the
	 *                          acting user does not administer it.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $config reserved for future scoping options.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 */
	public function update(SourcedTable $source, string $id, array $data): ObjectEntity {
		$organisation = $this->applyProjectedFields(organisation: $this->writableOrganisation(id: $id), data: $data);

		return $this->toObjectEntity(binding: $source->binding(), organisation: $organisation);
	}//end update()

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
	private function writableOrganisation(string $id): Organisation {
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

		if ($this->mayWrite(organisation: $organisation) === false) {
			// Deliberately the same message shape as the absent case above would
			// give an outsider nothing to distinguish them by — but an
			// administrator reading the log needs the difference, so it is logged.
			$this->logger->info(
				'[ObjectSource:organisation-source] write on organisation ' . $id . ' refused: acting user is not its administrator'
			);
			throw new SourcedObjectNotFoundException(message: sprintf('Organisation "%s" does not exist.', $id));
		}

		return $organisation;
	}//end writableOrganisation()

	/**
	 * {@inheritDoc}
	 *
	 * REFUSES, always. An organisation is the tenant boundary: every object,
	 * register and schema on the instance is scoped to one. Deleting it through
	 * the object API would orphan all of that, from a caller that believes it is
	 * removing a reference record.
	 *
	 * Merging is the operation that exists for retiring an organisation, and it
	 * keeps every stored reference pointing at a record that still owns something.
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param string               $id       The organisation uuid.
	 *
	 * @return bool Never returns.
	 *
	 * @throws RuntimeException Always.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is the interface's.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-an-organisation-cannot-be-deleted-through-the-projection-req-orp-106
	 */
	public function remove(SourcedTable $source, string $id): bool {
		throw new RuntimeException(self::undeletableMessage(id: $id));
	}//end remove()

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
	 * Write the projected identity fields onto an organisation and persist it.
	 *
	 * Only keys in {@see PROJECTED} are written. A key outside it is ignored
	 * rather than rejected: the store already discards unprojected properties on
	 * the way in, so rejecting here would fail a request over a field the caller
	 * cannot see anyway.
	 *
	 * Organisation's accessors are magic (`Entity::__call`), so the setter is
	 * called dynamically. `method_exists()` would answer false for every one of
	 * them, which is exactly how {@see project()} once produced an object
	 * carrying nothing but an id.
	 *
	 * @param Organisation         $organisation The organisation to write.
	 * @param array<string, mixed> $data         The object data, without properties already applied.
	 *
	 * @return Organisation The saved organisation.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-the-identity-facet-is-writable-req-orp-107
	 */
	private function applyProjectedFields(Organisation $organisation, array $data): Organisation {
		$values = $this->projectedValues(data: $data);
		foreach ($values as $property => $value) {
			$organisation->{'set'.ucfirst($property)}($value);
		}

		if ($values === []) {
			return $organisation;
		}

		return $this->organisationMapper->save($organisation);
	}//end applyProjectedFields()

	/**
	 * The projected properties the data carries, as strings or null, in PROJECTED order.
	 *
	 * A non-scalar value is skipped rather than rejected.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return array<string, string|null> Property name to the value to write.
	 */
	private function projectedValues(array $data): array {
		$values = [];
		foreach (self::PROJECTED as $property) {
			if (array_key_exists($property, $data) === false) {
				continue;
			}

			$value = $data[$property];
			if ($value !== null && is_scalar($value) === false) {
				continue;
			}

			$values[$property] = $this->nullableString(value: $value);
		}

		return $values;
	}//end projectedValues()

	/**
	 * A scalar as a string, null as null.
	 *
	 * @param mixed $value A scalar or null.
	 *
	 * @return string|null
	 */
	private function nullableString(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end nullableString()

	/**
	 * Whether the acting user may write this organisation.
	 *
	 * Membership is enough to READ the projection; writing needs ownership.
	 * `isOrganisationAdmin()` is OpenRegister's own answer to that question
	 * (instance admin, or the organisation's owner), so the projection and the
	 * rest of the app agree on who administers an organisation.
	 *
	 * @param Organisation $organisation The organisation being written.
	 *
	 * @return bool True when the acting user administers it.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 */
	private function mayWrite(Organisation $organisation): bool {
		if ($this->actingUser->userSession->getUser() === null) {
			return false;
		}

		try {
			return $this->organisationService->isOrganisationAdmin(
				organisationUuid: (string)$organisation->getUuid()
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ObjectSource:organisation-source] could not check write authority: ' . $e->getMessage()
			);
			return false;
		}
	}//end mayWrite()

	/**
	 * The projected fields of one organisation.
	 *
	 * Empty values are omitted rather than written as null, so a consumer can
	 * tell "this organisation has no OIN" from "this projection does not carry
	 * OINs".
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return array<string, mixed> The object body.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-carries-the-identity-facet-only-req-orp-102
	 */
	public static function project(Organisation $organisation): array {
		// Read the SERIALISED entity, not `method_exists()` + a derived getter.
		// Organisation's accessors are magic (`Entity::__call`), so
		// `method_exists($organisation, 'getName')` is FALSE and every field
		// would have been skipped, leaving a projection carrying nothing but an
		// id. That shipped-looking-fine failure is what the tests caught.
		$serialised = $organisation->jsonSerialize();

		$data = ['id' => (string)$organisation->getUuid()];

		foreach (self::PROJECTED as $property) {
			$value = ($serialised[$property] ?? null);
			if ($value === null || $value === '') {
				continue;
			}

			$data[$property] = $value;
		}

		return $data;
	}//end project()

	/**
	 * Whether the acting user may read this organisation's projection.
	 *
	 * @param Organisation $organisation The organisation being read.
	 *
	 * @return bool True when the acting user may read it.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 */
	private function mayRead(Organisation $organisation): bool {
		if ($this->mayReadAsMember(organisation: $organisation) === true) {
			return true;
		}

		$uuid = (string)$organisation->getUuid();

		return in_array($uuid, $this->publishedUuids(candidates: [$uuid]), true);
	}//end mayRead()

	/**
	 * Whether the acting user is an administrator or a member of this organisation.
	 *
	 * @param Organisation $organisation The organisation being read.
	 *
	 * @return bool True for an administrator or a member, false otherwise and on any failure.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 */
	private function mayReadAsMember(Organisation $organisation): bool {
		$acting = $this->actingUser->userSession->getUser();
		if ($acting === null) {
			return false;
		}

		try {
			if ($this->actingUser->groupManager->isAdmin($acting->getUID()) === true) {
				return true;
			}

			return $organisation->hasUser($acting->getUID());
		} catch (Throwable $e) {
			return false;
		}
	}//end mayReadAsMember()

	/**
	 * The organisations an app has published, failing closed to none.
	 *
	 * Asks every listener of {@see OrganisationPublicationRequestedEvent}. No
	 * dispatcher, a listener that throws, or no listener at all: nothing is
	 * published, so the projection answers exactly as it did without this.
	 *
	 * @param array<int, string>|null $candidates The uuids asked about, or null for all published.
	 *
	 * @return array<int, string> The published uuids.
	 *
	 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	private function publishedUuids(?array $candidates): array {
		if ($this->eventDispatcher === null) {
			return [];
		}

		$event = new OrganisationPublicationRequestedEvent(candidates: $candidates);
		try {
			$this->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:organisation-source] publication question failed, nothing published: ' . $e->getMessage());
			return [];
		}

		return $event->getPublished();
	}//end publishedUuids()

	/**
	 * The published organisations a non-administrator may list besides their own.
	 *
	 * @param array<int, Organisation> $own The organisations the caller already sees.
	 *
	 * @return array<int, Organisation> The published ones not among them, failing closed to none.
	 *
	 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
	 */
	private function publishedOrganisations(array $own): array {
		$seen = [];
		foreach ($own as $organisation) {
			$seen[(string)$organisation->getUuid()] = true;
		}

		$uuids = array_values(array_filter(
			$this->publishedUuids(candidates: null),
			static fn (string $uuid): bool => isset($seen[$uuid]) === false
		));
		if ($uuids === []) {
			return [];
		}

		try {
			return array_values($this->organisationMapper->findMultipleByUuid($uuids));
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:organisation-source] could not read published organisations: ' . $e->getMessage());
			return [];
		}
	}//end publishedOrganisations()

	/**
	 * The organisations visible to the acting user, failing closed to an empty list.
	 *
	 * @param array<string, mixed> $query Query (filters/search/limit/offset).
	 *
	 * @return array<int, Organisation> The visible organisations.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 */
	private function readOrganisations(array $query): array {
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
		$organisations = array_merge(array_values($organisations), $this->publishedOrganisations(own: $organisations));
		$visible       = array_values(self::matching(organisations: $organisations, search: $search));

		if ($acting === null) {
			return array_slice($visible, max(0, $offset), max(0, $limit));
		}

		return $visible;
	}//end readOrganisations()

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

		$needle = strtolower($search);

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
			if ($field !== null && str_contains(strtolower((string)$field), $needle) === true) {
				return true;
			}
		}

		return false;
	}//end mentions()

	/**
	 * Map an organisation onto a non-persisted virtual ObjectEntity.
	 *
	 * @param SourcedObjectBinding $binding      The register and schema the object belongs to.
	 * @param Organisation         $organisation The organisation.
	 *
	 * @return ObjectEntity The virtual object (never saved).
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	private function toObjectEntity(SourcedObjectBinding $binding, Organisation $organisation): ObjectEntity {
		return $binding->toEntity(uuid: (string)$organisation->getUuid(), data: self::project(organisation: $organisation));
	}//end toObjectEntity()
}//end class
