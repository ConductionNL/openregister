<?php

/**
 * Unit tests for PropertyVocabulary: the published list is the validator's own.
 *
 * The failure mode this guards is drift. A catalogue maintained beside the
 * validator is a lie within one release, and it lies in the most expensive
 * place there is: the contract other apps generate their editors from. So
 * these tests do not read the table and agree with it. They ask the validator
 * what it accepts and compare.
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

use OCA\OpenRegister\Service\Schemas\CodedChoiceException;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Service\Schemas\PropertyVocabulary;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use PHPUnit\Framework\TestCase;

/**
 * The vocabulary, checked against the validator that produced it.
 */
class PropertyVocabularyTest extends TestCase {

	/**
	 * The published vocabulary under test.
	 *
	 * @var PropertyVocabulary
	 */
	private PropertyVocabulary $vocabulary;

	/**
	 * The save-time validator the vocabulary claims to be generated from.
	 *
	 * @var PropertyValidatorHandler
	 */
	private PropertyValidatorHandler $validator;

	/**
	 * Wire the collaborators this suite needs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->vocabulary = new PropertyVocabulary();
		$this->validator = new PropertyValidatorHandler();
	}

	/**
	 * Every published type is one the validator actually accepts.
	 *
	 * Covers the scenario "the published list cannot drift from the validator",
	 * which the spec excludes from e2e for exactly this reason.
	 *
	 * @return void
	 */
	public function testEveryPublishedTypeIsAcceptedByTheValidator(): void {
		$published = $this->vocabulary->typeNames();
		$this->assertNotEmpty($published, 'the vocabulary published no types at all');

		foreach ($published as $type) {
			$this->assertTrue(
				$this->validator->validateProperty(property: ['type' => $type], path: '/probe'),
				"the vocabulary publishes '{$type}' but the validator refuses it"
			);
		}
	}

	/**
	 * Every type the validator accepts is in the published vocabulary.
	 *
	 * The scenario's own direction: from the validator to the list. Probes the
	 * JSON Schema primitives, the common format-like names and every row the
	 * vocabulary publishes; each one the validator accepts must be listed.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-the-published-list-cannot-drift-from-the-validator
	 *
	 * @return void
	 */
	public function testEveryTypeTheValidatorAcceptsIsPublished(): void {
		$probes = array_merge(
			['string', 'number', 'integer', 'boolean', 'array', 'object', 'null', 'file', 'date', 'datetime', 'date-time', 'time', 'email', 'uri', 'url', 'uuid', 'text', 'json', 'money', 'enum', 'relation', 'image', 'geo', 'point', 'duration', 'color', 'phone'],
			$this->vocabulary->typeNames()
		);
		$published = $this->vocabulary->typeNames();
		$accepted  = [];

		foreach (array_unique($probes) as $type) {
			try {
				$ok = $this->validator->validateProperty(property: ['type' => $type], path: '/probe');
			} catch (PropertyVocabularyException) {
				continue;
			}

			if ($ok === true) {
				$accepted[] = $type;
				$this->assertContains($type, $published, "the validator accepts '{$type}' but the vocabulary does not publish it");
				$this->assertTrue($this->vocabulary->hasType($type));
			}
		}

		$this->assertContains('string', $accepted, 'the probe reached the validator');
	}

	/**
	 * A type the vocabulary does not publish is refused by the validator.
	 *
	 * The other direction of the same claim. Together with the test above it
	 * pins the two sets to each other rather than to a hand-copied list.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-a-typo-does-not-become-an-untyped-string
	 *
	 * @return void
	 */
	public function testATypeTheVocabularyDoesNotPublishIsRefused(): void {
		$this->expectException(PropertyVocabularyException::class);
		$this->expectExceptionMessage('sting');

		$this->validator->validateProperty(property: ['type' => 'sting'], path: '/probe');
	}

