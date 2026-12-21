<?php

/**
 * OpenRegister ViewPresentationRules
 *
 * Checks a saved view's presentation config against the view's schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Search\Service;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;

/**
 * The rules a view's presentation config must meet before it is stored or shown.
 *
 * Moved out of ViewService, which runs them before every save and for a
 * session presentation.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
 */
final class ViewPresentationRules {

	/**
	 * Constructor
	 *
	 * @param SchemaRefInRegister   $schemas      Resolves the view's schema inside its register
	 * @param ObjectAccessInterface $objectAccess Reads the hierarchy a tree view's schema declares (Core port)
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaRefInRegister $schemas,
		private readonly ObjectAccessInterface $objectAccess,
	) {
	}//end __construct()

	/**
	 * Validate a presentation config against the view's schema.
	 *
	 * A null presentation (or an explicit `viewType: table`) is always valid —
	 * `table` has no field to check. A `kanban` presentation must declare a
	 * `groupByField`, and a `calendar` presentation a `dateField` (with an
	 * optional `endDateField`); each declared field MUST be a real property
	 * on the view's (first configured) schema, or the save is rejected. A
	 * `tree` presentation additionally needs a schema that declares a
	 * hierarchy.
	 *
	 * @param array|null $presentation The presentation config to validate, or null
	 * @param array<string, mixed> $query The view's query (used to resolve its schema)
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the presentation cannot render
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	public function validate(?array $presentation, array $query): void {
		if ($presentation === null) {
			return;
		}

		$check = new PresentationCheck(presentation: $presentation, query: $query);
		$viewType = $presentation['viewType'] ?? 'table';

		match ($viewType) {
			'table' => null,
			'kanban' => $this->assertRequiredField(check: $check, path: 'kanban.groupByField'),
			'calendar' => $this->validateCalendarPresentation(check: $check),
			'gallery' => $this->validateGalleryPresentation(check: $check),
			'tree' => $this->validateTreePresentation(check: $check),
			default => throw new InvalidArgumentException('Unknown presentation viewType: ' . (string)$viewType),
		};
	}//end validatePresentationConfig()

	/**
	 * A calendar presentation must declare a dateField, and may declare an
	 * endDateField, each on the view's schema.
	 *
	 * @param PresentationCheck $check The presentation and the view's query
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the presentation cannot render
	 */
	private function validateCalendarPresentation(PresentationCheck $check): void {
		$this->assertRequiredField(check: $check, path: 'calendar.dateField');

		$endDateField = $check->declared(path: 'calendar.endDateField');
		if ($endDateField === null) {
			return;
		}

		if (is_string($endDateField) === false || $endDateField === '') {
			throw new InvalidArgumentException('calendar.endDateField must be a non-empty string when provided');
		}

		$this->assertFieldExistsOnViewSchema(check: $check, path: 'calendar.endDateField');
	}//end validateCalendarPresentation()

	/**
	 * A gallery presentation must declare a titleField; its coverField, when
	 * given, must be a file or image property, every cardFields entry a
	 * property, and cardSize small, medium or large. Without a coverField
	 * the schema's objectImageField is the cover.
	 *
	 * @param PresentationCheck $check The presentation and the view's query
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the presentation cannot render
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-records-as-a-gallery
	 */
	private function validateGalleryPresentation(PresentationCheck $check): void {
		$this->assertRequiredField(check: $check, path: 'gallery.titleField');
		$this->assertGalleryCover(check: $check);
		$this->assertGalleryCardFields(check: $check);

		$size = $check->declared(path: 'gallery.cardSize');
		if ($size !== null && in_array($size, ['small', 'medium', 'large'], true) === false) {
			throw new InvalidArgumentException('Presentation gallery.cardSize must be small, medium or large');
		}
	}//end validateGalleryPresentation()

