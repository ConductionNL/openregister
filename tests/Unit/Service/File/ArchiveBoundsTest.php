<?php

/**
 * Unit tests for ArchiveBounds.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\ArchiveBounds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The archive bounds read from the file settings.
 */
#[CoversClass(ArchiveBounds::class)]
class ArchiveBoundsTest extends TestCase {

	/**
	 * Without an `archive` block every bound is its default.
	 *
	 * @return void
	 */
	public function testMissingBlockGivesTheDefaults(): void {
		$this->assertSame(expected: ArchiveBounds::DEFAULTS, actual: ArchiveBounds::fromSettings(fileSettings: [])->toArray());
		$this->assertSame(expected: ArchiveBounds::DEFAULTS, actual: ArchiveBounds::fromSettings(fileSettings: ['archive' => 'not a block'])->toArray());
	}//end testMissingBlockGivesTheDefaults()

	/**
	 * Stored positive values are used, numeric strings included.
	 *
	 * @return void
	 */
	public function testStoredValuesAreUsed(): void {
		$bounds = ArchiveBounds::fromSettings(
			['archive' => ['maxMembers' => '50', 'maxTotalBytes' => 4096, 'maxRatio' => 7, 'maxDepth' => 1]]
		);

		$this->assertSame(
			expected: ['maxMembers' => 50, 'maxTotalBytes' => 4096, 'maxRatio' => 7, 'maxDepth' => 1],
			actual: $bounds->toArray()
		);
	}//end testStoredValuesAreUsed()

	/**
	 * A non-numeric, zero or negative value keeps its default, each bound on its own.
	 *
	 * @return void
	 */
	public function testInvalidValuesKeepTheirDefault(): void {
		$bounds = ArchiveBounds::fromSettings(
			['archive' => ['maxMembers' => 'many', 'maxTotalBytes' => 0, 'maxRatio' => -3, 'maxDepth' => 1]]
		);

		$this->assertSame(expected: ArchiveBounds::DEFAULTS['maxMembers'], actual: $bounds->maxMembers);
		$this->assertSame(expected: ArchiveBounds::DEFAULTS['maxTotalBytes'], actual: $bounds->maxTotalBytes);
		$this->assertSame(expected: ArchiveBounds::DEFAULTS['maxRatio'], actual: $bounds->maxRatio);
		$this->assertSame(expected: 1, actual: $bounds->maxDepth);
	}//end testInvalidValuesKeepTheirDefault()

	/**
	 * The depth is never deeper than the default of 2.
	 *
	 * @return void
	 */
	public function testDepthIsCappedAtTheDefault(): void {
		$this->assertSame(expected: 2, actual: ArchiveBounds::fromSettings(fileSettings: ['archive' => ['maxDepth' => 9]])->maxDepth);
	}//end testDepthIsCappedAtTheDefault()
}//end class
