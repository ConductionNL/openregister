<?php

/**
 * A settings change exports with the setting it names and its diff.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/apphost-settings-plane/spec.md#requirement-the-audit-page-lists-settings-changes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\LogExportFormatter;
use PHPUnit\Framework\TestCase;

/**
 * Pins the setting and diff columns of LogExportFormatter::rows().
 */
class LogExportFormatterSettingsTest extends TestCase {

	/**
	 * A changed key exports as app and key, old and new value.
	 *
	 * @return void
	 */
	public function testAChangedKeyExportsItsSettingAndDiff(): void {
		$rows = (new LogExportFormatter())->rows(
			[
				[
					'id' => 1,
					'action' => 'settings.updated',
					'changed' => ['app' => 'myapp', 'key' => 'retentionDays', 'old' => '30', 'new' => '90', 'secret' => false],
				],
			],
			['includeChanges' => false]
		);

		$this->assertSame('myapp retentionDays', $rows[0]['setting']);
		$this->assertSame('30 -> 90', $rows[0]['diff']);
	}

	/**
	 * A secret keeps its mask, and a key introduced reads as not set before.
	 *
	 * @return void
	 */
	public function testASecretKeepsItsMaskAndAnAbsentSideReadsNotSet(): void {
		$rows = (new LogExportFormatter())->rows(
			[
				[
					'action' => 'settings.updated',
					'changed' => ['app' => 'myapp', 'key' => 'apiKey', 'old' => null, 'new' => '***', 'secret' => true],
				],
			],
			[]
		);

		$this->assertSame('(not set) -> ***', $rows[0]['diff']);
	}

	/**
	 * An import exports as the app and how many keys it overwrote.
	 *
	 * @return void
	 */
	public function testAnImportExportsItsCount(): void {
		$rows = (new LogExportFormatter())->rows(
			[['action' => 'settings.imported', 'changed' => ['app' => 'myapp', 'forced' => true, 'keysOverwritten' => 4]]],
			[]
		);

		$this->assertSame('myapp', $rows[0]['setting']);
		$this->assertSame('import, keys overwritten: 4', $rows[0]['diff']);
	}

	/**
	 * Beside a settings change every row carries the two columns, so a CSV keeps one header.
	 *
	 * @return void
	 */
	public function testEveryRowCarriesTheColumnsWhenOneIsASettingsChange(): void {
		$formatter = new LogExportFormatter();
		$rows = $formatter->rows(
			[
				['id' => 1, 'action' => 'schema.updated', 'changed' => ['title' => 'x']],
				['id' => 2, 'action' => 'settings.updated', 'changed' => ['app' => 'a', 'key' => 'k', 'old' => 1, 'new' => [2]]],
			],
			['includeChanges' => false]
		);

		$this->assertSame(['setting' => '', 'diff' => ''], array_intersect_key($rows[0], ['setting' => 1, 'diff' => 1]));
		$this->assertSame('1 -> [2]', $rows[1]['diff']);
		$this->assertSame(array_keys($rows[0]), array_keys($rows[1]));
	}

	/**
	 * Without a settings change the export keeps its columns as they were.
	 *
	 * @return void
	 */
	public function testWithoutASettingsChangeNoColumnIsAdded(): void {
		$rows = (new LogExportFormatter())->rows([['id' => 1, 'action' => 'create']], ['includeChanges' => false]);

		$this->assertArrayNotHasKey('setting', $rows[0]);
		$this->assertArrayNotHasKey('diff', $rows[0]);
	}

	public function testChangesWrittenAsTextAreExportedAsTheyAre(): void {
		$rows = (new LogExportFormatter())->rows([['id' => 2, 'action' => 'update', 'changed' => 'title renamed']], []);

		$this->assertSame('title renamed', $rows[0]['changes']);
		$this->assertArrayNotHasKey('setting', $rows[0]);
	}

	public function testAnEntryThatIsNoRecordGivesAnEmptyRowAndNoSettingColumns(): void {
		$rows = (new LogExportFormatter())->rows(['not a record'], ['includeChanges' => false]);

		$this->assertSame([''], array_values(array_unique($rows[0])));
		$this->assertArrayNotHasKey('setting', $rows[0]);
	}
}
