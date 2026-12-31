<?php

/**
 * Unit tests for FacetPolicies: the policies facets are computed under.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\FacetWeekNumberingInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Service\Object\FacetPolicies;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands back each policy it was given, and leaves the optional ones absent by default.
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */
#[CoversClass(FacetPolicies::class)]
final class FacetPoliciesTest extends TestCase {

	/**
	 * Each policy is the one given, not a copy.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsEachPolicy(): void {
		$profile = $this->createMock(PropertySearchProfileInterface::class);
		$rbac    = $this->createMock(PropertyRbacHandlerInterface::class);
		$weeks   = $this->createMock(FacetWeekNumberingInterface::class);

		$policies = new FacetPolicies(searchProfile: $profile, propertyRbac: $rbac, weekNumbering: $weeks);

		$this->assertSame($profile, $policies->searchProfile);
		$this->assertSame($rbac, $policies->propertyRbac);
		$this->assertSame($weeks, $policies->weekNumbering);
	}//end testTheBundleKeepsEachPolicy()

	/**
	 * Without property RBAC or week numbering both are absent: governed properties
	 * are withheld and the week buckets keep ISO weeks.
	 *
	 * @return void
	 */
	public function testTheOptionalPoliciesAreAbsentByDefault(): void {
		$policies = new FacetPolicies(searchProfile: $this->createMock(PropertySearchProfileInterface::class));

		$this->assertNull($policies->propertyRbac);
		$this->assertNull($policies->weekNumbering);
	}//end testTheOptionalPoliciesAreAbsentByDefault()
}//end class
