<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rules\ValidatedWrite;
use PHPUnit\Framework\TestCase;

/**
 * A validated write reads its schema's slug and configuration, empty when the schema has none.
 */
class ValidatedWriteTest extends TestCase {
	/**
	 * A schema with a slug and configuration gives both back.
	 *
	 * @return void
	 */
	public function testTheSchemaSlugAndConfigurationAreRead(): void {
		$schema = new Schema();
		$schema->setSlug('besluit');
		$schema->setConfiguration(['objectNameField' => 'title']);

		$write = new ValidatedWrite(object: new ObjectEntity(), schema: $schema);

		$this->assertSame(expected: 'besluit', actual: $write->schemaSlug());
		$this->assertSame(expected: 'title', actual: $write->configuration()['objectNameField']);
	}//end testTheSchemaSlugAndConfigurationAreRead()

	/**
	 * A schema without a slug or configuration gives an empty string and an empty array.
	 *
	 * @return void
	 */
	public function testAnEmptySchemaGivesEmptyValues(): void {
		$write = new ValidatedWrite(object: new ObjectEntity(), schema: new Schema());

		$this->assertSame(expected: '', actual: $write->schemaSlug());
		$this->assertSame(expected: [], actual: $write->configuration());
	}//end testAnEmptySchemaGivesEmptyValues()
}//end class
