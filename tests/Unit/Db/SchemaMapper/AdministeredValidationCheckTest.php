<?php

/**
 * A schema's administered validations are checked before the schema is saved.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AdministeredValidationCheck;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for AdministeredValidationCheck.
 */
class AdministeredValidationCheckTest extends TestCase {

	/**
	 * A well-formed validation on declared properties.
	 *
	 * @var array<string, mixed>
	 */
	private const VALID = [
		'condition' => ['>' => [['var' => 'bedrag'], 50000]],
		'severity' => 'refuse',
		'message' => 'Boven 50.000 euro is een mandaat nodig.',
		'properties' => ['bedrag'],
	];

	/**
	 * A schema without the annotation, or with a non-object one, passes.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheAnnotationPasses(): void {
		$check = new AdministeredValidationCheck();

		$check->check(schema: $this->schema(configuration: []));
		$check->check(schema: $this->schema(configuration: ['x-openregister-validations' => 'not an object']));
		$check->check(schema: new Schema());

		$this->addToAssertionCount(count: 3);
	}//end testASchemaWithoutTheAnnotationPasses()

	/**
	 * A well-formed validation on a declared property passes.
	 *
	 * @return void
	 */
	public function testAWellFormedValidationPasses(): void {
		(new AdministeredValidationCheck())->check(schema: $this->schema(configuration: ['x-openregister-validations' => ['mandaat' => self::VALID]]));

		$this->addToAssertionCount(count: 1);
	}//end testAWellFormedValidationPasses()

	/**
	 * A validation pointing at a property the schema does not declare is refused, naming both.
	 *
	 * @return void
	 */
	public function testAnUndeclaredPropertyIsRefused(): void {
		$validation = array_merge(self::VALID, ['properties' => ['mandaat']]);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'x-openregister-validations: validation "mandaat" points at "mandaat", which this schema does not declare');

		(new AdministeredValidationCheck())->check(schema: $this->schema(configuration: ['x-openregister-validations' => ['mandaat' => $validation]]));
	}//end testAnUndeclaredPropertyIsRefused()

	/**
	 * A validation without a message is refused with the annotation's name in front.
	 *
	 * @return void
	 */
	public function testAValidationWithoutAMessageIsRefused(): void {
		$validation = self::VALID;
		unset($validation['message']);

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'x-openregister-validations: validation "mandaat" carries no message');

		(new AdministeredValidationCheck())->check(schema: $this->schema(configuration: ['x-openregister-validations' => ['mandaat' => $validation]]));
	}//end testAValidationWithoutAMessageIsRefused()

	/**
	 * Without declared properties the property check is skipped, as "not told" is not "declares nothing".
	 *
	 * @return void
	 */
	public function testWithoutDeclaredPropertiesThePropertyCheckIsSkipped(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-validations' => ['mandaat' => array_merge(self::VALID, ['properties' => ['elders']])]]);

		(new AdministeredValidationCheck())->check(schema: $schema);

		$this->addToAssertionCount(count: 1);
	}//end testWithoutDeclaredPropertiesThePropertyCheckIsSkipped()

	/**
	 * A real schema entity declaring bedrag and mandaatnummer.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema
	 */
	private function schema(array $configuration): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$schema->setProperties(['bedrag' => ['type' => 'number'], 'mandaatnummer' => ['type' => 'string']]);

		return $schema;
	}//end schema()
}//end class
