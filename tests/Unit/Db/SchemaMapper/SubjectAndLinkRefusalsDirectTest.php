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
use OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals;
use OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals;
use OCA\OpenRegister\Service\Consent\ConsentDeclarationException;
use PHPUnit\Framework\TestCase;

/**
 * SubjectDeclarationRefusals::checkConsent/checkRegistry and RecordAnnotationRefusals::checkExternalLinks.
 *
 * @covers \OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals
 * @covers \OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults
 * @uses   \OCA\OpenRegister\Db\Schema
 */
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
}//end class
