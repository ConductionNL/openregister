<?php

/**
 * RecordAnnotationRefusalsTest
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
use OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The external-links and search-result annotations refuse a schema save when they are declared wrongly, and let a
 * schema without them, or with a correct one, through.
 */
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
class RecordAnnotationRefusalsTest extends TestCase {

	/**
	 * A schema `dossiers` with the properties `titel` and `datum` and this configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema
	 */
	private static function schema(array $configuration): Schema {
		$schema = new Schema();
		$schema->setSlug('dossiers');
		$schema->setProperties(['titel' => ['type' => 'string'], 'datum' => ['type' => 'string', 'format' => 'date']]);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	public function testASchemaWithoutEitherAnnotationPasses(): void {
		$refusals = new RecordAnnotationRefusals();
		$refusals->checkExternalLinks(schema: self::schema([]));
		$refusals->checkSearchResult(schema: self::schema([]));

		$this->addToAssertionCount(1);
	}//end testASchemaWithoutEitherAnnotationPasses()

	public function testExternalLinksThatAreNotAListRefuseTheSave(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-external-links: x-openregister-external-links must be a list of link declarations.');

		(new RecordAnnotationRefusals())->checkExternalLinks(
			schema: self::schema(['x-openregister-external-links' => ['title' => 'Kadaster']])
		);
	}//end testExternalLinksThatAreNotAListRefuseTheSave()

	public function testALinkWithoutAUrlRefusesTheSaveNamingTheLink(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-external-links: link 0: needs a url template.');

		(new RecordAnnotationRefusals())->checkExternalLinks(
			schema: self::schema(['x-openregister-external-links' => [['title' => 'Kadaster']]])
		);
	}//end testALinkWithoutAUrlRefusesTheSaveNamingTheLink()

	public function testASearchResultNamingExistingPropertiesPasses(): void {
		(new RecordAnnotationRefusals())->checkSearchResult(
			schema: self::schema(['x-openregister-search-result' => ['titleProperty' => 'titel', 'orderDateProperty' => 'datum']])
		);

		$this->addToAssertionCount(1);
	}//end testASearchResultNamingExistingPropertiesPasses()

	public function testASearchResultNamingAnUnknownPropertyRefusesTheSave(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessageMatches(
			'/^x-openregister-search-result: x-openregister-search-result\.sublineProperty .*omschrijving.* is not a property of this schema\.$/'
		);

		(new RecordAnnotationRefusals())->checkSearchResult(
			schema: self::schema(['x-openregister-search-result' => ['titleProperty' => 'titel', 'sublineProperty' => 'omschrijving']])
		);
	}//end testASearchResultNamingAnUnknownPropertyRefusesTheSave()

	public function testASearchResultThatIsNotAnObjectRefusesTheSave(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('x-openregister-search-result: x-openregister-search-result must be an object.');

		(new RecordAnnotationRefusals())->checkSearchResult(schema: self::schema(['x-openregister-search-result' => 'titel']));
	}//end testASearchResultThatIsNotAnObjectRefusesTheSave()
}//end class
