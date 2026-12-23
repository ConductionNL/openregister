<?php

/**
 * OrganisationWrites — creates and updates organisations for the
 * `nc-organisation` projection, through the organisation lifecycle.
 *
 * Split out of {@see OrganisationObjectSourceProvider} to keep that class under
 * the coupling limit; behaviour is unchanged.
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
use OCA\OpenRegister\Exception\SourcedObjectNotFoundException;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;
use RuntimeException;
use Throwable;

/**
 * Writes the projected identity facet of an organisation.
 *
 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-an-organisation-can-be-created-through-the-projection-req-orp-104
 */
class OrganisationWrites {

	/**
	 * Wire the projection's services.
	 *
	 * @param OrganisationSourceContext $context The mapper, acting user, logger, lifecycle and projected list.
	 * @param OrganisationSourceAccess  $access  Whether the acting user may write.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OrganisationSourceContext $context,
		private readonly OrganisationSourceAccess $access,
	) {
	}//end __construct()

	/**
	 * Create an organisation from object data, refusing without an acting user or a name.
	 *
	 * @param array<string, mixed> $data The validated object data.
	 *
	 * @return Organisation The created organisation, with its projected fields saved.
	 *
	 * @throws RuntimeException When there is no acting user or the name is empty.
	 */
	public function created(array $data): Organisation {
		if ($this->context->actingUser->userSession->getUser() === null) {
			throw new RuntimeException('An organisation cannot be created without an acting user.');
		}

		$name = trim((string)($data['name'] ?? ''));
		if ($name === '') {
			// Refused rather than defaulted. `createOrganisation()` derives the
			// slug from the name, so an empty one would produce a tenant with an
			// empty slug that the next create then collides with.
			throw new RuntimeException('An organisation needs a name.');
		}

		$organisation = $this->context->organisationService->createOrganisation(
			details: new NewOrganisation(name: $name, description: (string)($data['description'] ?? ''))
		);

		return $this->applyProjectedFields(organisation: $organisation, data: array_diff_key($data, ['name' => true, 'description' => true]));
	}//end created()

	/**
	 * Refuse deleting an organisation through the object API, always.
	 *
	 * An organisation is a tenant boundary, and every object scoped to it would
	 * be orphaned. Merging is the operation that retires one.
	 *
	 * @param string $id The organisation uuid.
	 *
	 * @return bool Never returns.
	 *
	 * @throws RuntimeException Always.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id is the interface's name.
	 */
	public function refuseRemoval(string $id): bool {
		throw new RuntimeException(
			sprintf(
				'Organisation "%s" cannot be deleted through the object API: it is a tenant boundary, '
				.'and every object scoped to it would be orphaned. Merge it instead.',
				$id
			)
		);
	}//end refuseRemoval()

	/**
	 * Apply object data to an organisation the acting user administers.
	 *
	 * @param string               $id   The organisation uuid.
	 * @param array<string, mixed> $data The validated object data.
	 *
	 * @return Organisation The updated organisation.
	 *
	 * @throws RuntimeException When the organisation is absent, merged away, or not administered.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id is the interface's name.
	 */
	public function updated(string $id, array $data): Organisation {
		return $this->applyProjectedFields(organisation: $this->writable(id: $id), data: $data);
	}//end updated()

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
	private function writable(string $id): Organisation {
		try {
			$organisation = $this->context->organisationMapper->findByUuid(uuid: $id);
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

		$this->refuseUnlessAdministered(organisation: $organisation, id: $id);

		return $organisation;
	}//end writable()

	/**
	 * Refuse a write by someone who does not administer the organisation, as if it were absent.
	 *
	 * @param Organisation $organisation The organisation.
	 * @param string       $id           The organisation uuid.
	 *
	 * @return void
	 *
	 * @throws SourcedObjectNotFoundException When the acting user is not its administrator.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id is the interface's name.
	 */
	private function refuseUnlessAdministered(Organisation $organisation, string $id): void {
		if ($this->access->mayWrite(organisation: $organisation) === false) {
			// Deliberately the same message shape as the absent case above would
			// give an outsider nothing to distinguish them by — but an
			// administrator reading the log needs the difference, so it is logged.
			$this->context->logger->info(
				'[ObjectSource:organisation-source] write on organisation ' . $id . ' refused: acting user is not its administrator'
			);
			throw new SourcedObjectNotFoundException(message: sprintf('Organisation "%s" does not exist.', $id));
		}
	}//end refuseUnlessAdministered()

	/**
	 * Write the projected identity fields onto an organisation and persist it.
	 *
	 * Only keys in the projected list are written. A key outside it is ignored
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

		return $this->context->organisationMapper->save($organisation);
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
		foreach ($this->context->projected as $property) {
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
}//end class
