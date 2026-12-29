<?php

/**
 * PlaceholderRunTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator;
use OCA\OpenRegister\Files\Service\File\PlaceholderLookup;
use OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows;
use OCA\OpenRegister\Files\Service\File\PlaceholderRun;
use PHPUnit\Framework\TestCase;

/**
 * Tests the substitution map a run builds and the placeholder it remembers per entity.
 */
class PlaceholderRunTest extends TestCase {

	/**
	 * Build a run whose localiser upper-cases nothing but tags the label, so it is visible in the output.
	 *
	 * @return PlaceholderRun
	 */
	private function placeholderRun(): PlaceholderRun {
		return new PlaceholderRun(localize: static fn (string $type): string => $type === 'PERSON' ? 'PERSOON' : $type);
	}//end placeholderRun()

	/**
	 * Build a lookup over stored rows.
	 *
	 * @param array<int, string> $skipped Values never to redact.
	 * @param array              $rows    The file's entity rows by value.
	 * @param array              $grounds The grounds by value.
	 * @param array              $masks   The mask forms by entity type.
	 *
	 * @return PlaceholderLookup
	 */
	private function lookup(array $skipped=[], array $rows=[], array $grounds=[], array $masks=[]): PlaceholderLookup {
		return new PlaceholderLookup(
			skippedValues: $skipped,
			stored: new PlaceholderStoredRows(entityRows: $rows, grounds: $grounds),
			translator: PlaceholderIdTranslator::perDocument(),
			maskForms: $masks
		);
	}//end lookup()

	/**
	 * A stored entity gets its localised, numbered placeholder with its grounds, and the map remembers it.
	 *
	 * @return void
	 */
	public function testAStoredEntityGetsANumberedPlaceholderAndIsRemembered(): void {
		$run    = $this->placeholderRun();
		$lookup = $this->lookup(rows: ['Jan' => ['id' => 7, 'type' => 'PERSON']], grounds: ['Jan' => ['5.1.2e']]);

		$map = $run->replacementsFor(entities: [['text' => 'Jan', 'entityType' => 'PERSON']], lookup: $lookup);

		$this->assertSame(['Jan' => '[PERSOON: 1; 5.1.2e]'], $map);
		$this->assertSame([7 => '[PERSOON: 1; 5.1.2e]'], $run->map());
	}//end testAStoredEntityGetsANumberedPlaceholderAndIsRemembered()

	/**
	 * An entity without a stored row gets its key and is not remembered.
	 *
	 * @return void
	 */
	public function testAnEntityWithoutARowTakesItsKeyAndIsNotRemembered(): void {
		$run = $this->placeholderRun();

		$map = $run->replacementsFor(
			entities: [['text' => 'a@b.nl', 'entityType' => 'EMAIL', 'key' => 'k1']],
			lookup: $this->lookup()
		);

		$this->assertSame(['a@b.nl' => '[EMAIL: k1]'], $map);
		$this->assertSame([], $run->map());
	}//end testAnEntityWithoutARowTakesItsKeyAndIsNotRemembered()

	/**
	 * Skipped and blank values are left out, and longer needles come first.
	 *
	 * @return void
	 */
	public function testSkippedAndBlankValuesAreLeftOutAndLongestComesFirst(): void {
		$map = $this->placeholderRun()->replacementsFor(
			entities: [
				['text' => 'Jan', 'entityType' => 'PERSON', 'key' => 'a'],
				['text' => 'Jan de Vries', 'entityType' => 'PERSON', 'key' => 'b'],
				['text' => 'keep', 'entityType' => 'PERSON', 'key' => 'c'],
				['text' => '   ', 'entityType' => 'PERSON', 'key' => 'd'],
				['entityType' => 'PERSON', 'key' => 'e'],
			],
			lookup: $this->lookup(skipped: ['keep'])
		);

		$this->assertSame(['Jan de Vries', 'Jan'], array_keys($map));
	}//end testSkippedAndBlankValuesAreLeftOutAndLongestComesFirst()

	/**
	 * A mask form for the entity type replaces the placeholder with the masked value.
	 *
	 * @return void
	 */
	public function testAMaskFormReplacesThePlaceholder(): void {
		$run = $this->placeholderRun();

		$map = $run->replacementsFor(
			entities: [['text' => 'abcdef', 'entityType' => 'IBAN', 'key' => 'k']],
			lookup: $this->lookup(
				rows: ['abcdef' => ['id' => 3, 'type' => 'IBAN']],
				masks: ['IBAN' => ['form' => 'first', 'n' => 2]]
			)
		);

		$this->assertStringStartsWith('ab', $map['abcdef']);
		$this->assertStringNotContainsString('cdef', $map['abcdef']);
		$this->assertSame($map['abcdef'], $run->map()[3]);
	}//end testAMaskFormReplacesThePlaceholder()

	/**
	 * Recording an entity by hand adds it to the map.
	 *
	 * @return void
	 */
	public function testRecordAddsToTheMap(): void {
		$run = $this->placeholderRun();
		$run->record(id: '9', placeholder: '[FACE]');

		$this->assertSame([9 => '[FACE]'], $run->map());
	}//end testRecordAddsToTheMap()

}//end class
