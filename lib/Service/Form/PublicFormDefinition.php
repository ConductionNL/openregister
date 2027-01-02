<?php

/**
 * What a visitor without an account sees of a form: its title, description, fields and steps.
 *
 * A form is open to such a visitor when it declares `access: "anonymous"`. A
 * form that declares any other `access` stays closed to them. A form without
 * `access` keeps the older `audience` reading: open when it is `public`, the
 * default. The form must be published and must write somewhere, as for a
 * submit ({@see FormDefinitionResolver}).
 *
 * The fields are the form's own `fields` when it declares them, else they
 * are derived from the properties of the schema its single write targets.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Throwable;

/**
 * Reads a stored form for the public form page.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md
 */
class PublicFormDefinition {

	/**
	 * The `access` that opens a form to visitors without an account.
	 *
	 * @var string
	 */
	public const ACCESS_ANONYMOUS = 'anonymous';

	/**
	 * Schema property types and the form field type each renders as.
	 *
	 * @var array<string, string>
	 */
	private const FIELD_TYPES = [
		'string'  => 'string',
		'integer' => 'number',
		'number'  => 'number',
		'boolean' => 'boolean',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object operations, read without RBAC: the form decides who may open it.
	 * @param SchemaMapperInterface $schemas The schema mapper, for fields derived from the destination.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The form as a visitor without an account may see it, or null when it is not open to them.
	 *
	 * @param string $formId The form id.
	 *
	 * @return array{id: string, title: string, description: string, fields: array<int, array<string, mixed>>, steps: array<int, mixed>}|null The form.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md
	 */
	public function forVisitor(string $formId): ?array {
		$body   = $this->bodyOf(formId: $formId);
		$writes = self::openWritesOf(body: $body);
		if ($writes === []) {
			return null;
		}

		$form = [
			'id'          => $formId,
			'title'       => (string)($body['title'] ?? $body['name'] ?? ''),
			'description' => (string)($body['description'] ?? ''),
			'fields'      => $this->fieldsOf(body: $body, writes: $writes),
			'steps'       => self::listOf(value: ($body['steps'] ?? [])),
		];

		return self::withIndexable(form: $form, body: $body);
	}//end forVisitor()

	/**
	 * The writes of a form open to visitors; empty when it is unpublished, closed to them or writes nothing.
	 *
	 * @param array<string, mixed> $body The form body.
	 *
	 * @return array<int, array<string, mixed>> The writes.
	 */
	private static function openWritesOf(array $body): array {
		if (self::isPublished(body: $body) === false || self::opensToVisitors(body: $body) === false) {
			return [];
		}

		return self::writesOf(body: $body);
	}//end openWritesOf()

	/**
	 * The form with the body's `indexable` answer, when the body declares one.
	 *
	 * Only a declared answer is passed on, so a form that declares nothing reads as before.
	 *
	 * @param array<string, mixed> $form The visitor's form.
	 * @param array<string, mixed> $body The form body.
	 *
	 * @return array<string, mixed> The form.
	 */
	private static function withIndexable(array $form, array $body): array {
		if (is_bool($body['indexable'] ?? null) === true) {
			$form['indexable'] = $body['indexable'];
		}

		return $form;
	}//end withIndexable()

	/**
	 * Whether a form opens to a visitor without an account.
	 *
	 * @param array<string, mixed> $body The form body.
	 *
	 * @return bool True for `access: anonymous`, or no `access` and a public audience.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md
	 */
	public static function opensToVisitors(array $body): bool {
		if (array_key_exists('access', $body) === true) {
			return $body['access'] === self::ACCESS_ANONYMOUS;
		}

		$audience = (string)($body['audience'] ?? 'public');
		return $audience === '' || $audience === 'public';
	}//end opensToVisitors()

	/**
	 * The stored form body; empty when it cannot be read.
	 *
	 * @param string $formId The form id.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function bodyOf(string $formId): array {
		try {
			$entity = $this->objects->find(id: $formId, options: new ObjectFindOptions(audit: false), access: ObjectAccess::Unscoped);
		} catch (Throwable) {
			return [];
		}

		if ($entity === null) {
			return [];
		}

		return $entity->getObject();
	}//end bodyOf()

	/**
	 * Whether the form is published.
	 *
	 * @param array<string, mixed> $body The form body.
	 *
	 * @return bool True when published.
	 */
	private static function isPublished(array $body): bool {
		return ($body['status'] ?? null) === 'published' || ($body['published'] ?? null) === true;
	}//end isPublished()

	/**
	 * The form's writes: its `writes`, or its single `destination`.
	 *
	 * @param array<string, mixed> $body The form body.
	 *
	 * @return array<int, array<string, mixed>> The writes.
	 */
	private static function writesOf(array $body): array {
		$writes = self::listOf(value: ($body['writes'] ?? []));
		if ($writes !== []) {
			return array_values(array_filter($writes, 'is_array'));
		}

		return self::destinationWrite(body: $body);
	}//end writesOf()

	/**
	 * The single write a legacy `destination` declares, or none when it names no schema.
	 *
	 * @param array<string, mixed> $body The form body.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function destinationWrite(array $body): array {
		$destination = ($body['destination'] ?? null);
		if (is_array($destination) === false || trim((string)($destination['schema'] ?? '')) === '') {
			return [];
		}

		return [['register' => ($destination['register'] ?? null), 'schema' => $destination['schema']]];
	}//end destinationWrite()

	/**
	 * The fields to render: the form's own, else derived from the single write's schema.
	 *
	 * @param array<string, mixed>             $body   The form body.
	 * @param array<int, array<string, mixed>> $writes The form's writes.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 */
	private function fieldsOf(array $body, array $writes): array {
		$declared = array_values(
			array_filter(
				self::listOf(value: ($body['fields'] ?? [])),
				static fn (mixed $field): bool => is_array($field) === true && is_string($field['key'] ?? null) === true
			)
		);
		if ($declared !== [] || count($writes) !== 1) {
			return $declared;
		}

		return self::fieldsFromSchema(schema: $this->schemaOf(write: $writes[0]));
	}//end fieldsOf()

	/**
	 * Form fields for a schema's plain properties, in declaration order.
	 *
	 * Objects, arrays, read-only and underscore-prefixed properties are left out:
	 * a visitor fills in values, not structures or system fields.
	 *
	 * @param array{properties: array<string, mixed>, required: array<int, string>} $schema The schema.
	 *
	 * @return array<int, array<string, mixed>> The fields.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md
	 */
	public static function fieldsFromSchema(array $schema): array {
		$fields = [];
		foreach ($schema['properties'] as $key => $property) {
			$key = (string)$key;
			if (self::isFillable(key: $key, property: $property) === false) {
				continue;
			}

			$field = self::fieldFor(key: $key, property: $property);
			if ($field !== null) {
				$field['required'] = in_array($key, $schema['required'], true);
				$fields[] = $field;
			}
		}

		return $fields;
	}//end fieldsFromSchema()

	/**
	 * Whether a visitor fills in this property: a plain, writable, non-system one.
	 *
	 * @param string $key      The property name.
	 * @param mixed  $property The property definition.
	 *
	 * @return bool True when it may become a field.
	 */
	private static function isFillable(string $key, mixed $property): bool {
		return is_array($property) === true && str_starts_with($key, '_') === false && ($property['readOnly'] ?? false) !== true;
	}//end isFillable()

	/**
	 * The field for one property, or null for a type a visitor does not fill in.
	 *
	 * @param string               $key      The property name.
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @return array<string, mixed>|null The field.
	 */
	private static function fieldFor(string $key, array $property): ?array {
		$type = self::FIELD_TYPES[(string)($property['type'] ?? 'string')] ?? null;
		if ($type === null) {
			return null;
		}

		$field = ['key' => $key, 'label' => (string)($property['title'] ?? $key), 'type' => $type];

		return self::withEnum(field: self::withDescription(field: $field, property: $property), property: $property);
	}//end fieldFor()

	/**
	 * A field with the property's description added when it has a non-blank one.
	 *
	 * @param array<string, mixed> $field    The field so far.
	 * @param array<string, mixed> $property The schema property.
	 *
	 * @return array<string, mixed>
	 */
	private static function withDescription(array $field, array $property): array {
		$description = ($property['description'] ?? null);
		if (is_string($description) === true && $description !== '') {
			$field['description'] = $description;
		}

		return $field;
	}//end withDescription()

	/**
	 * A string field turned into a choice when its property lists allowed values.
	 *
	 * @param array<string, mixed> $field    The field so far.
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @return array<string, mixed> The field.
	 */
	private static function withEnum(array $field, array $property): array {
		$enum = ($property['enum'] ?? null);
		if ($field['type'] !== 'string' || is_array($enum) === false || $enum === []) {
			return $field;
		}

		$field['type'] = 'enum';
		$field['enum'] = array_values($enum);
		return $field;
	}//end withEnum()

	/**
	 * The properties and required list of a write's schema; empty when it cannot be read.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return array{properties: array<string, mixed>, required: array<int, string>} The schema.
	 */
	private function schemaOf(array $write): array {
		try {
			$schema = $this->schemas->find((string)($write['schema'] ?? ''), _multitenancy: false);
		} catch (Throwable) {
			return ['properties' => [], 'required' => []];
		}

		return [
			'properties' => self::listOf(value: $schema->getProperties()),
			'required'   => array_values(array_filter(self::listOf(value: $schema->getRequired()), 'is_string')),
		];
	}//end schemaOf()

	/**
	 * The value when it is an array, else an empty one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed> The array.
	 */
	private static function listOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end listOf()
}//end class