	/**
	 * Every type row carries its constraints, its conversion answer and a sentence.
	 *
	 * @return void
	 */
	public function testEveryTypeRowCarriesItsConstraintsConversionAndASentence(): void {
		foreach ($this->vocabulary->types() as $row) {
			$this->assertNotSame('', $row['type']);
			$this->assertNotSame('', $row['category']);
			$this->assertNotSame('', $row['description'], "type '{$row['type']}' has no sentence");
			$this->assertContains(
				$row['conversion'],
				['supported', 'conditional', 'unsupported'],
				"type '{$row['type']}' does not say whether converting a populated property to it works"
			);
			$this->assertNotSame(
				'',
				$row['conversionNote'],
				"type '{$row['type']}' states a conversion answer with no reason"
			);
			$this->assertNotEmpty($row['constraints'], "type '{$row['type']}' takes no constraint keys at all");
		}
	}

	/**
	 * Only string carries formats, and the formats are the ones the validator takes.
	 *
	 * @return void
	 */
	public function testStringCarriesTheFormatsTheValidatorAccepts(): void {
		$formats = $this->vocabulary->formatsFor(type: 'string');
		$this->assertNotEmpty($formats);
		$this->assertNotContains('', $formats, 'the empty format is an implementation detail, not a choice a form offers');

		foreach ($formats as $format) {
			$this->assertTrue(
				$this->validator->validateProperty(property: ['type' => 'string', 'format' => $format], path: '/probe'),
				"the vocabulary publishes format '{$format}' but the validator refuses it"
			);
		}

		foreach ($this->vocabulary->typeNames() as $type) {
			if ($type === 'string') {
				continue;
			}

			$this->assertSame(
				[],
				$this->vocabulary->formatsFor(type: $type),
				"type '{$type}' publishes formats, but the save path only checks format on string"
			);
		}
	}

	/**
	 * A format the vocabulary does not publish is refused naming itself.
	 *
	 * @return void
	 */
	public function testAFormatTheVocabularyDoesNotPublishIsRefused(): void {
		$this->expectException(PropertyVocabularyException::class);
		$this->expectExceptionMessage('burgerservicenummertje');

		$this->validator->validateProperty(
			property: ['type' => 'string', 'format' => 'burgerservicenummertje'],
			path: '/probe'
		);
	}

	/**
	 * Adding a format is published as breaking, because it is.
	 *
	 * Our own notes keep rediscovering this one, and D-4 says the caveat
	 * travels with the entry instead of living in a wiki nobody reads.
	 *
	 * @return void
	 */
	public function testAddingAFormatIsPublishedAsBreaking(): void {
		$rows = [];
		foreach ($this->vocabulary->constraints() as $row) {
			$rows[$row['key']] = $row;
		}

		$this->assertArrayHasKey('format', $rows);
		$this->assertTrue(
			$rows['format']['breaking'],
			'adding a format to a populated property is breaking and the vocabulary has to say so'
		);
		$this->assertSame(['string'], $rows['format']['appliesTo']);
	}

	/**
	 * A key the vocabulary does not hold fails the save naming the key.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-an-unknown-constraint-key-is-refused
	 *
	 * @return void
	 */
	public function testAnUnknownConstraintKeyIsRefusedNamingIt(): void {
		try {
			$this->validator->validateProperty(property: ['type' => 'string', 'maxLenght' => 5], path: '/naam');
			$this->fail('a misspelled constraint key was accepted, so it constrains nothing');
		} catch (PropertyVocabularyException $refusal) {
			$this->assertStringContainsString('maxLenght', $refusal->getMessage());
			$this->assertSame('property-vocabulary-unknown-key', $refusal->getErrors()[0]['code']);
			$this->assertSame('maxLenght', $refusal->getErrors()[0]['key']);
			$this->assertSame('/naam', $refusal->getErrors()[0]['path']);
		}
	}

	/**
	 * A vendor extension passes through, which is what lets an app annotate.
	 *
	 * @return void
	 */
	public function testAVendorExtensionKeyPassesThrough(): void {
		$this->assertTrue(
			$this->validator->validateProperty(
				property: ['type' => 'string', 'x-openregister-encrypted' => true],
				path: '/bsn'
			)
		);
	}

