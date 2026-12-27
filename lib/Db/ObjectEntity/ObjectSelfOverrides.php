<?php

/**
 * OpenRegister ObjectSelfOverrides
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ObjectEntity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\ObjectEntity;

/**
 * Lets an extended `@self` block replace the metadata an object renders with.
 *
 * @spec exclude an object plumbing moved out of the entity, not a capability of its own
 */
final class ObjectSelfOverrides {

	/**
	 * Keys an extended '@self' replaces when it carries them expanded.
	 */
	private const EXPANDED_KEYS = ['register', 'schema', 'owner', 'application'];

	/**
	 * Build the override for an entity.
	 *
	 * @param string|null $ownOrganisation The entity's own organisation uuid.
	 */
	public function __construct(
		private readonly ?string $ownOrganisation
	) {
	}//end __construct()

	/**
	 * Use the '@self' values when the object metadata is extended.
	 *
	 * @param array<string, mixed> $objectArray The rendered metadata.
	 * @param array<string, mixed> $object      The object body, which may carry an extended '@self'.
	 *
	 * @return array<string, mixed> The metadata with the extended values applied.
	 *
	 * @spec exclude an object plumbing moved out of the entity, not a capability of its own
	 */
	public function apply(array $objectArray, array $object): array {
		$self = ($object['@self'] ?? null);
		if (is_array($self) === false) {
			return $objectArray;
		}

		$expanded = array_filter(array: array_intersect_key($self, array_flip(self::EXPANDED_KEYS)), callback: 'is_array');

		return array_replace($objectArray, $expanded, $this->ownOrganisationOf(self: $self));
	}//end apply()

	/**
	 * The organisation block of '@self', when it names the entity's own organisation.
	 *
	 * @param array<string, mixed> $self The extended '@self' block.
	 *
	 * @return array<string, mixed> The organisation override, or an empty array.
	 */
	private function ownOrganisationOf(array $self): array {
		$organisation = ($self['organisation'] ?? null);
		if (is_array($organisation) === false || $this->ownOrganisation === null) {
			return [];
		}

		if ($this->idOf(organisation: $organisation) !== $this->ownOrganisation) {
			return [];
		}

		return ['organisation' => $organisation];
	}//end ownOrganisationOf()

	/**
	 * The uuid (or id) an organisation block names.
	 *
	 * @param array<string, mixed> $organisation The organisation block.
	 *
	 * @return string The identifier, or an empty string.
	 */
	private function idOf(array $organisation): string {
		return (string) ($organisation['uuid'] ?? $organisation['id'] ?? '');
	}//end idOf()
}//end class
