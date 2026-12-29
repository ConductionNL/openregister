<?php

/**
 * OpenRegister SchemaJson
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

/**
 * The JSON form of a schema, in its fixed key order: identity, content,
 * ownership, composition, linked items, then the optional catalogue block.
 *
 * The classification, catalogue and former slugs appear only when set, so a
 * schema without them serialises exactly as it did before they existed.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class SchemaJson {

	/**
	 * The behaviour fields that follow `required` and `properties` in the output, in order; null when unset.
	 */
	private const BEHAVIOUR_FIELDS = [
		'archive',
		'source',
		'hardValidation',
		'immutable',
		'appendOnly',
		'searchable',
		'smartPickerEnabled',
	];

	/**
	 * The dates and ownership fields, in output order.
	 *
	 * @var string[]
	 */
	private const OWNERSHIP_FIELDS = [
		'updated', 'created', 'maxDepth', 'owner', 'application', 'organisation',
		'groups', 'authorization', 'sharedWith', 'deleted',
	];

	/**
	 * The linked Nextcloud items, serialised under an underscore prefix.
	 *
	 * @var string[]
	 */
	private const LINKS = ['mail', 'contacts', 'notes', 'todos', 'calendar', 'talk', 'deck'];

	/**
	 * The serialised schema.
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public function serialise(array $fields): array {
		return array_merge(
			$this->identity(fields: $fields),
			$this->content(fields: $fields),
			$this->ownership(fields: $fields),
			$this->composition(fields: $fields),
			$this->links(fields: $fields),
			$this->catalogue(fields: $fields)
		);
	}//end serialise()

	/**
	 * Id, names, version and icon.
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function identity(array $fields): array {
		return [
			'id' => ($fields['id'] ?? null),
			'uuid' => ($fields['uuid'] ?? null),
			'uri' => ($fields['uri'] ?? null),
			'slug' => ($fields['slug'] ?? null),
			'title' => ($fields['title'] ?? null),
			'description' => ($fields['description'] ?? null),
			'version' => ($fields['version'] ?? null),
			'summary' => ($fields['summary'] ?? null),
			'icon' => ($fields['icon'] ?? null),
		];
	}//end identity()

	/**
	 * The content and behaviour fields.
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function content(array $fields): array {
		$properties = ($fields['properties'] ?? []);
		$content    = [
			'required' => $this->requiredWithFlaggedProperties(
				required: ($fields['required'] ?? []),
				properties: $properties
			),
			'properties' => (new PropertySourceConfigShape())->forOutput(properties: $properties),
		];

		return array_merge($content, $this->picked(fields: $fields, names: self::BEHAVIOUR_FIELDS));
	}//end content()

	/**
	 * The named fields in the order given, null for one that is unset.
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 * @param string[]             $names  The field names to pick.
	 *
	 * @return array<string, mixed>
	 */
	private function picked(array $fields, array $names): array {
		$picked = [];
		foreach ($names as $name) {
			$picked[$name] = ($fields[$name] ?? null);
		}

		return $picked;
	}//end picked()

	/**
	 * The `required` list plus every property flagged `required: true`.
	 *
	 * @param array<int, string>   $required   The schema's required list.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 */
	private function requiredWithFlaggedProperties(array $required, array $properties): array {
		foreach ($properties as $propertyKey => $property) {
			if (($property['required'] ?? null) === true && in_array($propertyKey, $required) === false) {
				$required[] = $propertyKey;
			}
		}

		return $required;
	}//end requiredWithFlaggedProperties()

	/**
	 * The dates and ownership fields.
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function ownership(array $fields): array {
		$ownership = $this->picked(fields: $fields, names: self::OWNERSHIP_FIELDS);
		// The dates as ISO 8601; sharedWith is a list even when unset.
		foreach (['updated', 'created', 'deleted'] as $date) {
			$ownership[$date] = $ownership[$date]?->format('c');
		}

		$ownership['sharedWith'] = ($ownership['sharedWith'] ?? []);

		return $ownership;
	}//end ownership()

	/**
	 * The configuration and composition fields.
	 *
	 * `exportable` mirrors `configuration.exportable`, the one place the flag is
	 * stored, and is served at the top level too because that is where the
	 * index page's Export menu reads it (or#4103).
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function composition(array $fields): array {
		$configuration = ($fields['configuration'] ?? null);

		return [
			'configuration' => $configuration,
			'exportable' => (($configuration['exportable'] ?? false) === true),
			'allOf' => ($fields['allOf'] ?? null),
			'oneOf' => ($fields['oneOf'] ?? null),
			'anyOf' => ($fields['anyOf'] ?? null),
			'facets' => ($fields['facets'] ?? null),
			'hooks' => ($fields['hooks'] ?? null),
		];
	}//end composition()

	/**
	 * The linked-item blocks, the draft and, on a renamed schema, its former slugs.
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	private function links(array $fields): array {
		$links = [];
		foreach (self::LINKS as $link) {
			$links['_'.$link] = ($fields[$link] ?? null);
		}

		$links['draft'] = ($fields['draft'] ?? null);

		$formerSlugs = ($fields['formerSlugs'] ?? null);
		if ($formerSlugs !== null && $formerSlugs !== []) {
			$links['formerSlugs'] = $formerSlugs;
		}

		return $links;
	}//end links()

	/**
	 * The classification and catalogue block, only the parts that are set.
	 *
	 * @param array<string, mixed> $fields The schema's field values by name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/schema-catalogue-metadata/spec.md#requirement-a-schema-carries-catalogue-metadata
	 */
	private function catalogue(array $fields): array {
		$block = [];
		foreach (['classification', 'catalogue'] as $key) {
			if (($fields[$key] ?? null) !== null) {
				$block[$key] = $fields[$key];
			}
		}

		return $block;
	}//end catalogue()
}//end class
