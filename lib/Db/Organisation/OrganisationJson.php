<?php

/**
 * OpenRegister OrganisationJson
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Organisation;

/**
 * The JSON form of an organisation, built from its field values.
 *
 * No strict_types: moved out of Organisation, which declares none, so every
 * value keeps the coercion it had there.
 *
 * @spec exclude organisation plumbing moved out of the entity, not a capability of its own
 */
final class OrganisationJson {

	/**
	 * The serialised organisation, in its fixed key order.
	 *
	 * The fields are the entity's own values, plus the derived ones it computes:
	 * `userIds`, `memberGroups`, `isActive`, the resolved `authorization` and the
	 * `createdFormatted` and `updatedFormatted` timestamps.
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function serialise(array $fields): array {
		return array_merge(
			$this->identity(fields: $fields),
			[
				'quota' => $this->quota(fields: $fields),
				'usage' => $this->usage(fields: $fields),
			],
			$this->tenancy(fields: $fields),
			$this->registry(fields: $fields),
			$this->lifecycle(fields: $fields),
			$this->workspace(fields: $fields)
		);
	}//end serialise()

	/**
	 * The usage block of the serialised organisation.
	 *
	 * Storage, bandwidth and requests are measured by OrganisationUsageService;
	 * the entity cannot measure them, so they are null here rather than a 0 that
	 * reads as "nothing used".
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, int|null> The usage block.
	 */
	private function usage(array $fields): array {
		return [
			'storage' => null,
			'bandwidth' => null,
			'requests' => null,
			'objects' => null,
			'users' => count($fields['userIds']),
			'groups' => count($fields['memberGroups']),
		];
	}//end usage()

	/**
	 * The identity and membership part of the serialised organisation.
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, mixed> Keys id to children, in output order.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function identity(array $fields): array {
		return [
			'id' => $fields['id'],
			'uuid' => $fields['uuid'],
			'slug' => $fields['slug'],
			'name' => $fields['name'],
			'description' => $fields['description'],
			'users' => $fields['userIds'],
			'groups' => $fields['memberGroups'],
			'owner' => $fields['owner'],
			'active' => $fields['isActive'],
			'parent' => $fields['parent'],
			'children' => $fields['children'] ?? [],
		];
	}//end identity()

	/**
	 * The quota part of the serialised organisation.
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, mixed> The configured quotas; groups is set via admin configuration.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function quota(array $fields): array {
		return [
			'storage' => $fields['storageQuota'],
			'bandwidth' => $fields['bandwidthQuota'],
			'requests' => $fields['requestQuota'],
			'users' => $fields['userQuota'],
			'objects' => $fields['objectQuota'],
			'objectsSchema' => $fields['objectQuotaSchema'],
			'groups' => null,
		];
	}//end quota()

	/**
	 * The tenancy part of the serialised organisation.
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, mixed> Keys authorization to defaultPermissionLevel, in output order.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function tenancy(array $fields): array {
		return [
			'authorization' => $fields['authorization'],
			'status' => $fields['status'] ?? 'active',
			'environment' => $fields['environment'] ?? 'production',
			'type' => $fields['type'] ?? 'organisation',
			'isLocalTenant' => ($fields['isLocalTenant'] ?? true),
			'remoteInstanceUrl' => $fields['remoteInstanceUrl'],
			'contactEmail' => $fields['contactEmail'],
			'defaultPermissionLevel' => $fields['defaultPermissionLevel'],
		];
	}//end tenancy()

	/**
	 * The registry part of the serialised organisation: quality and legal identifiers.
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, mixed> Keys qualityScore to mergedInto, in output order.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function registry(array $fields): array {
		return [
			'qualityScore' => $fields['qualityScore'],
			'qualityStatus' => $fields['qualityStatus'],
			'summary' => $fields['summary'],
			'oin' => $fields['oin'],
			'tooi' => $fields['tooi'],
			'rsin' => $fields['rsin'],
			'kvk' => $fields['kvk'],
			'legalName' => $fields['legalName'],
			'pki' => $fields['pki'],
			'image' => $fields['image'],
			'registrationStatus' => $fields['registrationStatus'],
			'mergedInto' => $fields['mergedInto'],
		];
	}//end registry()

	/**
	 * The lifecycle dates of the serialised organisation, as ISO 8601.
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, string|null> Keys mergedAt to updated, in output order.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function lifecycle(array $fields): array {
		return [
			'mergedAt' => $fields['mergedAt']?->format('c'),
			'provisionedAt' => $fields['provisionedAt']?->format('c'),
			'suspendedAt' => $fields['suspendedAt']?->format('c'),
			'deprovisionedAt' => $fields['deprovisionedAt']?->format('c'),
			'retainedAt' => $fields['retainedAt']?->format('c'),
			'created' => $fields['createdFormatted'],
			'updated' => $fields['updatedFormatted'],
		];
	}//end lifecycle()

	/**
	 * The workspace links of the serialised organisation.
	 *
	 * @param array<string, mixed> $fields The organisation's field values by name.
	 *
	 * @return array<string, array|null> The linked mail, contacts, notes, todos, calendar, talk and deck.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function workspace(array $fields): array {
		return [
			'_mail' => $fields['mail'],
			'_contacts' => $fields['contacts'],
			'_notes' => $fields['notes'],
			'_todos' => $fields['todos'],
			'_calendar' => $fields['calendar'],
			'_talk' => $fields['talk'],
			'_deck' => $fields['deck'],
		];
	}//end workspace()
}//end class