	/**
	 * A gallery coverField, when given, must be a file or image property of the view's schema.
	 *
	 * @param PresentationCheck $check The presentation and the view's query
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the cover is not such a property
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-records-as-a-gallery
	 */
	private function assertGalleryCover(PresentationCheck $check): void {
		$cover = $check->declared(path: 'gallery.coverField');
		if ($cover === null) {
			return;
		}

		$this->assertRequiredField(check: $check, path: 'gallery.coverField');
		$property = ($this->viewSchema(check: $check, label: 'gallery.coverField')->getProperties()[$cover] ?? []);
		if (self::isFileOrImageProperty(property: $property) === false) {
			throw new InvalidArgumentException(
				'Presentation gallery.coverField "' . $cover . '" is not a file or image property of the view\'s schema'
			);
		}
	}//end assertGalleryCover()

	/**
	 * Every gallery card field must be a property of the view's schema.
	 *
	 * @param PresentationCheck $check The presentation and the view's query
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If cardFields is not a list of the schema's properties
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-records-as-a-gallery
	 */
	private function assertGalleryCardFields(PresentationCheck $check): void {
		$this->assertOptionalPropertyList(check: $check, path: 'gallery.cardFields');
	}//end assertGalleryCardFields()

	/**
	 * A tree presentation needs a schema that declares a hierarchy, a labelField,
	 * and optionally a list of extra fields per node, each a property of that schema.
	 *
	 * The hierarchy is read through ObjectAccessInterface::hierarchyParentOf(),
	 * the same reader access inheritance uses, so a schema declares it once.
	 *
	 * @param PresentationCheck $check The presentation and the view's query
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the schema has no hierarchy or a field is missing or unknown
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-hierarchical-records-as-a-tree
	 */
	private function validateTreePresentation(PresentationCheck $check): void {
		$schema = $this->viewSchema(check: $check, label: 'tree');
		if ($this->objectAccess->hierarchyParentOf(schema: $schema) === null) {
			throw new InvalidArgumentException(
				'A tree presentation requires a schema that declares '
				. Schema::HIERARCHY_ANNOTATION . '; the view\'s schema declares no hierarchy'
			);
		}

		$this->assertRequiredField(check: $check, path: 'tree.labelField');
		$this->assertOptionalPropertyList(check: $check, path: 'tree.fields');
	}//end validateTreePresentation()

	/**
	 * An optional list of field names at a path must, when given, name properties of the view's schema.
	 *
	 * @param PresentationCheck $check The presentation and the view's query
	 * @param string            $path  The list's dotted path, also its label in the error message
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the value is not a list of the schema's properties
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-hierarchical-records-as-a-tree
	 */
	private function assertOptionalPropertyList(PresentationCheck $check, string $path): void {
		$fields = $check->declared(path: $path);
		if ($fields === null) {
			return;
		}

		if (is_array($fields) === false || array_is_list($fields) === false) {
			throw new InvalidArgumentException('Presentation ' . $path . ' must be a list of property names');
		}

		$properties = $this->viewSchema(check: $check, label: $path)->getProperties();
		foreach ($fields as $field) {
			self::assertListedProperty(field: $field, properties: $properties, path: $path);
		}
	}//end assertOptionalPropertyList()

	/**
	 * One entry of a field list must name a property of the view's schema.
	 *
	 * @param mixed                $field      The listed entry
	 * @param array<string, mixed> $properties The schema's properties
	 * @param string               $path       The list's dotted path, also its label in the error message
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the entry is not one of the properties
	 */
	private static function assertListedProperty(mixed $field, array $properties, string $path): void {
		if (is_string($field) === false || array_key_exists($field, $properties) === false) {
			throw new InvalidArgumentException(
				'Presentation ' . $path . ' "' . (string)json_encode($field) . '" is not a property of the view\'s schema'
			);
		}
	}//end assertListedProperty()