	/**
	 * `x-openregister-property-source` is now defined, so it is published.
	 *
	 * 🔑 THIS TEST USED TO ASSERT THE OPPOSITE, AND IT WAS RIGHT AT THE TIME.
	 * It said the key must save but stay unpublished, because publishing it
	 * would have been this layer inventing semantics for a key whose meaning
	 * another change was still defining. That reasoning has been honoured
	 * rather than overruled: integriq's `registry-backed-field-source` has now
	 * DEFINED the shape (`provider`, `config`, `mode`), its resolver half is
	 * built, and it was waiting on this side. So the key is adopted with the
	 * meaning that change gave it, not with one invented here.
	 *
	 * Its old fixture, `{registry: 'kvk'}`, was never a shipped shape: no
	 * register file in openregister or integriq carries this key at all, which
	 * is what made it safe to enforce the defined one.
	 *
	 * @return void
	 */
	public function testThePropertySourceKeyIsPublishedNowThatItIsDefined(): void {
		$this->assertTrue(
			$this->validator->validateProperty(
				property: [
					'type' => 'string',
					'x-openregister-property-source' => ['provider' => 'kvk', 'mode' => 'live'],
				],
				path: '/kvkNummer'
			),
			'the defined shape must save'
		);

		$this->assertContains(
			'x-openregister-property-source',
			$this->vocabulary->keys(),
			'a key nothing publishes cannot be discovered, which is what kept integriq waiting'
		);
	}

	/**
	 * `x-openregister-required-when` is published, so the form and any other
	 * client can discover the rule the server enforces.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testTheRequiredWhenKeyIsPublished(): void {
		$this->assertContains('x-openregister-required-when', $this->vocabulary->keys());
		$this->assertTrue(
			$this->validator->validateProperty(
				property: ['type' => 'string', 'x-openregister-required-when' => ['field' => 'requestType', 'op' => 'eq', 'value' => 'Klacht']],
				path: '/complaintCategory'
			)
		);
	}

	/**
	 * A vendor extension whose meaning nobody has defined still saves.
	 *
	 * The half of the old test that has NOT changed, kept deliberately: an
	 * `x-` key this layer does not define must not be refused, or a shipped
	 * schema carrying somebody else's annotation stops saving.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-a-key-an-app-owns-stays-out-of-the-vocabulary-until-it-is-defined
	 *
	 * @return void
	 */
	public function testAnUndefinedVendorKeyStillSaves(): void {
		$this->assertTrue(
			$this->validator->validateProperty(
				property: ['type' => 'string', 'x-someotherapp-whatever' => ['anything' => true]],
				path: '/kvkNummer'
			)
		);

		$this->assertNotContains(
			'x-someotherapp-whatever',
			$this->vocabulary->keys()
		);
	}

	/**
	 * Every key the vocabulary publishes survives a save on a type that takes it.
	 *
	 * The guard against publishing a key the save path then refuses, which
	 * would make the contract worse than no contract.
	 *
	 * @return void
	 */
	public function testEveryPublishedKeySurvivesASave(): void {
		// Null is the neutral probe: every check in the validator is guarded on
		// the key being present AND non-null, so a null says "this key is
		// spelled correctly" without also asserting a value shape. The two
		// exceptions read presence rather than value, so they get a real one.
		// 'scope' needs a sample because it is refused when null: a scope that
		// cannot name a group matches nobody, and publishing one would deny
		// everybody silently. This prober assigns null to any key without a
		// sample, which is what caught it.
		$samples = [
			'translatable' => true,
			'sourceLanguage' => 'nl',
			'scope' => 'team-a',
			// The prober assigns null to any key without a sample, and this key
			// refuses null: a binding with no provider has nothing to ask for
			// the values. It caught the key the moment it was published, which
			// is the second time this prober has caught one of mine.
			'x-openregister-property-source' => ['provider' => 'kvk', 'mode' => 'live'],
		];

		foreach ($this->vocabulary->keys() as $key) {
			if ($key === 'type') {
				continue;
			}

			$property = ['type' => 'string', 'translatable' => true];
			$property[$key] = ($samples[$key] ?? null);

			$this->assertTrue(
				$this->validator->validateProperty(property: $property, path: '/probe'),
				"the vocabulary publishes '{$key}' but the save path refuses it"
			);
		}
	}

