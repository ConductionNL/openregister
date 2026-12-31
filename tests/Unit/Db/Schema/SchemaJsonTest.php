<?php

/**
 * The JSON form of a schema: its fields in a fixed order, the flagged
 * properties folded into `required`, the exportable mirror, and the optional
 * blocks only when set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\SchemaJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * SchemaJson.
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\SchemaJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class SchemaJsonTest extends TestCase {

	public function testAnEmptySchemaSerialisesEveryKeyInOrder(): void {
		$json = (new SchemaJson())->serialise([]);

		$this->assertSame(
			[
				'id', 'uuid', 'uri', 'slug', 'title', 'description', 'version', 'summary', 'icon',
				'required', 'properties', 'archive', 'source', 'hardValidation', 'immutable', 'appendOnly',
				'searchable', 'smartPickerEnabled',
				'updated', 'created', 'maxDepth', 'owner', 'application', 'organisation', 'groups',
				'authorization', 'sharedWith', 'deleted',
				'configuration', 'exportable', 'allOf', 'oneOf', 'anyOf', 'facets', 'hooks',
				'_mail', '_contacts', '_notes', '_todos', '_calendar', '_talk', '_deck', 'draft',
			],
			array_keys($json)
		);
		$this->assertSame([], $json['required']);
		$this->assertSame([], $json['sharedWith']);
		$this->assertFalse($json['exportable']);
		$this->assertNull($json['updated']);
	}//end testAnEmptySchemaSerialisesEveryKeyInOrder()

	public function testAFlaggedPropertyJoinsTheRequiredListOnce(): void {
		$json = (new SchemaJson())->serialise(
			[
				'required' => ['name'],
				'properties' => [
					'name' => ['type' => 'string', 'required' => true],
					'age' => ['type' => 'integer', 'required' => true],
					'note' => ['type' => 'string', 'required' => false],
				],
			]
		);

		$this->assertSame(['name', 'age'], $json['required']);
	}//end testAFlaggedPropertyJoinsTheRequiredListOnce()

	public function testDatesExportableAndLinksAreRendered(): void {
		$json = (new SchemaJson())->serialise(
			[
				'created' => new DateTime('2026-01-02T03:04:05+00:00'),
				'configuration' => ['exportable' => true],
				'mail' => ['m-1'],
				'draft' => ['title' => 'Next'],
			]
		);

		$this->assertSame('2026-01-02T03:04:05+00:00', $json['created']);
		$this->assertTrue($json['exportable']);
		$this->assertSame(['m-1'], $json['_mail']);
		$this->assertSame(['title' => 'Next'], $json['draft']);
	}//end testDatesExportableAndLinksAreRendered()

	public function testOptionalBlocksAppearOnlyWhenSet(): void {
		$plain = (new SchemaJson())->serialise(['formerSlugs' => [], 'classification' => null]);
		$this->assertArrayNotHasKey('formerSlugs', $plain);
		$this->assertArrayNotHasKey('classification', $plain);
		$this->assertArrayNotHasKey('catalogue', $plain);

		$json = (new SchemaJson())->serialise(
			['formerSlugs' => ['old-slug'], 'classification' => ['level' => 'open'], 'catalogue' => ['theme' => 'x']]
		);
		$this->assertSame(['old-slug'], $json['formerSlugs']);
		$this->assertSame(['level' => 'open'], $json['classification']);
		$this->assertSame(['theme' => 'x'], $json['catalogue']);
		$this->assertSame(['formerSlugs', 'classification', 'catalogue'], array_slice(array_keys($json), -3));
	}//end testOptionalBlocksAppearOnlyWhenSet()

	public function testTheEntityServesTheHelpersForm(): void {
		$schema = new Schema();
		$schema->setTitle('Person');
		$schema->setRequired(['name']);

		$this->assertSame(
			(new SchemaJson())->serialise($this->entityFields($schema)),
			$schema->jsonSerialize()
		);
		$this->assertSame('Person', $schema->jsonSerialize()['title']);
		$this->assertSame(['name'], $schema->jsonSerialize()['required']);
	}//end testTheEntityServesTheHelpersForm()

	/**
	 * The entity's own field values, read the way jsonSerialize reads them.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed>
	 */
	private function entityFields(Schema $schema): array {
		return (fn (): array => get_object_vars($this))->call($schema);
	}//end entityFields()
}//end class
