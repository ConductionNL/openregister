<?php

/**
 * Unit tests for MembershipChecks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Collaboration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Collaboration;

use OCA\OpenRegister\Collaboration\MembershipChecks;
use OCA\OpenRegister\Collaboration\ObjectResourceProvider;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use PHPUnit\Framework\TestCase;

/**
 * The bundle keeps the schema check and the rights check it was given.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
 */
final class MembershipChecksTest extends TestCase {
	public function testTheChecksKeepTheirProviderAndRights(): void {
		$provider = $this->createMock(ObjectResourceProvider::class);
		$rights   = $this->createMock(ObjectUpdateRightsInterface::class);
		$checks   = new MembershipChecks(provider: $provider, rights: $rights);

		$this->assertSame($provider, $checks->provider);
		$this->assertSame($rights, $checks->rights);
	}
}
