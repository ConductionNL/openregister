<?php

/**
 * A form body is judged as nextcloud-vue's validateV2 judges a manifest form page; a journey without access or with an unknown write property is refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Form\FormBodyValidator;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldRules;
use OCA\OpenRegister\Service\Form\JourneyAuthoringValidator;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The fixture `fixtures/form-body-manifest-v2.json` holds a form config and the
 * errors nextcloud-vue's `src/cli/validateV2.cjs` returned for it as the one
 * page of a manifest, recorded by `scripts/record-form-body-fixture.cjs`. The
 * PHP path must find the same errors: every recorded error that names a rule
 * (Ajv's `if`/`anyOf` summary lines name none) with the page prefix taken off.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\FormBodyValidator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\AllErrorsSchemaParser::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\AllErrorsDraft202012::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\AllErrorsAllOfKeywordParser::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\AllErrorsAllOfKeyword::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\AllErrorsObjectSchema::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\ContextDataInfo::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyAuthoringValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyPaymentStepCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\LocalConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestination::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\MappedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FixedValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\ExtendingFormValues::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepContext::class)]
class FormBodyValidatorTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The recorded fixture.
	 *
	 * @return array<string, mixed> The fixture, with `config` as decoded JSON objects.
	 */
	private static function fixture(): array {
		$raw = (string)file_get_contents(__DIR__ . '/fixtures/form-body-manifest-v2.json');

		return ['config' => json_decode($raw)->config, 'validateV2' => json_decode($raw, true)['validateV2']];
	}//end fixture()

	/**
	 * The fixture's config gets the errors validateV2 recorded for it, no more and no fewer.
	 *
	 * @return void
	 */
	public function testAFormBodyGetsTheErrorsValidateV2Recorded(): void {
		$fixture  = self::fixture();
		$expected = [];
		foreach ($fixture['validateV2']['errors'] as $error) {
			[$path, $message] = explode(': ', $error, 2);
			if (in_array($message, FormBodyValidator::SUMMARY_MESSAGES, true) === true) {
				continue;
			}

			$this->assertStringStartsWith(FormBodyValidator::PAGE_PATH, $path, 'Every recorded rule is about the form page.');
			$expected[] = substr($error, strlen(FormBodyValidator::PAGE_PATH));
		}

		$actual = array_column((new FormBodyValidator())->validate(config: $fixture['config']), 'message');

		$expected = array_values(array_unique($expected));
		sort($expected);
		sort($actual);
		$this->assertFalse($fixture['validateV2']['valid']);
		$this->assertCount(23, $expected, 'The fixture still exercises every rule it was written for.');
		$this->assertSame($expected, $actual);
	}//end testAFormBodyGetsTheErrorsValidateV2Recorded()

	/**
	 * A finding carries its path from `config`, the failing keyword and the message.
	 *
	 * @return void
	 */
	public function testAFindingNamesPathAndKeyword(): void {
		$findings = (new FormBodyValidator())->validate(config: ['smartPaste' => ['enabled' => true]]);

		$this->assertSame(
			[['path' => 'config/smartPaste', 'keyword' => 'required', 'message' => "config/smartPaste: must have required property 'fields'"]],
			$findings
		);
	}//end testAFindingNamesPathAndKeyword()

	/**
	 * A well-formed form config, and an empty one, have no findings.
	 *
	 * @return void
	 */
	public function testAValidConfigHasNoFindings(): void {
		$validator = new FormBodyValidator();

		$this->assertSame([], $validator->validate(config: ['fields' => [['key' => 'naam', 'type' => 'text', 'label' => 'Naam']]]));
		$this->assertSame([], $validator->validate(config: []));
	}//end testAValidConfigHasNoFindings()

	/**
	 * The vendored schema is nextcloud-vue's v2 manifest schema, the one the fixture was recorded against.
	 *
	 * @return void
	 */
	public function testTheVendoredSchemaIsTheV2ManifestSchema(): void {
		$schema = json_decode((string)file_get_contents(FormBodyValidator::SCHEMA_FILE), true);

		$this->assertStringContainsString('app-manifest-v2.schema.json', $schema['$id']);
		$this->assertContains('form', $schema['$defs']['page']['properties']['type']['enum']);
	}//end testTheVendoredSchemaIsTheV2ManifestSchema()

	/**
	 * The journey validator, with `contact` the only schema the author can see.
	 *
	 * @return JourneyAuthoringValidator The validator.
	 */
	private function journeys(): JourneyAuthoringValidator {
		$contact = new Schema();
		$contact->setSlug('contact');
		$contact->setConfiguration([]);
		$contact->setProperties(['email' => ['type' => 'string']]);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($contact): Schema {
				if ($id === 'contact') {
					return $contact;
				}

				throw new DoesNotExistException('No schema.');
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s', '%3$s'], '%s', $text), $parameters)
		);

		return new JourneyAuthoringValidator(
			schemas: $schemas,
			destinations: new FormDestinationValidator(l10n: $l10n, rules: new FormFieldRules()),
			conditions: new LocalConditionEvaluator(),
			l10n: $l10n
		);
	}//end journeys()

	/**
	 * A journey whose one step writes `email` of `contact`.
	 *
	 * @param string $property The property the write maps onto.
	 *
	 * @return array<string, mixed> The body.
	 */
	private static function journey(string $property='email'): array {
		return [
			'access' => 'anonymous',
			'steps' => [
				[
					'id' => 'contact',
					'type' => 'form',
					'writes' => [['register' => 'crm', 'schema' => 'contact', 'mapping' => ['fields' => [['field' => 'mail', 'property' => $property]]]]],
				],
			],
		];
	}//end journey()

	/**
	 * A journey without access is refused; access is never inferred.
	 *
	 * @return void
	 */
	public function testAJourneyWithoutAccessIsRefused(): void {
		$this->assertSame([], $this->journeys()->validate(body: self::journey()));

		$body = self::journey();
		unset($body['access']);

		$this->assertSame([JourneyAuthoringValidator::ACCESS_MISSING], array_column($this->journeys()->validate(body: $body), 'code'));
	}//end testAJourneyWithoutAccessIsRefused()

	/**
	 * A write mapping a property the target schema lacks is refused, naming property and schema.
	 *
	 * @return void
	 */
	public function testAnUnknownWritesPropertyIsRefused(): void {
		$findings = $this->journeys()->validate(body: self::journey(property: 'telefoon'));

		$this->assertCount(1, $findings);
		$this->assertSame('telefoon', $findings[0]['property']);
		$this->assertStringContainsString('telefoon', $findings[0]['message']);
		$this->assertStringContainsString('contact', $findings[0]['message']);
	}//end testAnUnknownWritesPropertyIsRefused()

	/**
	 * A vendored schema that cannot be read, or that has no $id, refuses validation with the fix to run.
	 *
	 * @return void
	 */
	public function testAnUnusableVendoredSchemaRefusesValidation(): void {
		foreach ([false, '[]', '{"type": "object"}'] as $raw) {
			FunctionShadow::override(
				'file_get_contents',
				static fn (array $args, callable $real): string|false => ($args[0] === FormBodyValidator::SCHEMA_FILE) ? $raw : $real(...$args)
			);
			try {
				(new FormBodyValidator())->validate(config: ['smartPaste' => ['enabled' => true]]);
				$this->fail('Validated against an unusable schema: ' . var_export($raw, true));
			} catch (\RuntimeException $e) {
				$this->assertSame('The manifest schema is missing; run scripts/sync-manifest-schema.sh.', $e->getMessage());
			}
		}
	}//end testAnUnusableVendoredSchemaRefusesValidation()
}//end class
