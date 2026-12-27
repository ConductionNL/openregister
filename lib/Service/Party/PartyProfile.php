<?php

/**
 * A party profile: a named set of properties OpenRegister ships, which a party
 * schema declares it carries.
 *
 * Every app that keeps organisations used to grow its own fields for the same
 * facts. A profile names them once, so a schema that declares one can be
 * checked against it and every app keeps the same record shape.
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
 * A shipped profile, and where a schema's properties depart from it.
 *
 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
 */
final class PartyProfile {

	/**
	 * Constructor.
	 *
	 * @param string               $name       The profile's name.
	 * @param array<string, mixed> $properties The properties the profile names, as JSON Schema.
	 */
	public function __construct(
		private readonly string $name,
		private readonly array $properties,
	) {
	}//end __construct()

	/**
	 * The profile's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function name(): string {
		return $this->name;
	}//end name()

	/**
	 * The properties the profile names, as JSON Schema.
	 *
	 * @return array<string, mixed> The properties.
	 *
	 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function properties(): array {
		return $this->properties;
	}//end properties()

	/**
	 * Where a schema's properties depart from the profile: a property it
	 * leaves out, or one it declares with another type. Array items and
	 * nested objects are compared the same way, so an officer row with its
	 * date under another name is named too.
	 *
	 * @param array<string, mixed> $declared The schema's properties.
	 *
	 * @return array<int, array{code: string, message: string}> One entry per departure; empty when the schema carries the profile.
	 *
	 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function departures(array $declared): array {
		return $this->compare(expected: $this->properties, declared: $declared, prefix: '');
	}//end departures()

	/**
	 * Compare one level of properties, then descend into objects and array items.
	 *
	 * @param array<string, mixed> $expected The profile's properties at this level.
	 * @param array<string, mixed> $declared The schema's properties at this level.
	 * @param string               $prefix   The dotted path of this level, '' at the top.
	 *
	 * @return array<int, array{code: string, message: string}> The departures.
	 */
	private function compare(array $expected, array $declared, string $prefix): array {
		$departures = [];
		foreach ($expected as $name => $definition) {
			$path = $prefix.$name;
			if (is_array(($declared[$name] ?? null)) === false) {
				$departures[] = $this->departure(
					code: 'party.profile-missing-property',
					message: sprintf('does not declare "%s".', $path)
				);
				continue;
			}

			$departures = array_merge(
				$departures,
				$this->compareProperty(expected: (array) $definition, declared: $declared[$name], path: $path)
			);
		}

		return $departures;
	}//end compare()

	/**
	 * Compare one property: its type, then what it contains.
	 *
	 * @param array<string, mixed> $expected The profile's definition.
	 * @param array<string, mixed> $declared The schema's definition.
	 * @param string               $path     The dotted path of the property.
	 *
	 * @return array<int, array{code: string, message: string}> The departures.
	 */
	private function compareProperty(array $expected, array $declared, string $path): array {
		$type = ($expected['type'] ?? null);
		if (is_string($type) === true && ($declared['type'] ?? null) !== $type) {
			return [$this->typeMismatch(declared: $declared, type: $type, path: $path)];
		}

		return $this->compareContents(type: $type, expected: $expected, declared: $declared, path: $path);
	}//end compareProperty()

	/**
	 * The departure for a property declared with another type than the profile's.
	 *
	 * @param array<string, mixed> $declared The schema's definition.
	 * @param string               $type     The profile's type.
	 * @param string               $path     The dotted path of the property.
	 *
	 * @return array{code: string, message: string} The departure.
	 */
	private function typeMismatch(array $declared, string $type, string $path): array {
		return $this->departure(
			code: 'party.profile-type-mismatch',
			message: sprintf('declares "%s" as %s, the profile as %s.', $path, json_encode(($declared['type'] ?? null)), $type)
		);
	}//end typeMismatch()

	/**
	 * Compare what an object property holds, or what an array property's items hold.
	 *
	 * @param mixed                $type     The profile's type, when it names one.
	 * @param array<string, mixed> $expected The profile's definition.
	 * @param array<string, mixed> $declared The schema's definition.
	 * @param string               $path     The dotted path of the property.
	 *
	 * @return array<int, array{code: string, message: string}> The departures.
	 */
	private function compareContents(mixed $type, array $expected, array $declared, string $path): array {
		if ($type === 'object' && is_array(($expected['properties'] ?? null)) === true) {
			return $this->compare(
				expected: $expected['properties'],
				declared: (array) ($declared['properties'] ?? []),
				prefix: $path.'.'
			);
		}

		if ($type === 'array' && is_array(($expected['items'] ?? null)) === true) {
			return $this->compareProperty(
				expected: $expected['items'],
				declared: (array) ($declared['items'] ?? []),
				path: $path.'[]'
			);
		}

		return [];
	}//end compareContents()

	/**
	 * One departure, its message naming the profile.
	 *
	 * @param string $code    The error code.
	 * @param string $message What departs, completing "The schema ...".
	 *
	 * @return array{code: string, message: string} The departure.
	 */
	private function departure(string $code, string $message): array {
		return [
			'code' => $code,
			'message' => sprintf('x-openregister-party profile "%s": the schema %s', $this->name, $message),
		];
	}//end departure()
}//end class
