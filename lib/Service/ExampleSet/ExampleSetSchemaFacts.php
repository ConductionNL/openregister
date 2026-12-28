<?php

/**
 * OpenRegister Example Set Schema Facts
 *
 * Schema facts of a register for the example-set loader.
 *
 * What a schema types as text, which writes it allows, and the database ids of a register and a schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Throwable;

/**
 * Schema facts of a register for the example-set loader.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
class ExampleSetSchemaFacts {
	/**
	 * Constructor.
	 *
	 * @param \Closure $service Hands out the object service, or null when it cannot be built.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly \Closure $service,
	) {
	}//end __construct()

	/**
	 * The top-level properties a schema types as text only: a value of one that reads back as a structure (JSON text
	 * the register decodes on read) is to be written as text again. A translatable text is not one of them: it reads
	 * back as its language map, and sent as JSON text it would be stored as that text in every language.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-change-sends-a-text-property-as-text
	 */
	public function textProperties(string $register, string $schema): array {
		$entity = $this->schemaEntity(register: $register, schema: $schema);
		if ($entity === null) {
			return [];
		}

		$text = [];
		foreach (array_filter((array) $entity->getProperties(), 'is_array') as $name => $definition) {
			if ($this->isTextOnly(definition: $definition) === true) {
				$text[] = (string) $name;
			}
		}

		return $text;
	}//end textProperties()

	/**
	 * Whether a property definition types its value as text only (a nullable text included).
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return bool
	 */
	private function isTextOnly(array $definition): bool {
		// A translatable text reads back as a language map, which is its stored shape: not JSON text to encode.
		if (($definition['translatable'] ?? false) === true) {
			return false;
		}

		$type = (array) ($definition['type'] ?? []);
		return in_array('string', $type, true) === true && array_diff($type, ['string', 'null']) === [];
	}//end isTextOnly()

	/**
	 * The object service with the register and schema chosen, or null when it cannot be built or chosen.
	 *
	 * @param string $register The register slug.
	 * @param string|null $schema   The schema slug; null chooses the register only.
	 *
	 * @return ObjectOperationsInterface|null
	 */
	private function selected(string $register, ?string $schema=null): ?ObjectOperationsInterface {
		try {
			$service = ($this->service)();
			$service?->setRegister(register: $register);
			if ($schema !== null) {
				$service?->setSchema(schema: $schema);
			}

			return $service;
		} catch (Throwable) {
			return null;
		}
	}//end selected()

	/**
	 * The schema entity of a register and schema slug, or null when it cannot be read.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return Schema|null
	 */
	private function schemaEntity(string $register, string $schema): ?Schema {
		try {
			return $this->selected(register: $register, schema: $schema)?->getCurrentSchemaEntity();
		} catch (Throwable) {
			return null;
		}
	}//end schemaEntity()

	/**
	 * What a schema lets an update change.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return array{appendOnly: bool, kept: array<int, string>, lenses: array<int, string>} Whether rows are never
	 *         updated, the fields kept as first written (readOnly, immutable), and the lens fields (never stored).
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-sends-only-what-the-schema-lets-a-write-change
	 */
	public function writeRules(string $register, string $schema): array {
		$rules  = ['appendOnly' => false, 'kept' => [], 'lenses' => []];
		$entity = $this->schemaEntity(register: $register, schema: $schema);
		if ($entity === null) {
			return $rules;
		}

		foreach ((array) $entity->getProperties() as $name => $definition) {
			if ($this->isKeptAsWritten(definition: $definition) === true) {
				$rules['kept'][] = (string) $name;
			}
		}

		$rules['appendOnly'] = $entity->isAppendOnly();
		$rules['lenses']     = array_keys($entity->getLenses());

		return $rules;
	}//end writeRules()

	/**
	 * Whether a property definition keeps its value as first written (readOnly or immutable).
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool
	 */
	private function isKeptAsWritten(mixed $definition): bool {
		return is_array($definition) === true
			&& (($definition['readOnly'] ?? false) === true || ($definition[Schema::IMMUTABLE_PROPERTY_KEYWORD] ?? false) === true);
	}//end isKeptAsWritten()

	/**
	 * The database id of a register, or null when the instance has none with that slug.
	 *
	 * @param string $register The register slug.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-register-or-schema-is-named-by-slug-and-written-as-its-id-req-exs-021
	 */
	public function registerId(string $register): ?int {
		try {
			return $this->selected(register: $register)?->getRegister();
		} catch (Throwable) {
			return null;
		}
	}//end registerId()

	/**
	 * The database id of a schema inside a register, or null.
	 *
	 * The schema is looked for inside that register only, never across the instance.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-register-or-schema-is-named-by-slug-and-written-as-its-id-req-exs-021
	 */
	public function schemaId(string $register, string $schema): ?int {
		try {
			return $this->selected(register: $register, schema: $schema)?->getSchema();
		} catch (Throwable) {
			return null;
		}
	}//end schemaId()
}//end class
