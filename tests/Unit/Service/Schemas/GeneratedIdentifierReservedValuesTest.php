<?php

/**
 * GeneratedIdentifierReservedValues: reading and matching the reserved list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use PHPUnit\Framework\Attributes\DataProvider;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierException;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierReservedValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Exact values and /patterns/ are reserved; a list that is not a list of non-empty strings, or a broken pattern, is refused.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierReservedValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\GeneratedIdentifierException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
final class GeneratedIdentifierReservedValuesTest extends TestCase {

	/**
	 * No reserved key reads as an empty list; a list reads back as given.
	 *
	 * @return void
	 */
	public function testReadsTheList(): void {
		$this->assertSame([], GeneratedIdentifierReservedValues::of(raw: [], path: 'p'));
		$this->assertSame(['Z-0001', '/-0666$/'], GeneratedIdentifierReservedValues::of(raw: ['reserved' => ['Z-0001', '/-0666$/']], path: 'p'));
	}//end testReadsTheList()

	/**
	 * An exact entry reserves only itself; a pattern reserves every value it matches.
	 *
	 * @return void
	 */
	public function testContainsExactValuesAndPatterns(): void {
		$reserved = ['Z-0001', '/-0666$/'];

		$this->assertTrue(GeneratedIdentifierReservedValues::contains(reserved: $reserved, value: 'Z-0001'));
		$this->assertTrue(GeneratedIdentifierReservedValues::contains(reserved: $reserved, value: 'Z-2026-0666'));
		$this->assertFalse(GeneratedIdentifierReservedValues::contains(reserved: $reserved, value: 'Z-00011'));
		$this->assertFalse(GeneratedIdentifierReservedValues::contains(reserved: $reserved, value: 'Z-0667'));
		$this->assertFalse(GeneratedIdentifierReservedValues::contains(reserved: [], value: 'Z-0001'));
	}//end testContainsExactValuesAndPatterns()

	/**
	 * A two-character entry between slashes is too short to be a pattern, so it is an exact value.
	 *
	 * @return void
	 */
	public function testShortSlashEntryIsExact(): void {
		$this->assertTrue(GeneratedIdentifierReservedValues::contains(reserved: ['//'], value: '//'));
		$this->assertFalse(GeneratedIdentifierReservedValues::contains(reserved: ['//'], value: 'anything'));
	}//end testShortSlashEntryIsExact()

	/**
	 * Each malformed list is refused with a message naming the path.
	 *
	 * @return array<string, array{0: mixed, 1: string}> The reserved value and a fragment of the refusal.
	 */
	public static function malformedLists(): array {
		return [
			'not a list'      => ['Z-0001', 'must be a list'],
			'keyed object'    => [['a' => 'Z-0001'], 'must be a list'],
			'empty entry'     => [[''], 'not a non-empty string'],
			'non-string'      => [[12], 'not a non-empty string'],
			'broken pattern'  => [['/(unclosed/'], 'not a valid pattern'],
		];
	}//end malformedLists()

	/**
	 * A malformed list is refused.
	 *
	 * @param mixed  $reserved The reserved value.
	 * @param string $fragment A fragment of the refusal.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('malformedLists')]
	public function testRefusesMalformedLists(mixed $reserved, string $fragment): void {
		try {
			GeneratedIdentifierReservedValues::of(raw: ['reserved' => $reserved], path: 'caseNumber');
			$this->fail('A malformed reserved list was accepted.');
		} catch (GeneratedIdentifierException $e) {
			$this->assertStringContainsString($fragment, $e->getMessage());
			$this->assertStringContainsString("'caseNumber'", $e->getMessage());
		}
	}//end testRefusesMalformedLists()
}//end class
