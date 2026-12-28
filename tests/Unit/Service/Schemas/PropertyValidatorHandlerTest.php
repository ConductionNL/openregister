<?php

declare(strict_types=1);

/**
 * PropertyValidatorHandler Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use Exception;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PropertyValidatorHandler
 *
 * Tests JSON Schema property validation logic.
 */
class PropertyValidatorHandlerTest extends TestCase {
	/** @var PropertyValidatorHandler */
	private PropertyValidatorHandler $validator;

	protected function setUp(): void {
		parent::setUp();
		$this->validator = new PropertyValidatorHandler();
	}

	// =========================================================================
	// validateProperty - type validation
	// =========================================================================

	public function testValidatePropertyRequiresType(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("must have a 'type' field");

		$this->validator->validateProperty(['title' => 'Name']);
	}

	public function testValidatePropertyRejectsInvalidType(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid type');

		$this->validator->validateProperty(['type' => 'invalid_type']);
	}

	/**
	 * A single-valued relation is a `$ref` and carries no `type` of its own:
	 * JSON Schema resolves its shape from the referenced schema. Requiring a
	 * `type` here refused every such relation and made a schema that declared
	 * one un-saveable (400 "must have a 'type' field").
	 */
	public function testValidatePropertyAcceptsTopLevelRefWithoutType(): void {
		$result = $this->validator->validateProperty(['$ref' => 'some-schema', 'title' => 'Owner']);

		$this->assertTrue($result);
	}

