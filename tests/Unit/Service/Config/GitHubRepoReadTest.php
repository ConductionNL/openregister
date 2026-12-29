<?php

/**
 * GitHubRepoRead: how a repository read is validated and normalised.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BrokerIdentity;
use OCA\OpenRegister\Service\Config\GitHubRepoRead;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(GitHubRepoRead::class)]
#[UsesClass(BrokerIdentity::class)]
final class GitHubRepoReadTest extends TestCase {

	/**
	 * A plain read trims the coordinates and turns empty ref and credential into null.
	 *
	 * @return void
	 */
	public function testEmptyRefAndCredentialBecomeNull(): void {
		$read = GitHubRepoRead::of(repo: '  acme/pack  ', ref: '  ', credentialId: '');

		self::assertSame('acme', $read->owner);
		self::assertSame('pack', $read->name);
		self::assertNull($read->ref);
		self::assertNull($read->access->credentialId);
		self::assertFalse($read->access->isBrokered());
		self::assertSame(BrokerIdentity::DEFAULT_APP_ID, $read->access->identity->appId);
		self::assertSame('/repos/acme/pack', $read->apiPath());
		self::assertSame('HEAD', $read->treeRef());
	}//end testEmptyRefAndCredentialBecomeNull()

	/**
	 * A ref and a credential are kept, trimmed, and a given identity wins.
	 *
	 * @return void
	 */
	public function testRefCredentialAndIdentityAreKept(): void {
		$identity = BrokerIdentity::of(appId: 'hermiq');
		$read     = GitHubRepoRead::of(repo: 'acme/pack', ref: ' release/v1.2 ', credentialId: ' cred-1 ', identity: $identity);

		self::assertSame('release/v1.2', $read->ref);
		self::assertSame('release/v1.2', $read->treeRef());
		self::assertSame('cred-1', $read->access->credentialId);
		self::assertSame($identity, $read->access->identity);
		self::assertTrue($read->access->isBrokered());
	}//end testRefCredentialAndIdentityAreKept()

	/**
	 * Unsafe coordinates are refused.
	 *
	 * @return array<string, array{0: string, 1: string|null, 2: string}>
	 */
	public static function unsafeReads(): array {
		return [
			'no slash'         => ['acme', null, 'owner/name'],
			'empty name'       => ['acme/', null, 'owner/name'],
			'dot owner'        => ['./pack', null, 'owner/name'],
			'dotdot name'      => ['acme/..', null, 'owner/name'],
			'extra path'       => ['acme/pack/x', null, 'owner/name'],
			'space in ref'     => ['acme/pack', 'a b', 'branch, tag or commit'],
			'dotdot in ref'    => ['acme/pack', 'a/../b', 'branch, tag or commit'],
			'query in ref'     => ['acme/pack', 'main?x=1', 'branch, tag or commit'],
		];
	}//end unsafeReads()

	/**
	 * Each unsafe coordinate throws with its own message.
	 *
	 * @param string      $repo    The repository.
	 * @param string|null $ref     The ref.
	 * @param string      $message A fragment of the expected message.
	 *
	 * @return void
	 */
	#[DataProvider('unsafeReads')]
	public function testUnsafeCoordinatesAreRefused(string $repo, ?string $ref, string $message): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage($message);

		GitHubRepoRead::of(repo: $repo, ref: $ref);
	}//end testUnsafeCoordinatesAreRefused()
}//end class
