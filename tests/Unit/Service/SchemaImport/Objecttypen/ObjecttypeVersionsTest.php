<?php

/**
 * ObjecttypeVersions: which version of an objecttype an import takes, and the summary it shows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeVersions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeVersions::class)]
final class ObjecttypeVersionsTest extends TestCase {

	/**
	 * Versions 1 to 4: 1 and 3 published, 2 a draft, 4 published without a schema.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function versions(): array {
		return [
			['version' => 1, 'status' => 'published', 'jsonSchema' => ['type' => 'object'], 'url' => 'u1'],
			['version' => '3', 'status' => 'published', 'jsonSchema' => ['type' => 'object'], 'url' => 'u3'],
			['version' => 2, 'status' => 'draft', 'jsonSchema' => ['type' => 'object'], 'url' => 'u2'],
			['version' => 4, 'status' => 'published', 'url' => 'u4'],
		];
	}//end versions()

	/**
	 * Without a pin, the highest published version that carries a schema is chosen.
	 *
	 * @return void
	 */
	public function testChoosesHighestPublishedWithSchema(): void {
		$chosen = (new ObjecttypeVersions())->choose(versions: $this->versions(), pinned: null);

		$this->assertSame('u3', $chosen['url']);
	}//end testChoosesHighestPublishedWithSchema()

	/**
	 * A pin takes exactly that version, a draft included, but never one without a schema.
	 *
	 * @return void
	 */
	public function testPinTakesThatVersion(): void {
		$versions = new ObjecttypeVersions();

		$this->assertSame('u2', $versions->choose(versions: $this->versions(), pinned: 2)['url']);
		$this->assertSame('u1', $versions->choose(versions: $this->versions(), pinned: 1)['url']);
		$this->assertNull($versions->choose(versions: $this->versions(), pinned: 4));
		$this->assertNull($versions->choose(versions: $this->versions(), pinned: 9));
	}//end testPinTakesThatVersion()

	/**
	 * Nothing published with a schema gives null, both for choose and latestPublished.
	 *
	 * @return void
	 */
	public function testNothingEligibleIsNull(): void {
		$versions = new ObjecttypeVersions();
		$drafts   = [
			['version' => 5, 'status' => 'draft', 'jsonSchema' => []],
			['version' => 6, 'status' => 'retired', 'jsonSchema' => []],
			['version' => 7, 'jsonSchema' => []],
			['status' => 'published', 'jsonSchema' => []],
		];

		$this->assertNull($versions->choose(versions: $drafts, pinned: null));
		$this->assertNull($versions->latestPublished(versions: $drafts));
		$this->assertNull($versions->latestPublished(versions: []));
	}//end testNothingEligibleIsNull()

	/**
	 * The latest published version number is an integer.
	 *
	 * @return void
	 */
	public function testLatestPublishedIsTheNumber(): void {
		$this->assertSame(3, (new ObjecttypeVersions())->latestPublished(versions: $this->versions()));
	}//end testLatestPublishedIsTheNumber()

	/**
	 * The summary lists every numbered version, newest first, with empty defaults.
	 *
	 * @return void
	 */
	public function testSummaryNewestFirst(): void {
		$rows = (new ObjecttypeVersions())->summary(
			versions: array_merge($this->versions(), [['status' => 'published'], ['version' => 7]])
		);

		$this->assertSame(
			[
				['version' => 7, 'status' => '', 'url' => ''],
				['version' => 4, 'status' => 'published', 'url' => 'u4'],
				['version' => 3, 'status' => 'published', 'url' => 'u3'],
				['version' => 2, 'status' => 'draft', 'url' => 'u2'],
				['version' => 1, 'status' => 'published', 'url' => 'u1'],
			],
			$rows
		);
	}//end testSummaryNewestFirst()
}//end class
