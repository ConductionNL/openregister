<?php

/**
 * TemplateListOptions: which register and schema a template listing is narrowed to.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\RecordTemplate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RecordTemplate;

use Error;
use OCA\OpenRegister\Service\RecordTemplate\TemplateListOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Without a register or schema the listing is not narrowed; either one narrows it alone.
 */
#[CoversClass(TemplateListOptions::class)]
final class TemplateListOptionsTest extends TestCase {

	/**
	 * A listing built without arguments is narrowed by neither register nor schema.
	 *
	 * @return void
	 */
	public function testTheDefaultsDoNotNarrowTheListing(): void {
		$options = new TemplateListOptions();

		$this->assertNull(actual: $options->register);
		$this->assertNull(actual: $options->schema);
	}//end testTheDefaultsDoNotNarrowTheListing()

	/**
	 * The register and the schema are kept as given, each on its own.
	 *
	 * @return void
	 */
	public function testItHoldsTheRegisterAndTheSchemaSeparately(): void {
		$registerOnly = new TemplateListOptions(register: '5');
		$schemaOnly   = new TemplateListOptions(schema: '9');
		$both         = new TemplateListOptions(register: '5', schema: '9');

		$this->assertSame(expected: '5', actual: $registerOnly->register);
		$this->assertNull(actual: $registerOnly->schema);
		$this->assertNull(actual: $schemaOnly->register);
		$this->assertSame(expected: '9', actual: $schemaOnly->schema);
		$this->assertSame(expected: ['5', '9'], actual: [$both->register, $both->schema]);
	}//end testItHoldsTheRegisterAndTheSchemaSeparately()

	/**
	 * The narrowing cannot be changed after the options are built.
	 *
	 * @return void
	 */
	public function testTheNarrowingCannotBeChangedAfterConstruction(): void {
		$options = new TemplateListOptions(register: '5');

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$options->register = '6';
	}//end testTheNarrowingCannotBeChangedAfterConstruction()
}//end class
