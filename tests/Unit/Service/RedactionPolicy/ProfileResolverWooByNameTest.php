<?php

/**
 * ProfileResolverWooByNameTest — naming the Woo profile when the register
 * holds none still resolves, to the built-in Woo profile.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProfileResolver::class)]
final class ProfileResolverWooByNameTest extends TestCase {

	public function testNamingWooWithoutAWooProfileResolvesTheBuiltInOne(): void {
		$profiles = [['@self' => ['slug' => 'strict', 'uuid' => 'u-1'], 'name' => 'Strict', 'layer' => 'local', 'active' => true]];

		$resolved = (new ProfileResolver())->resolve($profiles, ['profile' => ProfileResolver::WOO_SLUG]);

		$this->assertSame(ProfileResolver::WOO_PROFILE, $resolved['profile']);
		$this->assertSame(ProfileResolver::BY_NAME, $resolved['chosenBy']);
	}//end testNamingWooWithoutAWooProfileResolvesTheBuiltInOne()
}//end class
