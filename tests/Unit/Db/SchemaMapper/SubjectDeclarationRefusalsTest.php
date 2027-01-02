<?php

/**
 * SubjectDeclarationRefusalsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals;
use OCA\OpenRegister\Service\Consent\ConsentDeclarationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A wrongly declared consent property or registry annotation refuses a schema save; a schema without either passes.
 */
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Consent\ConsentAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Consent\ConsentDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registry\RegistryAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals::class)]
class SubjectDeclarationRefusalsTest extends TestCase {

	/**
	 * A schema `personen` with these properties and this configuration.
	 *
	 * @param array<string, mixed> $properties    The properties.
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema
	 */
	private static function schema(array $properties, array $configuration=[]): Schema {
		$schema = new Schema();
		$schema->setSlug('personen');
		$schema->setProperties($properties);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	public function testASchemaWithoutConsentOrRegistryPasses(): void {
		$refusals = new SubjectDeclarationRefusals();
		$schema   = self::schema(['naam' => ['type' => 'string']]);
		$refusals->checkConsent(schema: $schema);
		$refusals->checkRegistry(schema: $schema);

		$this->addToAssertionCount(1);
	}//end testASchemaWithoutConsentOrRegistryPasses()

	public function testAMalformedConsentPropertyRefusesTheSaveWithItsFindings(): void {
		try {
			(new SubjectDeclarationRefusals())->checkConsent(
				schema: self::schema(['nieuwsbrief' => ['type' => 'boolean', 'x-openregister-consent' => 'ja']])
			);
			$this->fail('A malformed consent declaration was not refused.');
		} catch (ConsentDeclarationException $e) {
			$this->assertStringStartsWith('Invalid x-openregister-consent declaration: ', $e->getMessage());
			$this->assertStringContainsString('nieuwsbrief', $e->getMessage());
			$this->assertNotSame([], $e->getErrors());
		}
	}//end testAMalformedConsentPropertyRefusesTheSaveWithItsFindings()

	public function testARegistryBlockWithoutARegistryIdRefusesTheSave(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-registry: registry-id-missing: x-openregister-registry.registry must be a non-empty string.');

		(new SubjectDeclarationRefusals())->checkRegistry(
			schema: self::schema(['naam' => ['type' => 'string']], ['x-openregister-registry' => ['registry' => '']])
		);
	}//end testARegistryBlockWithoutARegistryIdRefusesTheSave()

	public function testARegistryAnnotationThatIsNotABlockIsLeftToOtherChecks(): void {
		(new SubjectDeclarationRefusals())->checkRegistry(
			schema: self::schema(['naam' => ['type' => 'string']], ['x-openregister-registry' => 'brp'])
		);

		$this->addToAssertionCount(1);
	}//end testARegistryAnnotationThatIsNotABlockIsLeftToOtherChecks()
}//end class
