<?php

/**
 * OpenRegister ExampleSetSchemaLookup
 *
 * Answers what a register and schema slug stand for on this instance: their ids, the text-only properties and what an update may change.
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
use OCA\OpenRegister\Service\ObjectService;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * ExampleSetSchemaLookup
 *
 * Answers what a register and schema slug stand for on this instance: their ids, the text-only properties and what an update may change.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetSchemaLookup {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out ObjectOperationsInterface.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * OpenRegister's ObjectService, or null when it cannot be built.
	 *
	 * @return ObjectOperationsInterface|null
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function service(): ?ObjectOperationsInterface {
		try {
			$service = $this->container->get(ObjectOperationsInterface::class);
		} catch (Throwable) {
			return null;
		}

		if ($service instanceof ObjectService) {
			return $service;
		}

		return null;
	}//end service()

	/**
	 * Whether this instance has the register and the register carries the schema.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function offers(string $register, string $schema): bool {
		return $this->schemaId(register: $register, schema: $schema) !== null;
	}//end offers()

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
	 * The schema entity of a register and schema slug, or null when it cannot be read.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 *
	 * @return Schema|null
	 */
	private function schemaEntity(string $register, string $schema): ?Schema {
		$service = $this->service();
		if ($service === null) {
			return null;
		}

		try {
			$service->setRegister(register: $register);
			$service->setSchema(schema: $schema);
			return $service->getCurrentSchemaEntity();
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
		$service = $this->service();
		if ($service === null) {
			return null;
		}

		try {
			$service->setRegister(register: $register);

			return $service->getRegister();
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
		$service = $this->service();
		if ($service === null) {
			return null;
		}

		try {
			$service->setRegister(register: $register);
			$service->setSchema(schema: $schema);

			return $service->getSchema();
		} catch (Throwable) {
			return null;
		}
	}//end schemaId()
}//end class
