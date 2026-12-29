<?php

/**
 * Unit tests for ExtendingFormDeclaration: a narrowing that is stated.
 *
 * The failure mode this guards is an app quietly offering six of twenty keys.
 * A narrow editor is a legitimate product decision. A narrow editor nobody
 * declared is indistinguishable from an oversight, and one of those has cost
 * ten capability rows on a single form.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration;
use OCA\OpenRegister\Service\Schemas\PropertyVocabulary;
use PHPUnit\Framework\TestCase;

/**
 * The extending-form declaration, checked against the published vocabulary.
 */
class ExtendingFormDeclarationTest extends TestCase {

	/**
	 * The declaration reader under test.
	 *
	 * @var ExtendingFormDeclaration
	 */
	private ExtendingFormDeclaration $declarations;

	/**
	 * The published vocabulary the declaration is checked against.
	 *
	 * @var PropertyVocabulary
	 */
	private PropertyVocabulary $vocabulary;

	/**
	 * Wire the collaborators this suite needs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->vocabulary = new PropertyVocabulary();
		$this->declarations = new ExtendingFormDeclaration($this->vocabulary);
	}

	/**
	 * The map the shipped consumer actually reads.
	 *
	 * Copied from `DEFAULT_MAP` in `propertiesFromDefinitions`
	 * (`@conduction/nextcloud-vue`, `src/utils/dynamicProperties.js`): the
	 * vocabulary role on the LEFT, the app's own field name on the right.
	 * Written the other way round, five of these six are refused by name.
	 *
	 * @return array<string, mixed> The declaration.
	 */
	private function shippedForm(): array {
		return [
			'app' => 'dossiq',
			'form' => 'property-definition-management',
			'definitions' => 'caseTypeFieldDefinition',
			'map' => [
				'title' => 'name',
				'description' => 'description',
				'type' => 'propertyType',
				'enum' => 'enumValues',
				'required' => 'isRequired',
				'default' => 'defaultValue',
			],
		];
	}

	/**
	 * A narrower editor is a stated narrowing, and the difference is countable.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-an-apps-property-form-declares-what-it-forwards-req-pvp-003
	 */
	public function testANarrowerEditorIsAStatedNarrowing(): void {
		$declaration = $this->shippedForm();
		$described = $this->declarations->describe(annotation: $declaration);

		$this->assertSame(6, $described['counts']['forwards']);
		$this->assertSame(
			['title', 'description', 'type', 'enum', 'required', 'default'],
			$described['forwards']
		);

		// The keys it does not forward are derivable, which is the whole point.
		$this->assertSame(
			(count($this->vocabulary->keys()) - 6),
			$described['counts']['narrows']
		);
		$this->assertContains('pattern', $described['narrows']);
		$this->assertNotContains('type', $described['narrows']);
		$this->assertTrue($described['forwardsType']);
		$this->assertSame([], $described['errors']);
	}

	/**
	 * Forwarding a key nobody defines is refused naming the key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-an-apps-property-form-declares-what-it-forwards-req-pvp-003
	 */
	public function testForwardingAKeyNobodyDefinesIsRefused(): void {
		$declaration = [
			'app' => 'dossiq',
			'definitions' => 'caseTypeFieldDefinition',
			'map' => ['fieldKind' => 'propertyType'],
		];

		$errors = $this->declarations->validate(annotation: $declaration);

		$this->assertCount(1, $errors);
		$this->assertSame('extends-form-unknown-key', $errors[0]['code']);
		$this->assertSame('fieldKind', $errors[0]['key']);
		$this->assertStringContainsString('fieldKind', $errors[0]['message']);
	}

	/**
	 * A declaration that never says what it forwards is refused.
	 *
	 * @return void
	 */
	public function testADeclarationThatForwardsNothingIsRefused(): void {
		$errors = $this->declarations->validate(annotation: ['app' => 'dossiq']);

		$this->assertCount(1, $errors);
		$this->assertSame('extends-form-forwards-nothing', $errors[0]['code']);
	}

