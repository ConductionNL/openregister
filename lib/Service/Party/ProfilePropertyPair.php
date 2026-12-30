<?php

/**
 * A profile's definition beside the schema's definition at the same spot, as
 * PartyProfile compares them level by level.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

/**
 * What the profile expects and what the schema declares, at one property or one level of properties.
 *
 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
 */
final class ProfilePropertyPair {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $expected The profile's definition (or properties) here.
	 * @param array<string, mixed> $declared The schema's definition (or properties) here.
	 */
	public function __construct(
		public readonly array $expected,
		public readonly array $declared,
	) {
	}//end __construct()

	/**
	 * The type the profile names here, or null when it names none.
	 *
	 * @return mixed The profile's `type`.
	 *
	 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function expectedType(): mixed {
		return ($this->expected['type'] ?? null);
	}//end expectedType()

	/**
	 * The pair one level down: the profile's `$key` beside the schema's `$key` (`properties` or `items`).
	 *
	 * @param string $key The key to descend into.
	 *
	 * @return self The pair below; the schema side is empty when it lacks the key.
	 *
	 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function below(string $key): self {
		return new self(expected: (array) ($this->expected[$key] ?? []), declared: (array) ($this->declared[$key] ?? []));
	}//end below()
}//end class