	/**
	 * Whether a schema property holds a file or an image: type `file`, a list of files, or format `image`.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return bool True when it can be a gallery cover.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-records-as-a-gallery
	 */
	private static function isFileOrImageProperty(mixed $property): bool {
		if (is_array($property) === false) {
			return false;
		}

		if (($property['format'] ?? '') === 'image') {
			return true;
		}

		$type = self::typeOf(definition: $property);
		return $type === 'file' || ($type === 'array' && self::typeOf(definition: ($property['items'] ?? null)) === 'file');
	}//end isFileOrImageProperty()

	/**
	 * The `type` a property definition declares, or '' when it is not a definition or declares none.
	 *
	 * @param mixed $definition The property (or items) definition.
	 *
	 * @return mixed
	 */
	private static function typeOf(mixed $definition): mixed {
		if (is_array($definition) === false) {
			return '';
		}

		return ($definition['type'] ?? '');
	}//end typeOf()

	/**
	 * A required presentation field (kanban.groupByField, calendar.dateField) must be declared and on the view's schema.
	 *
	 * @param PresentationCheck $check The presentation and the view's query
	 * @param string            $path  The field's dotted path, also its label in the error message
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the field is missing, empty or not on the schema
	 */
	private function assertRequiredField(PresentationCheck $check, string $path): void {
		$field = $check->declared(path: $path);
		if (is_string($field) === false || $field === '') {
			[$viewType] = explode('.', $path, 2);
			throw new InvalidArgumentException('A ' . $viewType . ' presentation requires a non-empty ' . $path);
		}

		$this->assertFieldExistsOnViewSchema(check: $check, path: $path);
	}//end assertRequiredField()

	/**
	 * Assert that the field a presentation declares at a path is a real property on the view's (first) schema.
	 *
	 * Kanban/calendar are single-schema presentations (per design non-goals:
	 * no cross-register kanban), so the first schema referenced by the view's
	 * query is the one validated against.
	 *
	 * @param PresentationCheck $check The presentation and the view's query (holds `schemas`)
	 * @param string            $path  The field's dotted path, also its label in the error message
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If no schema is configured, the schema can't be
	 *                                  resolved, or the field is not one of its properties
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	private function assertFieldExistsOnViewSchema(PresentationCheck $check, string $path): void {
		$field = $check->declared(path: $path);
		$properties = $this->viewSchema(check: $check, label: $path)->getProperties();
		if (array_key_exists($field, $properties) === false) {
			throw new InvalidArgumentException(
				'Presentation ' . $path . ' "' . $field . '" is not a property of the view\'s schema'
			);
		}
	}//end assertFieldExistsOnViewSchema()

	/**
	 * The view's (first) schema, resolved.
	 *
	 * @param PresentationCheck $check The presentation and the view's query (holds `schemas`)
	 * @param string            $label Human-readable label for the error message
	 *
	 * @return Schema
	 *
	 * @throws InvalidArgumentException If no schema is configured or the schema can't be resolved
	 */
	private function viewSchema(PresentationCheck $check, string $label): Schema {
		$schemaRef = $check->schemaRef();
		if ($schemaRef === null || $schemaRef === '') {
			throw new InvalidArgumentException(
				'Cannot validate ' . $label . ': the view has no schema configured to validate against'
			);
		}

		return $this->resolvedSchema(check: $check, label: $label);
	}//end viewSchema()

	/**
	 * The view's schema, looked up in the view's own register first: a slug two
	 * registers share names the schema of the register this view queries.
	 *
	 * @param PresentationCheck $check The presentation and the view's query (holds `schemas`)
	 * @param string            $label Human-readable label for the error message
	 *
	 * @return Schema
	 *
	 * @throws InvalidArgumentException If the schema can't be resolved
	 */
	private function resolvedSchema(PresentationCheck $check, string $label): Schema {
		try {
			return $this->schemas->find(schemaRef: $check->schemaRef(), register: $check->registerRef());
		} catch (Exception $e) {
			throw new InvalidArgumentException(
				'Cannot validate ' . $label . ': schema "' . $check->schemaRef() . '" could not be resolved',
				0,
				$e
			);
		}
	}//end resolvedSchema()
}//end class
