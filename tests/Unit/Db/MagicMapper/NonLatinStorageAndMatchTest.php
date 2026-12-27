<?php

/**
 * Non-Latin text is stored at its own length and matched without regard to case (#4164).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\OrganisationListing;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns
 * @covers \OCA\OpenRegister\Service\ObjectSource\OrganisationObjectSourceProvider
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicPropertyDate
 * @uses \OCA\OpenRegister\Db\MagicMapper\MagicUnprocessedUploads
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\Organisation
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses   \OCA\OpenRegister\Service\ObjectSource\OrganisationListing
 * @uses   \OCA\OpenRegister\Service\ObjectSource\OrganisationProjectionParts
 * @uses   \OCA\OpenRegister\Service\ObjectSource\OrganisationSourceAccess
 * @uses   \OCA\OpenRegister\Service\ObjectSource\OrganisationSourceContext
 * @uses   \OCA\OpenRegister\Service\ObjectSource\OrganisationWrites
 */
class NonLatinStorageAndMatchTest extends TestCase {

	/**
	 * A translatable Cyrillic title is written as UTF-8 JSON, not as \uXXXX escapes.
	 *
	 * @return void
	 */
	public function testAComplexValueIsStoredWithoutUnicodeEscapes(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'object']]);
		$columns = (new MagicPropertyColumns($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class)))
			->forObject(['title' => ['ru' => 'ООО «Северный Альянс»']], $schema);

		$this->assertSame('{"ru":"ООО «Северный Альянс»"}', $columns['title']);
	}//end testAComplexValueIsStoredWithoutUnicodeEscapes()

	/**
	 * A capitalised Cyrillic search term finds the organisation, as SQL LOWER() would.
	 *
	 * @return void
	 */
	public function testACapitalisedCyrillicTermMatches(): void {
		$organisation = new Organisation();
		$organisation->setName('ООО «Северный Альянс»');

		$this->assertCount(1, OrganisationListing::matching([$organisation], 'Северный'));
		$this->assertCount(1, OrganisationListing::matching([$organisation], 'СЕВЕРНЫЙ'));
	}//end testACapitalisedCyrillicTermMatches()
}//end class
