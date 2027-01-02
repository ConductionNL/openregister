<?php

/**
 * SchemaProviderPresetsTest: the shipped schema provider presets, read from their JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Provider;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use PHPUnit\Framework\TestCase;

/**
 * The three presets, in display order, each a preset keyed by its own id.
 */
class SchemaProviderPresetsTest extends TestCase {

	/**
	 * DON, GGM and Schema.org, in that order, each keyed by its own id and marked a preset.
	 *
	 * @return void
	 */
	public function testThePresetsComeInDisplayOrderKeyedByTheirId(): void {
		$presets = (new SchemaProviderPresets())->all();

		$this->assertSame(expected: ['don', 'ggm', 'schemaorg'], actual: array_keys(array: $presets));
		foreach ($presets as $id => $preset) {
			$this->assertInstanceOf(expected: SchemaProvider::class, actual: $preset);
			$this->assertSame(expected: $id, actual: $preset->id);
			$this->assertSame(expected: $id, actual: $preset->preset);
			$this->assertTrue(condition: $preset->isPreset());
		}
	}//end testThePresetsComeInDisplayOrderKeyedByTheirId()

	/**
	 * The Schema.org preset keeps its slug prefix and its licence attribution.
	 *
	 * @return void
	 */
	public function testTheSchemaOrgPresetKeepsItsSlugPrefix(): void {
		$preset = (new SchemaProviderPresets())->get(id: 'schemaorg');

		$this->assertNotNull(actual: $preset);
		$this->assertSame(expected: 'schemaorg-', actual: $preset->slugPrefix);
		$this->assertSame(expected: 'Schema.org, https://schema.org, CC BY-SA 3.0', actual: $preset->license['attribution']);
	}//end testTheSchemaOrgPresetKeepsItsSlugPrefix()

	/**
	 * The GGM preset names the version it serves (the bundled 2.2.0 snapshot), never v3.0.0 over snapshot content.
	 *
	 * @return void
	 */
	public function testTheGgmPresetNamesTheServedVersion(): void {
		$preset = (new SchemaProviderPresets())->get(id: 'ggm');

		$this->assertNotNull(actual: $preset);
		$this->assertStringContainsString(needle: '2.2.0', haystack: $preset->title);
		$this->assertStringContainsString(needle: 'ingebouwde momentopname', haystack: $preset->title);
		$this->assertStringNotContainsString(needle: '3.0.0', haystack: $preset->title);
	}//end testTheGgmPresetNamesTheServedVersion()

	/**
	 * An unknown id has no preset.
	 *
	 * @return void
	 */
	public function testAnUnknownIdHasNoPreset(): void {
		$this->assertNull(actual: (new SchemaProviderPresets())->get(id: 'nope'));
	}//end testAnUnknownIdHasNoPreset()
}//end class
