<?php

/**
 * ArchiveBounds: the limits an uploaded archive is read within, from the file settings.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\ArchiveBounds;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ArchiveBounds.
 */
class ArchiveBoundsTest extends TestCase {

	/**
	 * Without stored settings every bound is its default.
	 *
	 * @return void
	 */
	public function testWithoutStoredSettingsEveryBoundIsItsDefault(): void {
		$this->assertSame(expected: ArchiveBounds::DEFAULTS, actual: ArchiveBounds::fromSettings(fileSettings: [])->toArray());
		$this->assertSame(expected: ArchiveBounds::DEFAULTS, actual: (new ArchiveBounds())->toArray());
	}//end testWithoutStoredSettingsEveryBoundIsItsDefault()

	/**
	 * Stored values are read, numeric strings included, under the settings key.
	 *
	 * @return void
	 */
	public function testStoredValuesAreReadIncludingNumericStrings(): void {
		$bounds = ArchiveBounds::fromSettings(
			fileSettings: ['archive' => ['maxMembers' => 50, 'maxTotalBytes' => '4096', 'maxRatio' => 10, 'maxDepth' => 1]]
		);

		$this->assertSame(
			expected: ['maxMembers' => 50, 'maxTotalBytes' => 4096, 'maxRatio' => 10, 'maxDepth' => 1],
			actual: $bounds->toArray()
		);
	}//end testStoredValuesAreReadIncludingNumericStrings()

	/**
	 * A value that is not a number, or is below one, falls back to its default; the others stay.
	 *
	 * @return void
	 */
	public function testAValueThatIsNotANumberOrBelowOneFallsBackToItsDefault(): void {
		$bounds = ArchiveBounds::fromSettings(
			fileSettings: ['archive' => ['maxMembers' => 'many', 'maxTotalBytes' => 0, 'maxRatio' => -5, 'maxDepth' => 1]]
		);

		$this->assertSame(expected: ArchiveBounds::DEFAULTS['maxMembers'], actual: $bounds->maxMembers);
		$this->assertSame(expected: ArchiveBounds::DEFAULTS['maxTotalBytes'], actual: $bounds->maxTotalBytes);
		$this->assertSame(expected: ArchiveBounds::DEFAULTS['maxRatio'], actual: $bounds->maxRatio);
		$this->assertSame(expected: 1, actual: $bounds->maxDepth);
	}//end testAValueThatIsNotANumberOrBelowOneFallsBackToItsDefault()

	/**
	 * The depth can be lowered but never raised above the default.
	 *
	 * @return void
	 */
	public function testTheDepthCanBeLoweredButNeverRaisedAboveTheDefault(): void {
		$raised = ArchiveBounds::fromSettings(fileSettings: ['archive' => ['maxDepth' => 9]]);

		$this->assertSame(expected: ArchiveBounds::DEFAULTS['maxDepth'], actual: $raised->maxDepth);
	}//end testTheDepthCanBeLoweredButNeverRaisedAboveTheDefault()

	/**
	 * A stored archive entry that is not a list of settings is ignored.
	 *
	 * @return void
	 */
	public function testAStoredEntryThatIsNotAListOfSettingsIsIgnored(): void {
		$bounds = ArchiveBounds::fromSettings(fileSettings: ['archive' => 'on']);

		$this->assertSame(expected: ArchiveBounds::DEFAULTS, actual: $bounds->toArray());
	}//end testAStoredEntryThatIsNotAListOfSettingsIsIgnored()

}//end class
