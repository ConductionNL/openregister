<?php

/**
 * TranslatedNamePickerTest: the stored object name is swapped for a translation only when a translatable property carries it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\TranslatedNamePicker;
use OCA\OpenRegister\Service\Object\TranslatedNameSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The picker for the object name a reader sees in their own language.
 */
#[CoversClass(TranslatedNamePicker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\TranslatedNameSource::class)]
final class TranslatedNamePickerTest extends TestCase {

	public function testALanguageMapCarryingTheNameGivesItsTranslation(): void {
		$source = new TranslatedNameSource(
			maps: ['title' => ['nl' => 'Fiets', 'en' => 'Bicycle']],
			texts: ['title' => 'Bicycle']
		);

		$this->assertSame('Bicycle', (new TranslatedNamePicker(name: 'Fiets'))->pick(source: $source, schema: new Schema()));
	}

	public function testTheNameStaysWhenNoMapCarriesIt(): void {
		$source = new TranslatedNameSource(
			maps: ['title' => ['nl' => 'Auto', 'en' => 'Car'], 'plain' => 'Fiets'],
			texts: ['title' => 'Car', 'plain' => 'Fiets']
		);

		$this->assertNull((new TranslatedNamePicker(name: 'Fiets'))->pick(source: $source, schema: new Schema()));
	}

	public function testAnEmptyOrMissingTranslationIsNotAName(): void {
		$source = new TranslatedNameSource(
			maps: ['title' => ['nl' => 'Fiets', 'en' => ''], 'subject' => ['nl' => 'Fiets']],
			texts: ['title' => '']
		);

		$this->assertNull((new TranslatedNamePicker(name: 'Fiets'))->pick(source: $source, schema: new Schema()));
	}

	public function testTheConfiguredNameFieldWinsOverAnEarlierProperty(): void {
		$schema = new Schema();
		$schema->setConfiguration(['objectNameField' => 'title']);
		$source = new TranslatedNameSource(
			maps: ['subject' => ['nl' => 'Fiets', 'en' => 'Bike'], 'title' => ['nl' => 'Fiets', 'en' => 'Bicycle']],
			texts: ['subject' => 'Bike', 'title' => 'Bicycle']
		);

		$this->assertSame('Bicycle', (new TranslatedNamePicker(name: 'Fiets'))->pick(source: $source, schema: $schema));
	}

	public function testWithoutANameFieldTheFirstTextThatDiffersFromTheNameWins(): void {
		$source = new TranslatedNameSource(
			maps: ['subject' => ['nl' => 'Fiets'], 'title' => ['nl' => 'Fiets', 'en' => 'Bicycle']],
			texts: ['subject' => 'Fiets', 'title' => 'Bicycle']
		);

		$this->assertSame('Bicycle', (new TranslatedNamePicker(name: 'Fiets'))->pick(source: $source, schema: new Schema()));
	}

	public function testEveryCandidateEqualToTheNameKeepsTheStoredName(): void {
		$source = new TranslatedNameSource(
			maps: ['title' => ['nl' => 'Fiets', 'en' => 'Fiets']],
			texts: ['title' => 'Fiets']
		);

		$this->assertNull((new TranslatedNamePicker(name: 'Fiets'))->pick(source: $source, schema: new Schema()));
	}
}//end class