	/**
	 * A field can say its choices come from a concept scheme.
	 *
	 * 🔑 THE VOCABULARY IS THE PUBLICATION, AND PUBLISHING IS THE WHOLE POINT.
	 * The save path already accepted this binding, because
	 * `assertKeysAreInTheVocabulary()` skips every `x-` prefixed key and the
	 * fleet was spelling it `x-openregister-concept-scheme`. What it could not
	 * do was FORWARD it: `ExtendingFormDeclaration` may only carry a key the
	 * vocabulary holds and refuses the rest by name, so a case type could store
	 * the binding and never hand it to the form that renders the field.
	 * Measured on dossiq 2026-09-18, where it sat in `PENDING_PLATFORM_KEYS`
	 * with `owner: openregister` waiting for exactly this line.
	 *
	 * 🔴 THE PUBLISHED SPELLING IS BARE, NOT PREFIXED. Every other modifier in
	 * this table is bare, an `x-` key is skipped by the validator rather than
	 * checked, and dossiq's own `propertyDefinition` already stores it as
	 * `conceptScheme`. Publishing the prefixed spelling would have put a key in
	 * the vocabulary that the thing enforcing the vocabulary refuses to look at.
	 *
	 * @return void
	 */
	public function testAFieldDeclaresTheConceptSchemeItsChoicesComeFrom(): void {
		$this->assertTrue(
			$this->vocabulary->hasKey(key: 'conceptScheme'),
			'a case type cannot forward a binding the vocabulary does not hold'
		);

		$modifiers = array_column($this->vocabulary->modifiers(), null, 'key');
		$this->assertArrayHasKey('conceptScheme', $modifiers, 'it is a modifier, like widget and facetable');
		$this->assertSame('string', $modifiers['conceptScheme']['value'], 'a scheme is named by its slug');
		$this->assertGreaterThan(
			60,
			strlen((string)$modifiers['conceptScheme']['description']),
			'a published key says what it does, or nobody can use it without reading this file'
		);
	}//end testAFieldDeclaresTheConceptSchemeItsChoicesComeFrom()

	/**
	 * The binding survives a save, which publishing alone does not prove.
	 *
	 * The control the test above cannot give, and the same one
	 * `testTheKeysTheFleetAlreadyWritesAreHeld` needed beside it: a key the
	 * vocabulary publishes and the save path refuses is the contract lying in
	 * the expensive direction, because the author is told it is supported.
	 *
	 * @return void
	 */
	public function testTheConceptSchemeBindingSavesWithARealSchemeName(): void {
		// `testEveryPublishedKeySurvivesASave` above sweeps every published key
		// with a NULL value, which proves the spelling is accepted and nothing
		// about the value. A binding is a slug, and a slug is the value an
		// author actually writes, so this is the probe that shape survives.
		$this->assertTrue(
			$this->validator->validateProperty(
				property: ['type' => 'string', 'title' => 'Wijk', 'conceptScheme' => 'wijken'],
				path: '/properties/wijk'
			),
			'the vocabulary publishes conceptScheme and the save path must accept a real scheme slug'
		);

		// 🔴 THIS ASSERTION IS THE OPPOSITE OF WHAT IT SAID IN #3883, AND THE
		// FIRST VERSION WAS MINE AND WRONG. It read "a competing source is a
		// reportable authoring mistake, not a refused save", reasoning from
		// dossiq's `code-lists-from-concepts`, which resolves a scheme against
		// an inline list by precedence. Those are two different objects: dossiq
		// resolves it on its own `propertyDefinition` ROW, where an author is
		// editing and can be shown a warning. This is the compiled SCHEMA
		// PROPERTY, and `property-code-list-from-concept-scheme` says of it, in
		// its own words, "Declaring both is refused."
		//
		// Refusing here is also the only place it can be refused usefully: by
		// the time a value is validated, precedence has already silently picked
		// one, and whichever it picked the author meant the other half the time.
		$this->expectException(CodedChoiceException::class);
		$this->validator->validateProperty(
			property: [
				'type' => 'string',
				'conceptScheme' => 'wijken',
				'enum' => ['Centrum', 'Noord'],
			],
			path: '/properties/wijk'
		);
	}//end testTheConceptSchemeBindingSavesWithARealSchemeName()

