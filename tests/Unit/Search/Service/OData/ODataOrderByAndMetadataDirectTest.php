<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\OData\ODataQueryTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ODataQueryTranslator::orderBy and ::isMetadata, called directly.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ODataOrderByAndMetadataDirectTest extends TestCase {

	private function translator(array $properties = ['naam', 'status', 'owner']): ODataQueryTranslator {
		return new ODataQueryTranslator(properties: $properties);
	}//end translator()

	public function testAnEmptyOrderByIsNoOrder(): void {
		$this->assertSame([], $this->translator()->orderBy(''));
	}//end testAnEmptyOrderByIsNoOrder()

	public function testEachEntryBecomesAFieldAndAnUppercaseDirection(): void {
		$this->assertSame(
			['naam' => 'ASC', '@self.created' => 'DESC', '@self.uuid' => 'ASC', 'status' => 'DESC'],
			$this->translator()->orderBy('naam,  created   DESC , id asc,status desc')
		);
	}//end testEachEntryBecomesAFieldAndAnUppercaseDirection()

	public function testADeclaredPropertyIsSortedAsItselfNotAsMetadata(): void {
		$this->assertSame(['owner' => 'ASC', '@self.updated' => 'DESC'], $this->translator()->orderBy('owner, updated desc'));
		$this->assertSame(['@self.owner' => 'ASC'], $this->translator(['naam'])->orderBy('owner'));
	}//end testADeclaredPropertyIsSortedAsItselfNotAsMetadata()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function malformed(): array {
		return [
			'a third word' => ['naam asc nulls', 'naam asc nulls'],
			'an unknown direction' => ['naam up', 'naam up'],
			'a name that is no identifier' => ['1naam', '1naam'],
			'a path' => ['adres/straat asc', 'adres/straat asc'],
			'an empty entry' => ['naam,,status', ''],
			'quoted trimmed' => ['naam,  status up ', 'status up'],
		];
	}//end malformed()

	#[DataProvider('malformed')]
	public function testAMalformedEntryIsRefusedQuotingTheEntry(string $orderBy, string $entry): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('$orderby: "'.$entry.'" is not "<property> asc|desc"');
		$this->translator()->orderBy($orderBy);
	}//end testAMalformedEntryIsRefusedQuotingTheEntry()

	public function testMetadataIsAKnownMetadataNameNoPropertyCarries(): void {
		$translator = $this->translator();
		foreach (['id', 'created', 'updated', 'organisation'] as $name) {
			$this->assertTrue($translator->isMetadata($name), $name);
		}

		$this->assertFalse($translator->isMetadata('owner'), 'a declared property wins');
		$this->assertFalse($translator->isMetadata('naam'));
		$this->assertFalse($translator->isMetadata('uuid'), 'the column name is not the OData name');
		$this->assertFalse($translator->isMetadata('ID'), 'names are case-sensitive');
		$this->assertTrue($this->translator([])->isMetadata('owner'));
	}//end testMetadataIsAKnownMetadataNameNoPropertyCarries()
}//end class