	/**
	 * Two spellings of the same thing are refused rather than merged.
	 *
	 * @return void
	 */
	public function testTwoSpellingsOfWhatItForwardsAreRefused(): void {
		$errors = $this->declarations->validate(
			annotation: ['definitions' => 'd', 'map' => ['title' => 'name'], 'forwards' => ['title']]
		);

		$this->assertSame('extends-form-two-spellings', $errors[0]['code']);
	}

	/**
	 * A declaration that never says where its records come from is refused.
	 *
	 * `propertiesFromDefinitions` skips a declaration with no `definitions`,
	 * so accepting one would store an annotation that reads as configured and
	 * renders no field at all.
	 *
	 * @return void
	 */
	public function testADeclarationWithNoDefinitionsIsRefused(): void {
		$errors = $this->declarations->validate(annotation: ['map' => ['title' => 'name']]);

		$this->assertSame('extends-form-no-definitions', $errors[0]['code']);
	}

	/**
	 * The short spelling works for a form whose fields carry vocabulary names.
	 *
	 * @return void
	 */
	public function testTheShortSpellingForwardsTheSameWay(): void {
		$short = ['definitions' => 'caseTypeFieldDefinition', 'forwards' => ['type', 'title', 'pattern']];

		$this->assertSame([], $this->declarations->validate(annotation: $short));
		$this->assertSame(
			['type', 'title', 'pattern'],
			$this->declarations->forwards(annotation: $short)
		);
	}

	/**
	 * `hideOnCreate` is accepted and forwards no key.
	 *
	 * `@conduction/nextcloud-vue` 2.79.0 reads it to leave a field off the
	 * create form. Refusing it by name refused dossiq's whole case schema at
	 * register import, so an upgraded instance kept its old case schema.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @return void
	 */
	public function testTheHideOnCreateFormRoleIsAcceptedAndNotForwarded(): void {
		$declaration = $this->shippedForm();
		$declaration['map']['hideOnCreate'] = 'hideOnCreate';

		$this->assertSame([], $this->declarations->validate(annotation: $declaration));
		$this->assertNotContains('hideOnCreate', $this->declarations->forwards(annotation: $declaration));
		$this->assertSame(6, count($this->declarations->forwards(annotation: $declaration)));
	}

	/**
	 * `sort`, `group` and `placeholder` are accepted and forward no key.
	 *
	 * A case type's question carries where it sits on the form, the heading
	 * it sits under and its input's example text. Refusing a role by name
	 * rejects the whole consuming schema at import, so an app could not map
	 * them at all.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @return void
	 */
	public function testTheLayoutFormRolesAreAcceptedAndNotForwarded(): void {
		$declaration = $this->shippedForm();
		$forwarded = count($this->declarations->forwards(annotation: $declaration));
		$declaration['map']['sort'] = 'order';
		$declaration['map']['group'] = 'group';
		$declaration['map']['placeholder'] = 'placeholder';

		$this->assertSame([], $this->declarations->validate(annotation: $declaration));
		$forwards = $this->declarations->forwards(annotation: $declaration);
		foreach (['sort', 'group', 'placeholder'] as $role) {
			$this->assertNotContains($role, $forwards);
		}
		$this->assertSame($forwarded, count($forwards));
	}

	/**
	 * `readOnlyWhen` and `readOnlyHint` are accepted and forward no key.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @return void
	 */
	public function testTheReadOnlyFormRolesAreAcceptedAndNotForwarded(): void {
		$declaration = $this->shippedForm();
		$forwarded = count($this->declarations->forwards(annotation: $declaration));
		$declaration['map']['readOnlyWhen'] = 'readOnlyWhen';
		$declaration['map']['readOnlyHint'] = 'readOnlyHint';

		$this->assertSame(expected: [], actual: $this->declarations->validate(annotation: $declaration));
		$forwards = $this->declarations->forwards(annotation: $declaration);
		$this->assertNotContains(needle: 'readOnlyWhen', haystack: $forwards);
		$this->assertNotContains(needle: 'readOnlyHint', haystack: $forwards);
		$this->assertSame(expected: $forwarded, actual: count($forwards));
	}