	/**
	 * The keys the fleet already writes are in the vocabulary.
	 *
	 * 🔴 These four are named rather than derived on purpose. The strict key
	 * check shipped with them missing, and the cost was not a warning: eight
	 * apps' CI seeding failed at schema import because their shipped schemas
	 * were refused. `authorization` is the sharpest of the four, because
	 * OpenRegister itself reads it in `Schema::hasPropertyAuthorization()`, so
	 * the layer refused a key its own model acts on. A derived assertion here
	 * would pass again the moment somebody removes one.
	 *
	 * @return void
	 */
	public function testTheKeysTheFleetAlreadyWritesAreHeld(): void {
		foreach (['authorization', 'table', 'widget', 'defaultBehavior', 'columns', 'totals', 'addFrom'] as $key) {
			$this->assertTrue(
				$this->vocabulary->hasKey(key: $key),
				"'{$key}' is written in shipped schemas across the fleet and the vocabulary drops it"
			);
		}
	}//end testTheKeysTheFleetAlreadyWritesAreHeld()

	/**
	 * The lines of a quote save with the table keys the child-records field reads.
	 *
	 * nextcloud-vue's CnChildRecordsField reads `columns`, `totals` and
	 * `addFrom` off an inverse-relation property. Pipelinq ships them on
	 * `salesQuote.lines` and `lead.lines`; refusing them dropped both schemas
	 * from the register at import.
	 *
	 * @return void
	 */
	public function testAnInlineEditedRelationTableSaves(): void {
		$this->assertTrue(
			$this->validator->validateProperty(
				property: [
					'type' => 'array',
					'items' => ['$ref' => 'salesQuoteLine'],
					'inversedBy' => 'quote',
					'columns' => ['description', 'quantity', 'unitPrice'],
					'totals' => [['key' => 'subtotal', 'label' => 'Subtotal', 'sum' => 'total']],
					'addFrom' => ['schema' => 'product', 'register' => 'pipelinq', 'map' => ['name' => 'name']],
				],
				path: '/lines'
			),
			'the child-records table keys are refused at schema save'
		);
	}//end testAnInlineEditedRelationTableSaves()

	/**
	 * The labels the export renderer reads beside an enum save.
	 *
	 * `ExportValueRenderer::enumLabel()` renders an enum value through
	 * `enumNames`, or `enumLabels`, parallel to `enum`. The strict key check
	 * refused both, so the only way to give an export its labels was refused
	 * at schema save: the same shape as `authorization` above, a key the model
	 * acts on and the layer drops.
	 *
	 * @return void
	 */
	public function testTheEnumLabelsTheExportReadsSave(): void {
		foreach (['enumNames', 'enumLabels'] as $key) {
			$this->assertTrue(
				$this->validator->validateProperty(
					property: [
						'type' => 'string',
						'enum' => ['open', 'closed'],
						$key => ['Open', 'Gesloten'],
					],
					path: '/status'
				),
				"'{$key}' is read by the export renderer and the schema save refuses it"
			);
		}
	}//end testTheEnumLabelsTheExportReadsSave()

	/**
	 * A property authorization saves, because the model reads it back.
	 *
	 * The control the test above cannot give: publishing a key and refusing it
	 * at save time would be the contract lying in the expensive direction.
	 *
	 * @return void
	 */
	public function testAPropertyAuthorizationSaves(): void {
		$this->assertTrue(
			$this->validator->validateProperty(
				property: [
					'type' => 'string',
					'authorization' => ['read' => ['authenticated'], 'update' => ['admin']],
				],
				path: '/interneAnnotatie'
			)
		);
	}//end testAPropertyAuthorizationSaves()

	/**
	 * Prose keys may be written per language, and only prose keys may.
	 *
	 * `title:en` is the same key as `title`, written for one audience. Waving
	 * through anything with a colon would make `title:englisch` a fourteenth
	 * language instead of the typo it is, and `order:en` a setting nothing
	 * reads. Both halves are asserted so the rule cannot quietly widen.
	 *
	 * @return void
	 */
	public function testAProseKeyTakesALanguageSuffixAndNothingElseDoes(): void {
		$this->assertTrue(
			$this->validator->validateProperty(
				property: [
					'type' => 'string',
					'title:en' => 'Time entry',
					'title:nl' => 'Urenregel',
					'description:en' => 'The hours booked on this entry.',
					'title:pt-BR' => 'Lancamento de horas',
				],
				path: '/timeEntry'
			),
			'a localised title was refused, so a multilingual schema cannot be imported'
		);

		foreach (['title:englisch', 'titel:en', 'order:en'] as $key) {
			try {
				$this->validator->validateProperty(property: ['type' => 'string', $key => 'x'], path: '/probe');
				$this->fail("'{$key}' was accepted, so the language suffix is waving anything through");
			} catch (PropertyVocabularyException $refusal) {
				$this->assertStringContainsString($key, $refusal->getMessage());
			}
		}
	}//end testAProseKeyTakesALanguageSuffixAndNothingElseDoes()