	#[DataProvider('validTypesProvider')]
	public function testValidatePropertyAcceptsValidTypes(string $type): void {
		$result = $this->validator->validateProperty(['type' => $type]);

		$this->assertTrue($result);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function validTypesProvider(): array {
		return [
			'string' => ['string'],
			'number' => ['number'],
			'integer' => ['integer'],
			'boolean' => ['boolean'],
			'array' => ['array'],
			'object' => ['object'],
			'null' => ['null'],
			'file' => ['file'],
		];
	}

	// =========================================================================
	// validateProperty - string format validation
	// =========================================================================

	public function testValidatePropertyAcceptsValidStringFormats(): void {
		$validFormats = ['date-time', 'date', 'email', 'uri', 'uuid', 'url', 'semver', 'color'];

		foreach ($validFormats as $format) {
			$result = $this->validator->validateProperty([
				'type' => 'string',
				'format' => $format,
			]);
			$this->assertTrue($result, "Format '$format' should be valid");
		}
	}

	public function testValidatePropertyRejectsInvalidStringFormat(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid string format');

		$this->validator->validateProperty([
			'type' => 'string',
			'format' => 'totally-invalid-format',
		]);
	}

	public function testValidatePropertyIgnoresFormatOnNonString(): void {
		// Format should be ignored on non-string types.
		$result = $this->validator->validateProperty([
			'type' => 'integer',
			'format' => 'totally-invalid-format',
		]);

		$this->assertTrue($result);
	}

	// =========================================================================
	// validateProperty - numeric constraints
	// =========================================================================

	public function testValidatePropertyNumericMinMax(): void {
		$result = $this->validator->validateProperty([
			'type' => 'integer',
			'minimum' => 0,
			'maximum' => 100,
		]);

		$this->assertTrue($result);
	}

	public function testValidatePropertyNonNumericMinimumThrows(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'minimum' at '' must be numeric");

		$this->validator->validateProperty([
			'type' => 'number',
			'minimum' => 'abc',
		]);
	}

	public function testValidatePropertyNonNumericMaximumThrows(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'maximum' at '' must be numeric");

		$this->validator->validateProperty([
			'type' => 'integer',
			'maximum' => 'xyz',
		]);
	}

	public function testValidatePropertyMinimumGreaterThanMaximumThrows(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'minimum' cannot be greater than 'maximum'");

		$this->validator->validateProperty([
			'type' => 'number',
			'minimum' => 100,
			'maximum' => 10,
		]);
	}

	// =========================================================================
	// validateProperty - enum validation
	// =========================================================================

	public function testValidatePropertyAcceptsEnum(): void {
		$result = $this->validator->validateProperty([
			'type' => 'string',
			'enum' => ['red', 'green', 'blue'],
		]);

		$this->assertTrue($result);
	}

	/**
	 * A choice whose values come from a concept scheme, with no enum, saves.
	 *
	 * The other half of the empty-choice refusal: the rule asks for a source
	 * of values, and a scheme is one. If the save refused this, every coded
	 * property would need a dummy enum beside its scheme, which the coded-choice
	 * guard in turn refuses as a competing source.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md#scenario-a-scheme-is-a-valid-source
	 *
	 * @return void
	 */
	public function testAConceptSchemeWithoutAnEnumIsAValidSource(): void {
		$result = $this->validator->validateProperty(
			property: [
				'type'                    => 'string',
				'x-openregister-concepts' => ['scheme' => 'https://example.org/wijken'],
			],
			path: '/properties/wijk'
		);

		$this->assertTrue($result);
	}//end testAConceptSchemeWithoutAnEnumIsAValidSource()

	public function testValidatePropertyRejectsEmptyEnum(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'enum' at '' must be a non-empty array");

		$this->validator->validateProperty([
			'type' => 'string',
			'enum' => [],
		]);
	}

	public function testValidatePropertyRejectsNonArrayEnum(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'enum' at '' must be a non-empty array");

		$this->validator->validateProperty([
			'type' => 'string',
			'enum' => 'not-an-array',
		]);
	}

	// =========================================================================
	// validateProperty - boolean flags
	// =========================================================================

	public function testValidatePropertyRejectsAStringMaxLength(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'maxLength' at '' must be a non-negative integer");

		$this->validator->validateProperty([
			'type' => 'string',
			'maxLength' => '1); DROP TABLE x; --',
		]);
	}

	public function testValidatePropertyRejectsANegativeMinLength(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'minLength' at '' must be a non-negative integer");

		$this->validator->validateProperty([
			'type' => 'string',
			'minLength' => -1,
		]);
	}

	public function testValidatePropertyAcceptsIntegerLengthBounds(): void {
		$this->assertTrue($this->validator->validateProperty([
			'type' => 'string',
			'minLength' => 0,
			'maxLength' => 80,
		]));
	}

	public function testValidatePropertyRejectsNonBooleanVisible(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'visible' at '' must be a boolean");

		$this->validator->validateProperty([
			'type' => 'string',
			'visible' => 'yes',
		]);
	}

	public function testValidatePropertyRejectsNonBooleanHideOnCollection(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'hideOnCollection' at '' must be a boolean");

		$this->validator->validateProperty([
			'type' => 'string',
			'hideOnCollection' => 1,
		]);
	}

	public function testValidatePropertyRejectsNonBooleanHideOnForm(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'hideOnForm' at '' must be a boolean");

		$this->validator->validateProperty([
			'type' => 'string',
			'hideOnForm' => 'true',
		]);
	}

	// =========================================================================
	// validateProperty - onDelete validation
	// =========================================================================

	public function testValidatePropertyOnDeleteRequiresRef(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'onDelete' at '' is only valid on relation properties");

		$this->validator->validateProperty([
			'type' => 'string',
			'onDelete' => 'CASCADE',
		]);
	}

	public function testValidatePropertyOnDeleteAcceptsValidActions(): void {
		$validActions = ['CASCADE', 'RESTRICT', 'SET_NULL', 'SET_DEFAULT', 'NO_ACTION'];

		foreach ($validActions as $action) {
			$result = $this->validator->validateProperty([
				'type' => 'string',
				'$ref' => 'some-schema',
				'onDelete' => $action,
			]);
			$this->assertTrue($result, "onDelete action '$action' should be valid");
		}
	}

	public function testValidatePropertyOnDeleteAcceptsLowercase(): void {
		$result = $this->validator->validateProperty([
			'type' => 'string',
			'$ref' => 'some-schema',
			'onDelete' => 'cascade',
		]);

		$this->assertTrue($result);
	}

	public function testValidatePropertyOnDeleteRejectsInvalidAction(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid onDelete value');

		$this->validator->validateProperty([
			'type' => 'string',
			'$ref' => 'some-schema',
			'onDelete' => 'INVALID',
		]);
	}

	// =========================================================================
	// validateProperty - nested properties
	// =========================================================================

	public function testValidatePropertyNestedObject(): void {
		$result = $this->validator->validateProperty([
			'type' => 'object',
			'properties' => [
				'name' => ['type' => 'string'],
				'age' => ['type' => 'integer'],
			],
		]);

		$this->assertTrue($result);
	}

	public function testValidatePropertyNestedArrayItems(): void {
		$result = $this->validator->validateProperty([
			'type' => 'array',
			'items' => ['type' => 'string'],
		]);

		$this->assertTrue($result);
	}

	public function testValidatePropertyArrayItemsWithRefSkipsItemValidation(): void {
		// Array items with $ref should not be validated as standalone properties.
		$result = $this->validator->validateProperty([
			'type' => 'array',
			'items' => ['$ref' => 'some-schema'],
		]);

		$this->assertTrue($result);
	}

	public function testValidatePropertyOneOf(): void {
		$result = $this->validator->validateProperty([
			'oneOf' => [
				['type' => 'string'],
				['type' => 'integer'],
			],
		]);

		$this->assertTrue($result);
	}

	// =========================================================================
	// validateProperties
	// =========================================================================

	public function testValidatePropertiesMultiple(): void {
		$result = $this->validator->validateProperties([
			'name' => ['type' => 'string'],
			'count' => ['type' => 'integer'],
			'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
		]);

		$this->assertTrue($result);
	}

	public function testValidatePropertiesRejectsNonArrayProperty(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('must be an object');

		$this->validator->validateProperties([
			'name' => 'not-an-array',
		]);
	}

	public function testValidatePropertiesReportsPathCorrectly(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('/props/badField');

		$this->validator->validateProperties([
			'goodField' => ['type' => 'string'],
			'badField' => ['type' => 'totally_invalid_type'],
		], '/props');
	}

	// =========================================================================
	// validateProperty - file type validation
	// =========================================================================

	public function testValidateFilePropertyBasic(): void {
		$result = $this->validator->validateProperty(['type' => 'file']);
		$this->assertTrue($result);
	}

	public function testValidateFilePropertyWithValidAllowedTypes(): void {
		$result = $this->validator->validateProperty([
			'type' => 'file',
			'allowedTypes' => ['application/pdf', 'image/png', 'text/plain'],
		]);
		$this->assertTrue($result);
	}

	public function testValidateFilePropertyRejectsNonArrayAllowedTypes(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'allowedTypes' at '' must be an array");

		$this->validator->validateProperty([
			'type' => 'file',
			'allowedTypes' => 'application/pdf',
		]);
	}

	public function testValidateFilePropertyRejectsNonStringMimeType(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('must be a string');

		$this->validator->validateProperty([
			'type' => 'file',
			'allowedTypes' => [123],
		]);
	}

	public function testValidateFilePropertyRejectsInvalidMimeFormat(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('invalid MIME type format');

		$this->validator->validateProperty([
			'type' => 'file',
			'allowedTypes' => ['not-a-mime-type'],
		]);
	}

	public function testValidateFilePropertyWithValidMaxSize(): void {
		$result = $this->validator->validateProperty([
			'type' => 'file',
			'maxSize' => 1048576,
		]);
		$this->assertTrue($result);
	}

	public function testValidateFilePropertyRejectsNonNumericMaxSize(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'maxSize' at '' must be a numeric value");

		$this->validator->validateProperty([
			'type' => 'file',
			'maxSize' => 'large',
		]);
	}

	public function testValidateFilePropertyRejectsNegativeMaxSize(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'maxSize' at '' must be a positive number");

		$this->validator->validateProperty([
			'type' => 'file',
			'maxSize' => -100,
		]);
	}

	public function testValidateFilePropertyRejectsExcessiveMaxSize(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('exceeds maximum allowed size');

		$this->validator->validateProperty([
			'type' => 'file',
			'maxSize' => 200000000,
		]);
	}

	public function testValidateFilePropertyWithValidAllowedTags(): void {
		$result = $this->validator->validateProperty([
			'type' => 'file',
			'allowedTags' => ['document', 'important'],
		]);
		$this->assertTrue($result);
	}

	public function testValidateFilePropertyRejectsNonArrayAllowedTags(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'allowedTags' at '' must be an array");

		$this->validator->validateProperty([
			'type' => 'file',
			'allowedTags' => 'tag',
		]);
	}

	public function testValidateFilePropertyRejectsNonStringTag(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('must be a string');

		$this->validator->validateProperty([
			'type' => 'file',
			'allowedTags' => [42],
		]);
	}

	public function testValidateFilePropertyRejectsEmptyTag(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('cannot be empty');

		$this->validator->validateProperty([
			'type' => 'file',
			'allowedTags' => [''],
		]);
	}

	public function testValidateFilePropertyRejectsLongTag(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('exceeds maximum length');

		$this->validator->validateProperty([
			'type' => 'file',
			'allowedTags' => [str_repeat('a', 51)],
		]);
	}

	public function testValidateFilePropertyWithValidAutoTags(): void {
		$result = $this->validator->validateProperty([
			'type' => 'file',
			'autoTags' => ['auto-classify', 'extract'],
		]);
		$this->assertTrue($result);
	}

	public function testValidateFilePropertyRejectsNonArrayAutoTags(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage("'autoTags' at '' must be an array");

		$this->validator->validateProperty([
			'type' => 'file',
			'autoTags' => 'tag',
		]);
	}

	public function testValidateFilePropertyRejectsNonStringAutoTag(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('must be a string');

		$this->validator->validateProperty([
			'type' => 'file',
			'autoTags' => [false],
		]);
	}

	public function testValidateFilePropertyRejectsEmptyAutoTag(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('cannot be empty');

		$this->validator->validateProperty([
			'type' => 'file',
			'autoTags' => ['  '],
		]);
	}

	public function testValidateFilePropertyRejectsLongAutoTag(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('exceeds maximum length');

		$this->validator->validateProperty([
			'type' => 'file',
			'autoTags' => [str_repeat('b', 51)],
		]);
	}

	// ── onDelete with items.$ref ──

	public function testValidatePropertyOnDeleteWithItemsRef(): void {
		$result = $this->validator->validateProperty([
			'type' => 'array',
			'items' => ['$ref' => 'some-schema'],
			'onDelete' => 'cascade',
		]);
		$this->assertTrue($result);
	}

	// ── sourceLanguage modifier (i18n-source-of-truth) ──

	public function testSourceLanguageOnTranslatableProperty(): void {
		$result = $this->validator->validateProperty([
			'type' => 'string',
			'translatable' => true,
			'sourceLanguage' => 'nl',
		]);
		$this->assertTrue($result);
	}

	public function testSourceLanguageWithRegionSuffix(): void {
		$result = $this->validator->validateProperty([
			'type' => 'string',
			'translatable' => true,
			'sourceLanguage' => 'en-GB',
		]);
		$this->assertTrue($result);
	}

	public function testSourceLanguageRejectedOnNonTranslatableProperty(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('requires translatable: true');

		$this->validator->validateProperty([
			'type' => 'string',
			'sourceLanguage' => 'nl',
		]);
	}

	public function testSourceLanguageRejectedWhenInvalidBcp47(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('not a valid BCP-47');

		$this->validator->validateProperty([
			'type' => 'string',
			'translatable' => true,
			'sourceLanguage' => 'GARBAGE',
		]);
	}

	public function testSourceLanguageRejectedWhenEmpty(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('must be a non-empty string');

		$this->validator->validateProperty([
			'type' => 'string',
			'translatable' => true,
			'sourceLanguage' => '',
		]);
	}
	/**
	 * A match type outside the vocabulary is refused at schema save, naming the
	 * property. Accepting it and ignoring it later would leave the property
	 * matching the way it always did, which looks exactly like the declaration
	 * working.
	 *
	 * @return void
	 */
	public function testAnUnknownMatchTypeIsRefusedNamingTheProperty(): void {
		$handler = new PropertyValidatorHandler();

		try {
			$handler->validateProperty(['type' => 'string', 'matchType' => 'telepathy'], '/zaaknummer');
		} catch (Exception $exception) {
			$this->assertStringContainsString('matchType', $exception->getMessage());
			$this->assertStringContainsString('/zaaknummer', $exception->getMessage());
			$this->assertStringContainsString('exact', $exception->getMessage());
			return;
		}

		$this->fail('An unknown match type was accepted.');
	}

	/**
	 * The same for the input control.
	 *
	 * @return void
	 */
	public function testAnUnknownInputControlIsRefusedNamingTheProperty(): void {
		$handler = new PropertyValidatorHandler();

		try {
			$handler->validateProperty(['type' => 'string', 'inputControl' => 'hologram'], '/omschrijving');
		} catch (Exception $exception) {
			$this->assertStringContainsString('inputControl', $exception->getMessage());
			$this->assertStringContainsString('/omschrijving', $exception->getMessage());
			return;
		}

		$this->fail('An unknown input control was accepted.');
	}

	/**
	 * Scenario "a wrong value is refused at save": `portal: write` is refused
	 * naming the property and the accepted values.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#scenario-a-wrong-value-is-refused-at-save
	 */
	public function testAnUnknownPortalLevelIsRefusedNamingThePropertyAndTheValues(): void {
		$handler = new PropertyValidatorHandler();

		try {
			$handler->validateProperty(['type' => 'string', 'portal' => 'write'], '/subject');
		} catch (Exception $exception) {
			$this->assertStringContainsString('portal', $exception->getMessage());
			$this->assertStringContainsString('/subject', $exception->getMessage());
			$this->assertStringContainsString('none, read, edit', $exception->getMessage());
			return;
		}

		$this->fail('An unknown portal level was accepted.');
	}

	/**
	 * Each declared portal level is accepted, so the refusal above refuses the value rather than the key.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
	 */
	public function testEveryPortalLevelIsAccepted(): void {
		$handler = new PropertyValidatorHandler();

		foreach (['none', 'read', 'edit'] as $level) {
			$this->assertTrue($handler->validateProperty(['type' => 'string', 'portal' => $level], '/subject'), $level);
		}
	}

	/**
	 * The closed modifier values are the Search profile's own vocabulary, read
	 * through the Kernel contract.
	 *
	 * @return void
	 */
	public function testTheClosedModifierValuesAreTheSearchProfileVocabulary(): void {
		$this->assertSame(PropertySearchProfile::MATCH_TYPES, PropertyValidatorHandler::CLOSED_MODIFIER_VALUES['matchType']);
		$this->assertSame(PropertySearchProfile::INPUT_CONTROLS, PropertyValidatorHandler::CLOSED_MODIFIER_VALUES['inputControl']);
	}

	/**
	 * Every value the vocabulary does hold is accepted, so the refusals above
	 * refuse the wrong value rather than the key itself.
	 *
	 * @return void
	 */
	public function testEveryDeclaredMatchTypeAndControlIsAccepted(): void {
		$handler = new PropertyValidatorHandler();

		foreach (PropertySearchProfile::MATCH_TYPES as $matchType) {
			$this->assertTrue($handler->validateProperty(['type' => 'string', 'matchType' => $matchType], '/field'));
		}

		foreach (PropertySearchProfile::INPUT_CONTROLS as $control) {
			$this->assertTrue($handler->validateProperty(['type' => 'string', 'inputControl' => $control], '/field'));
		}
	}


	/**
	 * A required-when condition with an unknown operator, on an undeclared field
	 * or on the property itself is refused at schema save, naming the property;
	 * one on a declared sibling saves.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testARequiredWhenConditionMustBeUsableAtSchemaSave(): void {
		$handler = new PropertyValidatorHandler();
		$schema = static fn (array $condition): array => [
			'requestType' => ['type' => 'string'],
			'complaintCategory' => ['type' => 'string', 'x-openregister-required-when' => $condition],
		];

		$this->assertTrue($handler->validateProperties($schema(['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht'])));

		$refused = [
			'unknown op' => [['field' => 'requestType', 'op' => 'like', 'value' => 'K'], "operator 'like'"],
			'undeclared field' => [['field' => 'soort', 'op' => 'eq', 'value' => 'x'], "'soort'"],
			'self condition' => [['field' => 'complaintCategory', 'op' => 'notEmpty'], 'the property itself'],
		];
		foreach ($refused as $case => [$condition, $words]) {
			try {
				$handler->validateProperties($schema($condition));
				$this->fail('Accepted: ' . $case);
			} catch (Exception $exception) {
				$this->assertStringContainsString('/complaintCategory', $exception->getMessage(), $case);
				$this->assertStringContainsString($words, $exception->getMessage(), $case);
			}
		}
	}

	/**
	 * A condition inside a nested object is not judged against that object's
	 * members: conditions read the object from its root.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testARequiredWhenConditionInANestedObjectNamesARootField(): void {
		$handler = new PropertyValidatorHandler();

		$this->assertTrue(
			$handler->validateProperties(
				[
					'requestType' => ['type' => 'string'],
					'adres' => [
						'type' => 'object',
						'properties' => [
							'land' => ['type' => 'string', 'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'notEmpty']],
						],
					],
				]
			)
		);
	}

}
