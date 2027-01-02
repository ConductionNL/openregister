<?php

/**
 * A point-of-interest draft is built step by step and never changes in place.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\PoiDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PoiDraft.
 */
#[CoversClass(PoiDraft::class)]
class PoiDraftTest extends TestCase
{
	/**
	 * A new draft has a name and no location or notes.
	 *
	 * @return void
	 */
	public function testNewDraftHasOnlyAName(): void
	{
		$draft = new PoiDraft('Town hall');

		$this->assertSame('Town hall', $draft->name);
		$this->assertSame(0.0, $draft->lat());
		$this->assertSame(0.0, $draft->lng());
		$this->assertNull($draft->category());
		$this->assertNull($draft->comment());
	}//end testNewDraftHasOnlyAName()

	/**
	 * Locating a draft returns a copy and leaves the original untouched.
	 *
	 * @return void
	 */
	public function testLocatedAtReturnsACopy(): void
	{
		$draft   = new PoiDraft('Town hall');
		$located = $draft->locatedAt(52.37, 4.89);

		$this->assertNotSame($draft, $located);
		$this->assertSame(52.37, $located->lat());
		$this->assertSame(4.89, $located->lng());
		$this->assertSame('Town hall', $located->name);
		$this->assertSame(0.0, $draft->lat());
		$this->assertSame(0.0, $draft->lng());
	}//end testLocatedAtReturnsACopy()

	/**
	 * Adding notes returns a copy that keeps the location.
	 *
	 * @return void
	 */
	public function testWithNotesKeepsLocationAndLeavesOriginal(): void
	{
		$located = (new PoiDraft('Town hall'))->locatedAt(51.5, 5.1);
		$noted   = $located->withNotes('civic', 'Open on weekdays');

		$this->assertNotSame($located, $noted);
		$this->assertSame('civic', $noted->category());
		$this->assertSame('Open on weekdays', $noted->comment());
		$this->assertSame(51.5, $noted->lat());
		$this->assertSame(5.1, $noted->lng());
		$this->assertNull($located->category());
		$this->assertNull($located->comment());
	}//end testWithNotesKeepsLocationAndLeavesOriginal()

	/**
	 * Notes can be cleared again by passing null, and locating keeps the notes.
	 *
	 * @return void
	 */
	public function testNotesCanBeClearedAndSurviveRelocation(): void
	{
		$noted     = (new PoiDraft('Park'))->withNotes('green', 'Dogs allowed');
		$relocated = $noted->locatedAt(1.0, 2.0);
		$cleared   = $relocated->withNotes(null, null);

		$this->assertSame('green', $relocated->category());
		$this->assertSame('Dogs allowed', $relocated->comment());
		$this->assertNull($cleared->category());
		$this->assertNull($cleared->comment());
		$this->assertSame(1.0, $cleared->lat());
	}//end testNotesCanBeClearedAndSurviveRelocation()
}//end class
