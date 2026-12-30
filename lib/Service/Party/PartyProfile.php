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
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

/**
 * A shipped profile, and where a schema's properties depart from it.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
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
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function name(): string {
		return $this->name;
	}//end name()

	/**
	 * The properties the profile names, as JSON Schema.
	 *
	 * @return array<string, mixed> The properties.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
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
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function departures(array $declared): array {
		return $this->compare(pair: new ProfilePropertyPair(expected: $this->properties, declared: $declared), prefix: '');
	}//end departures()

	/**
	 * Compare one level of properties, then descend into objects and array items.
	 *
	 * @param ProfilePropertyPair $pair   The profile's and the schema's properties at this level.
	 * @param string              $prefix The dotted path of this level, '' at the top.
	 *
	 * @return array<int, array{code: string, message: string}> The departures.
	 */
	private function compare(ProfilePropertyPair $pair, string $prefix): array {
		$departures = [];
		foreach ($pair->expected as $name => $definition) {
			$path     = $prefix.$name;
			$declared = ($pair->declared[$name] ?? null);
			if (is_array($declared) === false) {
				$departures[] = [$this->missingProperty(path: $path)];
				continue;
			}

			$departures[] = $this->compareProperty(pair: new ProfilePropertyPair(expected: (array) $definition, declared: $declared), path: $path);
		}

		return array_merge([], ...$departures);
	}//end compare()

	/**
	 * The departure for a property the profile expects and the schema does not declare.
	 *
	 * @param string $path The dotted path of the property.
	 *
	 * @return array{code: string, message: string} The departure.
	 */
	private function missingProperty(string $path): array {
		return $this->departure(code: 'party.profile-missing-property', message: sprintf('does not declare "%s".', $path));
	}//end missingProperty()

	/**
	 * Compare one property: its type, then what it contains.
	 *
	 * @param ProfilePropertyPair $pair The profile's and the schema's definition.
	 * @param string              $path The dotted path of the property.
	 *
	 * @return array<int, array{code: string, message: string}> The departures.
	 */
	private function compareProperty(ProfilePropertyPair $pair, string $path): array {
		$type = $pair->expectedType();
		if (is_string($type) === true && ($pair->declared['type'] ?? null) !== $type) {
			return [$this->typeMismatch(pair: $pair, path: $path)];
		}

		return $this->compareContents(pair: $pair, path: $path);
	}//end compareProperty()

	/**
	 * The departure for a property declared with another type than the profile's.
	 *
	 * @param ProfilePropertyPair $pair The profile's definition, which names a type, and the schema's.
	 * @param string              $path The dotted path of the property.
	 *
	 * @return array{code: string, message: string} The departure.
	 */
	private function typeMismatch(ProfilePropertyPair $pair, string $path): array {
		return $this->departure(
			code: 'party.profile-type-mismatch',
			message: sprintf('declares "%s" as %s, the profile as %s.', $path, json_encode(($pair->declared['type'] ?? null)), (string) $pair->expectedType())
		);
	}//end typeMismatch()

	/**
	 * Compare what an object property holds, or what an array property's items hold.
	 *
	 * @param ProfilePropertyPair $pair The profile's definition, its type under `type` when it names one, and the schema's.
	 * @param string              $path The dotted path of the property.
	 *
	 * @return array<int, array{code: string, message: string}> The departures.
	 */
	private function compareContents(ProfilePropertyPair $pair, string $path): array {
		$type = $pair->expectedType();
		if ($type === 'object' && is_array(($pair->expected['properties'] ?? null)) === true) {
			return $this->compare(pair: $pair->below(key: 'properties'), prefix: $path.'.');
		}

		if ($type === 'array' && is_array(($pair->expected['items'] ?? null)) === true) {
			return $this->compareProperty(pair: $pair->below(key: 'items'), path: $path.'[]');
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
