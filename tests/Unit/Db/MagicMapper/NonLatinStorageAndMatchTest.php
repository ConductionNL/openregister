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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns::class)]
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationObjectSourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPropertyDate::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnprocessedUploads::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationProjectionParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationSourceAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationSourceContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationWrites::class)]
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
