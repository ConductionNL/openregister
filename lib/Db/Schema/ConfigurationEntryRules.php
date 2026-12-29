<?php

/**
 * ConfigurationEntryRules: which rule validates one schema configuration key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;

/**
 * Routes one configuration key to the rule that validates or converts its value.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class ConfigurationEntryRules {
	/**
	 * The schema's declared properties, which a write-only path must be rooted at.
	 *
	 * @var array|null
	 */
	private readonly ?array $properties;

	/**
	 * The value rules of the plain keys.
	 *
	 * @var ConfigurationValueRules
	 */
	private readonly ConfigurationValueRules $values;

	/**
	 * The linkRoles and partyKinds vocabularies.
	 *
	 * @var VocabularyEntries
	 */
	private readonly VocabularyEntries $vocabulary;

	/**
	 * The check that a shacl slice body parses, when one is bound.
	 *
	 * @var ShaclShapesBodyCheckInterface|null
	 */
	private readonly ?ShaclShapesBodyCheckInterface $shapesBodies;

	/**
	 * Constructor.
	 *
	 * @param array|null                                 $properties    The schema's declared properties.
	 * @param CalendarDateDeclarationCheckInterface|null $calendarDates The check of a calendar-provider block's declared dates.
	 * @param ShaclShapesBodyCheckInterface|null         $shapesBodies  The check that a shacl slice body parses.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function __construct(
		?array $properties,
		?CalendarDateDeclarationCheckInterface $calendarDates=null,
		?ShaclShapesBodyCheckInterface $shapesBodies=null
	) {
		$this->properties   = $properties;
		$this->shapesBodies = $shapesBodies;
		$this->values = new ConfigurationValueRules(calendarDates: $calendarDates);
		$this->vocabulary = new VocabularyEntries();
	}//end __construct()

	/**
	 * Validate a single configuration entry.
	 *
	 * Each key is validated in isolation (#419): the caller wraps this in a
	 * try/catch, and an invalid value drops only the offending key instead of
	 * the whole configuration. Unknown keys are not stored, and unknown
	 * `x-openregister-*` keys are recorded by ConfigurationValidator.
	 *
	 * @param int|string $key   Configuration key.
	 * @param mixed      $value Raw value for the key.
	 *
	 * @throws \InvalidArgumentException If the value is invalid for the key.
	 *
	 * @return array<int, mixed> The value to store as a one-element list; empty when the key is not stored.
	 */
	public function validateConfigurationEntry(int|string $key, mixed $value): array {
		if (self::isField(kind: 'string', key: $key) === true) {
			return [$this->values->validateStringConfigValue(key: $key, value: $value)];
		}

		if ($this->validatesRawConfigurationValue(key: (string)$key, value: $value) === true
			|| self::isField(kind: 'passThrough', key: $key) === true
		) {
			return [$value];
		}

		return $this->convertedConfigurationValue(key: (string)$key, value: $value);
	}//end validateConfigurationEntry()

	/**
	 * Validate a key whose value is stored as given.
	 *
	 * @param string $key   Configuration key.
	 * @param mixed  $value Raw value for the key.
	 *
	 * @throws \InvalidArgumentException If the value is invalid for the key.
	 *
	 * @return bool True when the key is one of these and its value passed.
	 */
	private function validatesRawConfigurationValue(string $key, mixed $value): bool {
		if (self::isField(kind: 'bool', key: $key) === true) {
			$this->values->validateBoolConfigValue(key: $key, value: $value);
			return true;
		}

		// A `calendarProvider` that is not an array is passed through unvalidated.
		if ($key === 'calendarProvider' && is_array($value) === true) {
			$this->values->validateCalendarProviderConfig(config: $value);
			return true;
		}

		return $this->validatesShapedConfigurationValue(key: $key, value: $value);
	}//end validatesRawConfigurationValue()

	/**
	 * Validate the tag, linked-type, shacl and mail-template keys, stored as given.
	 *
	 * @param string $key   The configuration key.
	 * @param mixed  $value The value given for that key.
	 *
	 * @throws \InvalidArgumentException If the tags, linked types, shacl block or mail template are invalid.
	 *
	 * @return bool Whether the key is one of these four (its value then passed).
	 */
	private function validatesShapedConfigurationValue(string $key, mixed $value): bool {
		if ($key === 'allowedTags') {
			$this->values->validateAllowedTagsValue(value: $value);
			return true;
		}

		if ($key === 'linkedTypes') {
			(new LinkedTypesRule())->validateLinkedTypesValue(value: $value);
			return true;
		}

		if ($key === ShaclConfigurationRule::KEY) {
			(new ShaclConfigurationRule(bodies: $this->shapesBodies))->validate(value: $value);
			return true;
		}

		return $this->validatesMailTemplateConfigurationValue(key: $key, value: $value);
	}//end validatesShapedConfigurationValue()

	/**
	 * Check `mailObjectTemplate`, which is stored as given once it passes.
	 *
	 * @param string $key   The key being validated.
	 * @param mixed  $value What the configuration gives for it.
	 *
	 * @throws \InvalidArgumentException If the template is not a flat map of scalars.
	 *
	 * @return bool Whether the key was `mailObjectTemplate`.
	 */
	private function validatesMailTemplateConfigurationValue(string $key, mixed $value): bool {
		if ($key !== 'mailObjectTemplate') {
			return false;
		}

		$this->values->validateMailObjectTemplateValue(value: $value);
		return true;
	}//end validatesMailTemplateConfigurationValue()

	/**
	 * Validate a key whose value is normalised before it is stored.
	 *
	 * `draftLifetimeDays` (decisions 216 and 228) is read by DraftStatusPolicy
	 * and acted on by DraftExpiryJob. Absent or null means the default of 30
	 * days, so null is not stored.
	 *
	 * @param string $key   The configuration key.
	 * @param mixed  $value The value given for that key.
	 *
	 * @throws \InvalidArgumentException If the value cannot be normalised.
	 *
	 * @return array<int, mixed> The normalised value as a one-element list; empty when nothing is stored for the key.
	 */
	private function convertedConfigurationValue(string $key, mixed $value): array {
		if ($key === 'draftLifetimeDays') {
			return $this->draftLifetimeEntry(value: $value);
		}

		if (in_array($key, ['linkRoles', 'partyKinds'], true) === true) {
			return [$this->validateVocabularyValue(key: $key, value: $value)];
		}

		return $this->declaredPathOrAnnotationValue(key: $key, value: $value);
	}//end convertedConfigurationValue()

	/**
	 * Validate a preview URL template, a write-only path list or any other annotation value.
	 *
	 * @param string $key   The configuration key.
	 * @param mixed  $value The value given for that key.
	 *
	 * @throws \InvalidArgumentException If the value is invalid for the key.
	 *
	 * @return array<int, mixed> The normalised value as a one-element list; empty when nothing is stored for the key.
	 */
	private function declaredPathOrAnnotationValue(string $key, mixed $value): array {
		if ($key === PreviewUrlTemplate::KEY) {
			return $this->previewUrlEntry(value: $value);
		}

		if ($key === Schema::WRITEONLY_PATHS_ANNOTATION) {
			return [(new WriteOnlyPathsDeclaration())->validateWriteOnlyPathsValue(value: $value, properties: $this->properties)];
		}

		return $this->annotationConfigurationValue(key: $key, value: $value);
	}//end declaredPathOrAnnotationValue()

	/**
	 * The `draftLifetimeDays` value to store, as a one-element list; empty for null, which means the default.
	 *
	 * @param mixed $value Raw value for the key.
	 *
	 * @throws \InvalidArgumentException If the value is invalid.
	 *
	 * @return array<int, int|false>
	 */
	private function draftLifetimeEntry(mixed $value): array {
		if ($value === null) {
			return [];
		}

		return [$this->values->validateDraftLifetimeValue(value: $value)];
	}//end draftLifetimeEntry()

	/**
	 * The `previewUrl` template to store, as a one-element list; empty when none is declared.
	 *
	 * @param mixed $value Raw value for the key.
	 *
	 * @throws \InvalidArgumentException If the value is not a usable URL template.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	private function previewUrlEntry(mixed $value): array {
		$template = PreviewUrlTemplate::validated(value: $value);
		if ($template === null) {
			return [];
		}

		return [$template];
	}//end previewUrlEntry()

	/**
	 * Validate `linkRoles` or `partyKinds`.
	 *
	 * @param string $key   `linkRoles` or `partyKinds`.
	 * @param mixed  $value Raw value for the key.
	 *
	 * @throws \InvalidArgumentException If the value is not a list of valid entries.
	 *
	 * @return array<int, array<string, mixed>> The normalised entries.
	 */
	private function validateVocabularyValue(string $key, mixed $value): array {
		if ($key === 'linkRoles') {
			return $this->vocabulary->validateLinkRolesValue(value: $value);
		}

		return $this->vocabulary->validatePartyKindsValue(value: $value);
	}//end validateVocabularyValue()

	/**
	 * Keep a declared `x-openregister` or `x-openregister-*` annotation; record an unknown one.
	 *
	 * Declarative annotation extensions round-trip through the configuration
	 * column; their shape is validated by the dedicated validators (e.g.
	 * LifecycleAnnotationValidator) at schema-save time. An unknown
	 * `x-openregister-*` key (almost always a typo like `x-openregister-lifecycl`)
	 * is dropped; ConfigurationValidator records it, so SchemaMapper can log it after save.
	 *
	 * @param string $key   Configuration key.
	 * @param mixed  $value Raw value for the key.
	 *
	 * @return array<int, mixed> The value to store as a one-element list; empty when the key is not stored.
	 */
	private function annotationConfigurationValue(string $key, mixed $value): array {
		// The bare `x-openregister` block (expired-object-sweep's `expiry`) is kept like any declared annotation.
		if ($key !== 'x-openregister' && str_starts_with($key, 'x-openregister-') === false) {
			return [];
		}

		if (in_array($key, AnnotationVocabulary::keys(), true) === true) {
			return [$value];
		}

		// Recorded as dropped by ConfigurationValidator.
		return [];
	}//end annotationConfigurationValue()

	/**
	 * Whether a key is one of the stored configuration fields of a kind.
	 *
	 * The fields, and why each is stored, are listed in
	 * configuration-entry-fields.json beside this class, read once per process.
	 * A field that is not listed there is dropped on save.
	 *
	 * @param string     $kind `string`, `bool` or `passThrough`.
	 * @param int|string $key  The configuration key.
	 *
	 * @return bool True when the key is listed under the kind.
	 */
	private static function isField(string $kind, int|string $key): bool {
		static $fields = null;
		if ($fields === null) {
			$fields = json_decode((string) file_get_contents(__DIR__.'/configuration-entry-fields.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return is_string($key) === true && array_key_exists($key, $fields[$kind]) === true;
	}//end isField()
}//end class