	/**
	 * The localisation rule is published, not left to be guessed.
	 *
	 * An editor generated from this endpoint has to know both which keys take
	 * a suffix and what the suffix may look like.
	 *
	 * @return void
	 */
	public function testTheLocalisationRuleIsPublished(): void {
		$rule = $this->vocabulary->all()['localisation'];

		$this->assertSame(['title', 'description'], $rule['keys']);
		$this->assertSame(':', $rule['separator']);
		$this->assertSame(1, preg_match($rule['languageTagPattern'], 'nl'));
		$this->assertSame(0, preg_match($rule['languageTagPattern'], 'englisch'));

		foreach ($rule['keys'] as $key) {
			$this->assertContains(
				$key,
				$this->vocabulary->keys(),
				"'{$key}' takes a language suffix but is not itself a published key"
			);
		}
	}//end testTheLocalisationRuleIsPublished()

	/**
	 * The payload the endpoint answers with carries its own counts.
	 *
	 * @return void
	 */
	public function testThePublishedPayloadCountsItself(): void {
		$all = $this->vocabulary->all();

		$this->assertSame(count($all['types']), $all['counts']['types']);
		$this->assertSame(count($all['constraints']), $all['counts']['constraints']);
		$this->assertSame(count($all['modifiers']), $all['counts']['modifiers']);
		$this->assertSame(count($all['keys']), $all['counts']['keys']);
		$this->assertSame('x-', $all['vendorExtensionPrefix']);
		$this->assertNotEmpty($all['categories']);
	}

	/**
	 * Pass-through keys say they are not enforced.
	 *
	 * A contract that hides which half it checks is the expensive kind of lie.
	 *
	 * @return void
	 */
	public function testPassthroughKeysSayTheyAreNotEnforced(): void {
		$rows = $this->vocabulary->passthrough();
		$this->assertNotEmpty($rows);

		foreach ($rows as $row) {
			$this->assertFalse($row['enforced'], "'{$row['key']}' claims to be enforced but nothing checks it");
			$this->assertNotSame('', $row['description']);
		}
	}

	/**
	 * A closed-list modifier publishes the list the save path enforces.
	 *
	 * Asked of the validator, not read off the table: every published value
	 * saves, and a value outside the list is refused. `textarea` is the value
	 * dossiq shipped that refused its whole aanvullingsverzoek schema.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-inputcontrol-publishes-the-controls-the-save-path-accepts
	 *
	 * @return void
	 */
	public function testAClosedListModifierPublishesTheListTheSavePathEnforces(): void {
		$validator = new PropertyValidatorHandler();
		$modifiers = array_column($this->vocabulary->modifiers(), null, 'key');

		foreach (['inputControl', 'matchType'] as $key) {
			$this->assertArrayHasKey('allowedValues', $modifiers[$key], "'{$key}' does not publish its list");
			$this->assertNotSame([], $modifiers[$key]['allowedValues']);
			foreach ($modifiers[$key]['allowedValues'] as $value) {
				$this->assertTrue(
					$validator->validateProperty(property: ['type' => 'string', $key => $value], path: '/x'),
					"published {$key} '{$value}' is refused by the save path"
				);
			}
		}

		$this->assertNotContains('textarea', $modifiers['inputControl']['allowedValues']);
		$this->assertArrayNotHasKey('allowedValues', $modifiers['conceptScheme']);
		$this->expectExceptionMessage('textarea');
		$validator->validateProperty(property: ['type' => 'string', 'inputControl' => 'textarea'], path: '/x');
	}
}//end class
