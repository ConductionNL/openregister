<?php

/**
 * Unit tests for SeedReferenceSite: a site without a target, and the copy withTarget() makes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\SeedReferenceSite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The value object SeedReferenceResolver passes from the property walk to the lookup and the warning.
 */
#[CoversClass(SeedReferenceSite::class)]
final class SeedReferenceSiteTest extends TestCase {

	/**
	 * A new site names its schema and property, and has no target yet.
	 *
	 * @return void
	 */
	public function testANewSiteHasNoTarget(): void {
		$site = new SeedReferenceSite(schemaSlug: 'committee', property: 'chair');

		self::assertSame('committee', $site->schemaSlug);
		self::assertSame('chair', $site->property);
		self::assertSame('', $site->target);
		self::assertFalse($site->list);
	}//end testANewSiteHasNoTarget()

	/**
	 * withTarget() returns a copy pointing at the target and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testWithTargetReturnsACopy(): void {
		$site   = new SeedReferenceSite(schemaSlug: 'committee', property: 'members');
		$listed = $site->withTarget(target: 'person', list: true);

		self::assertNotSame($site, $listed);
		self::assertSame('committee', $listed->schemaSlug);
		self::assertSame('members', $listed->property);
		self::assertSame('person', $listed->target);
		self::assertTrue($listed->list);
		self::assertSame('', $site->target);
		self::assertFalse($site->list);
	}//end testWithTargetReturnsACopy()

	/**
	 * A single reference keeps list false.
	 *
	 * @return void
	 */
	public function testASingleReferenceIsNoList(): void {
		$single = (new SeedReferenceSite(schemaSlug: 'committee', property: 'chair'))->withTarget(target: '12', list: false);

		self::assertSame('12', $single->target);
		self::assertFalse($single->list);
	}//end testASingleReferenceIsNoList()
}//end class
