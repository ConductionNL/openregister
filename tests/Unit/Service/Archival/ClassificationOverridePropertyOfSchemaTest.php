<?php

/**
 * ClassificationOverridePropertyOfSchemaTest: which schemas let a record carry its own category.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ClassificationOverride;
use PHPUnit\Framework\TestCase;

/**
 * Only an enabled archive block names the property that holds a record's own category.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ClassificationOverridePropertyOfSchemaTest extends TestCase {

	/**
	 * A schema with an enabled archive block and a classification property names it.
	 *
	 * @return void
	 */
	public function testAnEnabledArchiveNamesItsClassificationProperty(): void {
		$schema = new Schema();
		$schema->setArchive(['enabled' => true, 'classificationProperty' => 'categorie']);

		$this->assertSame(expected: 'categorie', actual: (new ClassificationOverride())->propertyOfSchema(schema: $schema));
	}//end testAnEnabledArchiveNamesItsClassificationProperty()

	/**
	 * The same property behind a disabled or absent archive block lets no record set its category.
	 *
	 * @return void
	 */
	public function testADisabledArchiveAllowsNoOwnCategory(): void {
		$disabled = new Schema();
		$disabled->setArchive(['enabled' => false, 'classificationProperty' => 'categorie']);
		$absent = new Schema();

		$this->assertNull(actual: (new ClassificationOverride())->propertyOfSchema(schema: $disabled));
		$this->assertNull(actual: (new ClassificationOverride())->propertyOfSchema(schema: $absent));
	}//end testADisabledArchiveAllowsNoOwnCategory()
}//end class
