<?php

/**
 * The schema-save refusals for the consent, registry and external-link
 * declarations: a schema without them saves, a malformed one is refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals;
use OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals;
use OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals;
use OCA\OpenRegister\Service\Consent\ConsentDeclarationException;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * SubjectDeclarationRefusals::checkConsent/checkRegistry, RecordAnnotationRefusals::checkExternalLinks and
 * PropertyDeclarationRefusals::checkExtendingForm.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Consent\ConsentAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Consent\ConsentDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registry\RegistryAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class SubjectAndLinkRefusalsDirectTest extends TestCase {

	private static function schema(array $properties, ?array $configuration=null): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setProperties($properties);
		if ($configuration !== null) {
			$schema->setConfiguration($configuration);
		}

		return $schema;
	}//end schema()

	public function testASchemaWithoutConsentDeclarationsSaves(): void {
		(new SubjectDeclarationRefusals())->checkConsent(self::schema(['naam' => ['type' => 'string'], 'losse' => 'string']));

		$this->addToAssertionCount(1);
	}//end testASchemaWithoutConsentDeclarationsSaves()

	public function testAMalformedConsentDeclarationIsRefusedWithItsFindings(): void {
		try {
			(new SubjectDeclarationRefusals())->checkConsent(self::schema(['nieuwsbrief' => ['type' => 'boolean', 'x-openregister-consent' => 'yes']]));
			$this->fail('The save went through.');
		} catch (ConsentDeclarationException $refusal) {
			$this->assertNotSame([], $refusal->getErrors());
		}
	}//end testAMalformedConsentDeclarationIsRefusedWithItsFindings()

	public function testASchemaWithoutARegistryBlockSaves(): void {
		(new SubjectDeclarationRefusals())->checkRegistry(self::schema(['naam' => ['type' => 'string']]));

		$this->addToAssertionCount(1);
	}//end testASchemaWithoutARegistryBlockSaves()

	public function testARegistryBlockWithoutARegistryIdIsRefusedWithItsCode(): void {
		$schema = self::schema(['naam' => ['type' => 'string']], ['x-openregister-registry' => ['identity' => 'naam']]);
		$this->assertIsArray($schema->getConfiguration()['x-openregister-registry'] ?? null);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-registry: registry-id-missing: ');
		(new SubjectDeclarationRefusals())->checkRegistry($schema);
	}//end testARegistryBlockWithoutARegistryIdIsRefusedWithItsCode()

	/**
	 * A person schema that names an owned property it does not declare is refused naming it.
	 *
	 * @spec openspec/specs/registry-subscriptions/spec.md#scenario-an-owned-property-missing-from-the-schema-is-refused
	 */
	public function testAnOwnedPropertyMissingFromTheSchemaIsRefusedNamingIt(): void {
		$schema = self::schema(
			['bsn' => ['type' => 'string'], 'address' => ['type' => 'object']],
			['x-openregister-registry' => ['registry' => 'brp', 'identity' => 'bsn', 'owned' => ['address', 'birthDate']]]
		);
		$schema->setSlug('person');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-registry.owned property "birthDate" is not declared in this schema\'s properties.');
		(new SubjectDeclarationRefusals())->checkRegistry($schema);
	}//end testAnOwnedPropertyMissingFromTheSchemaIsRefusedNamingIt()

	public function testASchemaWithoutExternalLinksSaves(): void {
		(new RecordAnnotationRefusals())->checkExternalLinks(self::schema(['naam' => ['type' => 'string']]));

		$this->addToAssertionCount(1);
	}//end testASchemaWithoutExternalLinksSaves()

	public function testExternalLinksThatAreNotAListAreRefused(): void {
		$schema = self::schema(['naam' => ['type' => 'string']], ['x-openregister-external-links' => ['url' => 'https://example.org']]);
		$this->assertNotNull($schema->getConfiguration()['x-openregister-external-links'] ?? null);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('must be a list of link declarations.');
		(new RecordAnnotationRefusals())->checkExternalLinks($schema);
	}//end testExternalLinksThatAreNotAListAreRefused()

	public function testASchemaWithoutAnExtendingFormSaves(): void {
		(new PropertyDeclarationRefusals())->checkExtendingForm(self::schema(['naam' => ['type' => 'string']]));

		$this->addToAssertionCount(1);
	}//end testASchemaWithoutAnExtendingFormSaves()

	public function testABadExtendingFormIsRefusedNamingTheKeysAndTheVocabulary(): void {
		try {
			(new PropertyDeclarationRefusals())->checkExtendingForm(
				self::schema(['adres' => ['type' => 'object', 'x-openregister-extends-form' => 'adresformulier']])
			);
			$this->fail('The save went through.');
		} catch (PropertyVocabularyException $refusal) {
			$errors = $refusal->getErrors();
			$this->assertNotSame([], $errors);
			$keys = implode(', ', array_map(static fn (array $error): string => $error['key'], $errors));
			$this->assertSame(
				"Invalid x-openregister-extends-form declaration: '{$keys}'. Read /api/schemas/property-vocabulary for the keys a form may forward.",
				$refusal->getMessage()
			);
		}
	}//end testABadExtendingFormIsRefusedNamingTheKeysAndTheVocabulary()

	public function testEveryBadExtendingFormIsRefusedAtOnce(): void {
		$bad    = ['type' => 'object', 'x-openregister-extends-form' => 'adresformulier'];
		$counts = [];
		foreach ([['adres' => $bad], ['adres' => $bad, 'postadres' => $bad]] as $properties) {
			try {
				(new PropertyDeclarationRefusals())->checkExtendingForm(self::schema($properties));
				$this->fail('The save went through.');
			} catch (PropertyVocabularyException $refusal) {
				$counts[] = count($refusal->getErrors());
				$message  = $refusal->getMessage();
			}
		}

		$this->assertSame($counts[0] * 2, $counts[1]);
		$this->assertMatchesRegularExpression("/declaration: '[^',]+, [^',]+'\\./", $message);
	}//end testEveryBadExtendingFormIsRefusedAtOnce()
}//end class
