<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Listener\ConsentSchemaProperties;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The consent-annotated properties of an object's schema: every property
 * whose definition carries an x-openregister-consent array, by name, and
 * nothing for an object without a schema.
 */
#[CoversClass(\OCA\OpenRegister\Listener\ConsentSchemaProperties::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ConsentSchemaPropertiesTest extends TestCase {

	/**
	 * The schema mapper the reader looks the schema up in.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The reader under test.
	 *
	 * @var ConsentSchemaProperties
	 */
	private ConsentSchemaProperties $reader;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->reader  = new ConsentSchemaProperties($this->schemas);
	}

	private function objectOn(?string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schema);

		return $object;
	}

	private function schemaWith(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);

		return $schema;
	}

	public function testAnObjectWithoutASchemaHasNoConsentPropertiesAndLooksNothingUp(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame([], $this->reader->of($this->objectOn(null)));
		$this->assertSame([], $this->reader->of($this->objectOn('')));
	}

	public function testTheSchemaIsLookedUpWithoutRbacOrMultitenancy(): void {
		$this->schemas->expects($this->once())
			->method('find')
			->with('12', [], false, false)
			->willReturn($this->schemaWith([]));

		$this->assertSame([], $this->reader->of($this->objectOn('12')));
	}

	public function testOnlyPropertiesWithAConsentAnnotationAreReturnedByName(): void {
		$newsletter = ['purpose' => 'newsletter', 'required' => true];
		$research   = ['purpose' => 'research'];
		$this->schemas->method('find')->willReturn($this->schemaWith([
			'name'       => ['type' => 'string'],
			'newsletter' => ['type' => 'boolean', 'x-openregister-consent' => $newsletter],
			'research'   => ['type' => 'boolean', 'x-openregister-consent' => $research],
			'email'      => ['type' => 'string', 'format' => 'email'],
		]));

		$this->assertSame(
			['newsletter' => $newsletter, 'research' => $research],
			$this->reader->of($this->objectOn('12'))
		);
	}

	public function testAnAnnotationThatIsNotAnArrayDoesNotCount(): void {
		$this->schemas->method('find')->willReturn($this->schemaWith([
			'flag'    => ['type' => 'boolean', 'x-openregister-consent' => true],
			'label'   => ['type' => 'string', 'x-openregister-consent' => 'newsletter'],
			'nothing' => ['type' => 'string', 'x-openregister-consent' => null],
		]));

		$this->assertSame([], $this->reader->of($this->objectOn('12')));
	}

	public function testADefinitionThatIsNotAnArrayIsSkipped(): void {
		$this->schemas->method('find')->willReturn($this->schemaWith([
			'broken'  => 'string',
			'consent' => ['x-openregister-consent' => ['purpose' => 'contact']],
		]));

		$this->assertSame(
			['consent' => ['purpose' => 'contact']],
			$this->reader->of($this->objectOn('12'))
		);
	}
}
