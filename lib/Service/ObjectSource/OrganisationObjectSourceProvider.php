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
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Psr\Log\LoggerInterface;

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
	 * The organisation side: scoped lookup, listing, create, write guard.
	 *
	 * @var OrganisationSourceRecords
	 */
	private readonly OrganisationSourceRecords $records;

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
	 * @param OrganisationPublication|null $publication         Which organisations the apps
	 *                                                          publish (REQ-ORP-108); without
	 *                                                          it nothing is published.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisationMapper,
		OrganisationActingUser $actingUser,
		LoggerInterface $logger,
		OrganisationServiceInterface $organisationService,
		?OrganisationPublication $publication=null,
	) {
		$this->records = new OrganisationSourceRecords(
			organisationMapper: $organisationMapper,
			actingUser: $actingUser,
			logger: $logger,
			organisationService: $organisationService,
			publication: $publication
		);
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The provider id.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	#[\Override]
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
	#[\Override]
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
	#[\Override]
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
		$organisation = $this->records->readable(id: $id);
		if ($organisation === null) {
			return null;
		}

		// The reader's rights on this one record, as `@self.can`: only an
		// administrator of the organisation may write it (REQ-ORP-105), so a
		// detail page offers Edit to them alone. One record, one check; the
		// list path does not pay it per row.
		$entity   = $this->toObjectEntity(binding: $binding, organisation: $organisation);
		$mayWrite = $this->records->mayWrite(organisation: $organisation);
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
	#[\Override]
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
		foreach ($this->records->listed(query: $query) as $organisation) {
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
	 * @throws \RuntimeException When there is no acting user, or `name` is missing.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $config reserved for future scoping options.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-an-organisation-can-be-created-through-the-projection-req-orp-104
	 */
	#[\Override]
	public function insert(SourcedTable $source, array $data): ObjectEntity {
		$organisation = $this->applyProjectedFields(
			organisation: $this->records->created(data: $data),
			data: array_diff_key($data, ['name' => true, 'description' => true])
		);

		return $this->toObjectEntity(binding: $source->binding(), organisation: $organisation);
	}//end insert()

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
	 * @throws \RuntimeException When the organisation is absent, merged away, or the
	 *                          acting user does not administer it.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $config reserved for future scoping options.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 */
	#[\Override]
	public function update(SourcedTable $source, string $id, array $data): ObjectEntity {
		$organisation = $this->applyProjectedFields(organisation: $this->records->writable(id: $id), data: $data);

		return $this->toObjectEntity(binding: $source->binding(), organisation: $organisation);
	}//end update()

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
	 * @throws \RuntimeException Always.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is the interface's.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-an-organisation-cannot-be-deleted-through-the-projection-req-orp-106
	 */
	#[\Override]
	public function remove(SourcedTable $source, string $id): bool {
		$this->records->refuseRemoval(id: $id);
	}//end remove()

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
