<?php
/**
 * The x-openregister-consent properties of the schema an object belongs to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * Reads the consent-shaped properties a schema declares, keyed by property name.
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */
class ConsentSchemaProperties {

	/**
	 * The dialect key a schema property carries.
	 *
	 * @var string
	 */
	private const ANNOTATION_KEY = 'x-openregister-consent';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas Resolves the schema an object belongs to.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The consent properties of the object's schema; empty when it names none or no schema.
	 *
	 * @param ObjectEntity $object The object being saved.
	 *
	 * @return array<string, array<string, mixed>> Each consent property's annotation, by name.
	 *
	 * @spec openspec/specs/consent-evidence-envelope/spec.md#requirement-a-schema-may-declare-a-property-as-consent-shaped-via-x-openregister-consent
	 */
	public function of(ObjectEntity $object): array {
		$reference = (string)$object->getSchema();
		if ($reference === '') {
			return [];
		}

		$schema = $this->schemas->find(id: $reference, _rbac: false, _multitenancy: false);
		return $this->consentProperties(schema: $schema);
	}//end of()

	/**
	 * The `x-openregister-consent` properties declared on a schema, keyed by property name.
	 *
	 * @param Schema $schema The schema to inspect.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function consentProperties(Schema $schema): array {
		$properties = $schema->getProperties();

		$found = [];
		foreach ($properties as $name => $definition) {
			$annotation = self::consentAnnotationOf(definition: $definition);
			if ($annotation !== null) {
				$found[(string)$name] = $annotation;
			}
		}

		return $found;
	}//end consentProperties()

	/**
	 * The `x-openregister-consent` declaration of one property definition, or null.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return array<string, mixed>|null The declaration.
	 */
	private static function consentAnnotationOf(mixed $definition): ?array {
		if (is_array($definition) === false) {
			return null;
		}

		$annotation = ($definition[self::ANNOTATION_KEY] ?? null);
		if (is_array($annotation) === false) {
			return null;
		}

		return $annotation;
	}//end consentAnnotationOf()
}//end class
