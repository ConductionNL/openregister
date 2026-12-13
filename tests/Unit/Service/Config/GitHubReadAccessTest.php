<?php

/**
 * GitHubReadAccess: brokered with a credential, anonymous without one, as OpenRegister by default.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\GitHubReadAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GitHubReadAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Config\BrokerIdentity::class)]
final class GitHubReadAccessTest extends TestCase {

	public function testACredentialMakesTheReadBrokered(): void {
		self::assertTrue(GitHubReadAccess::of(credentialId: 'cred-1')->isBrokered());
	}

	public function testNoCredentialOrAnEmptyOneIsAnonymous(): void {
		self::assertFalse(GitHubReadAccess::of(credentialId: null)->isBrokered());
		self::assertFalse(GitHubReadAccess::of(credentialId: '')->isBrokered());
	}

	public function testWithoutAnIdentityTheReadIsMadeAsOpenRegister(): void {
		$access = GitHubReadAccess::of(credentialId: 'cred-1');

		self::assertSame([BrokerIdentity::DEFAULT_APP_ID, null], [$access->identity->appId, $access->identity->actingUserId]);
	}

	public function testTheGivenIdentityIsKept(): void {
		$identity = BrokerIdentity::of(appId: 'hermiq', actingUserId: 'alice');

		self::assertSame($identity, GitHubReadAccess::of(credentialId: 'cred-1', identity: $identity)->identity);
	}
}