	/**
	 * Every role the shipped consumer reads is accepted.
	 *
	 * Taken from `@conduction/nextcloud-vue` 2.79.0
	 * `src/utils/dynamicProperties.js`: the `DEFAULT_MAP` keys plus every role
	 * `mapped()` is called with. A role the consumer reads that this layer
	 * refuses breaks a working form at import, which is what this pins.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @return void
	 */
	public function testEveryRoleTheShippedConsumerReadsIsAccepted(): void {
		$roles = [
			'title',
			'description',
			'definition',
			'type',
			'format',
			'maxLength',
			'enum',
			'required',
			'default',
			'hideOnCreate',
		];
		$map = [];
		foreach ($roles as $role) {
			$map[$role] = $role . 'Field';
		}

		$errors = $this->declarations->validate(
			annotation: ['definitions' => 'caseTypeFieldDefinition', 'map' => $map]
		);

		$this->assertSame([], $errors);
	}

	/**
	 * A role that is neither a key, an alias nor a form role is still refused.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @return void
	 */
	public function testARoleNobodyDefinesIsStillRefusedBesideAFormRole(): void {
		$errors = $this->declarations->validate(
			annotation: [
				'definitions' => 'caseTypeFieldDefinition',
				'map' => ['hideOnCreate' => 'hideOnCreate', 'hideOnEdit' => 'hideOnEdit'],
			]
		);

		$this->assertCount(1, $errors);
		$this->assertSame('hideOnEdit', $errors[0]['key']);
	}

	/**
	 * Both places the annotation may sit are found.
	 *
	 * @return void
	 */
	public function testTheDeclarationIsFoundOnTheSchemaAndOnTheProperty(): void {
		$found = $this->declarations->fromSchema(
			configuration: [ExtendingFormDeclaration::ANNOTATION => ['forwards' => ['type']]],
			properties: [
				'caseType' => ['type' => 'string', ExtendingFormDeclaration::ANNOTATION => $this->shippedForm()],
				'naam' => ['type' => 'string'],
			]
		);

		$this->assertSame(
			[
				'configuration/x-openregister-extends-form',
				'properties/caseType/x-openregister-extends-form',
			],
			array_keys($found)
		);
	}

	/**
	 * A declaration stored on the schema configuration survives the save.
	 *
	 * `setConfiguration()` DROPS any `x-openregister-*` key outside
	 * `Schema::ANNOTATION_VOCABULARY`, silently. An annotation whose whole
	 * purpose is to make a narrowing visible, dropped on the way in, would be
	 * invisible again and every read of it would answer an empty list. The
	 * entity's own comments record that same bug four times, so this test
	 * round-trips through the entity rather than reading the list.
	 *
	 * @return void
	 */
	public function testTheDeclarationSurvivesTheSchemaSave(): void {
		$schema = new Schema();
		$schema->setConfiguration([ExtendingFormDeclaration::ANNOTATION => $this->shippedForm()]);

		$stored = ($schema->getConfiguration() ?? []);

		$this->assertArrayHasKey(
			ExtendingFormDeclaration::ANNOTATION,
			$stored,
			'the declaration was dropped on save, so the narrowing it states is invisible'
		);
		$this->assertSame(
			6,
			count($this->declarations->forwards(annotation: $stored[ExtendingFormDeclaration::ANNOTATION]))
		);
	}

	/**
	 * A declaration that is not an object at all is refused rather than ignored.
	 *
	 * @return void
	 */
	public function testANonObjectDeclarationIsRefused(): void {
		$errors = $this->declarations->validate(annotation: 'type,title');

		$this->assertSame('extends-form-not-an-object', $errors[0]['code']);
	}
}//end class
