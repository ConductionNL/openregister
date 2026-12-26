<?php

/**
 * Tests for ObjecttypeVersions, which picks the version of an objecttype to import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeVersions;
use PHPUnit\Framework\TestCase;

/**
 * The newest published version with a JSON schema is chosen, unless a version is pinned.
 */
final class ObjecttypeVersionsTest extends TestCase {

	/**
	 * Versions 1 to 5: 1 and 2 published, 3 a draft, 4 published without a JSON schema, 5 retired.
	 *
	 * @return array<int, array<string, mixed>> The versions, out of order.
	 */
	private function versions(): array {
		return [
			['version' => 2, 'status' => 'published', 'jsonSchema' => ['type' => 'object'], 'url' => 'https://ot/2'],
			['version' => 4, 'status' => 'published', 'url' => 'https://ot/4'],
			['version' => 1, 'status' => 'published', 'jsonSchema' => ['type' => 'object'], 'url' => 'https://ot/1'],
			['version' => 3, 'status' => 'draft', 'jsonSchema' => ['type' => 'object'], 'url' => 'https://ot/3'],
			['version' => 5, 'status' => 'retired', 'jsonSchema' => ['type' => 'object'], 'url' => 'https://ot/5'],
			['status' => 'published', 'jsonSchema' => []],
		];
	}//end versions()

	/**
	 * Without a pin the newest published version that has a JSON schema is chosen.
	 *
	 * @return void
	 */
	public function testChoosesTheNewestPublishedWithASchema(): void {
		$chosen = (new ObjecttypeVersions())->choose(versions: $this->versions(), pinned: null);

		self::assertSame(expected: 2, actual: $chosen['version']);
		self::assertSame(expected: 2, actual: (new ObjecttypeVersions())->latestPublished(versions: $this->versions()));
	}//end testChoosesTheNewestPublishedWithASchema()

	/**
	 * A pinned version is chosen whatever its status, but only when it has a JSON schema.
	 *
	 * @return void
	 */
	public function testPinnedVersionIsChosenWhateverItsStatus(): void {
		$versions = new ObjecttypeVersions();

		self::assertSame(expected: 3, actual: $versions->choose(versions: $this->versions(), pinned: 3)['version']);
		self::assertSame(expected: 1, actual: $versions->choose(versions: $this->versions(), pinned: 1)['version']);
		self::assertNull(actual: $versions->choose(versions: $this->versions(), pinned: 4));
		self::assertNull(actual: $versions->choose(versions: $this->versions(), pinned: 9));
	}//end testPinnedVersionIsChosenWhateverItsStatus()

	/**
	 * Without a published version there is nothing to choose.
	 *
	 * @return void
	 */
	public function testNothingPublishedGivesNull(): void {
		$versions = new ObjecttypeVersions();
		$drafts   = [['version' => 1, 'status' => 'draft', 'jsonSchema' => []]];

		self::assertNull(actual: $versions->choose(versions: $drafts, pinned: null));
		self::assertNull(actual: $versions->latestPublished(versions: $drafts));
		self::assertNull(actual: $versions->latestPublished(versions: []));
	}//end testNothingPublishedGivesNull()

	/**
	 * The summary lists every numbered version, newest first, with its status and url.
	 *
	 * @return void
	 */
	public function testSummaryListsNumberedVersionsNewestFirst(): void {
		$summary = (new ObjecttypeVersions())->summary(versions: $this->versions());

		self::assertSame(
			expected: [
				['version' => 5, 'status' => 'retired', 'url' => 'https://ot/5'],
				['version' => 4, 'status' => 'published', 'url' => 'https://ot/4'],
				['version' => 3, 'status' => 'draft', 'url' => 'https://ot/3'],
				['version' => 2, 'status' => 'published', 'url' => 'https://ot/2'],
				['version' => 1, 'status' => 'published', 'url' => 'https://ot/1'],
			],
			actual: $summary
		);
	}//end testSummaryListsNumberedVersionsNewestFirst()
}//end class
