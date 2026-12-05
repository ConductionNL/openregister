<?php

/**
 * Tests for the digest an approved provider declaration is pinned to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-approval-is-pinned-to-a-digest-of-the-approved-declaration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DeclarationDigest;
use PHPUnit\Framework\TestCase;

/**
 * The digest is stable under key order and changes with any content change.
 */
class DeclarationDigestTest extends TestCase {

	/**
	 * The digest is sha256 over the canonical JSON.
	 *
	 * @return void
	 */
	public function testDigestIsSha256OfCanonicalJson(): void {
		$entry = ['b' => 1, 'a' => 'x/y', 'c' => 1.0];

		self::assertSame(
			expected: 'sha256:' . hash(algo: 'sha256', data: '{"a":"x/y","b":1,"c":1.0}'),
			actual: (new DeclarationDigest())->digest(entry: $entry)
		);
	}//end testDigestIsSha256OfCanonicalJson()

	/**
	 * Map key order, also nested, does not change the digest.
	 *
	 * @return void
	 */
	public function testKeyOrderDoesNotMatter(): void {
		$digest = new DeclarationDigest();
		$one = ['baseUrl' => 'https://a', 'rules' => [['method' => 'GET', 'path' => '/x']], 'meta' => ['z' => 1, 'y' => 2]];
		$two = ['meta' => ['y' => 2, 'z' => 1], 'rules' => [['path' => '/x', 'method' => 'GET']], 'baseUrl' => 'https://a'];

		self::assertSame(expected: $digest->digest(entry: $one), actual: $digest->digest(entry: $two));
	}//end testKeyOrderDoesNotMatter()

	/**
	 * List order is content: reordering a list changes the digest.
	 *
	 * @return void
	 */
	public function testListOrderMatters(): void {
		$digest = new DeclarationDigest();

		self::assertNotSame(
			expected: $digest->digest(entry: ['rules' => ['/a', '/b']]),
			actual: $digest->digest(entry: ['rules' => ['/b', '/a']])
		);
	}//end testListOrderMatters()

	/**
	 * A changed value, or an integer turned float, changes the digest.
	 *
	 * @return void
	 */
	public function testValueChangesChangeTheDigest(): void {
		$digest = new DeclarationDigest();
		$base = $digest->digest(entry: ['baseUrl' => 'https://a', 'limit' => 1]);

		self::assertNotSame(expected: $base, actual: $digest->digest(entry: ['baseUrl' => 'https://b', 'limit' => 1]));
		self::assertNotSame(expected: $base, actual: $digest->digest(entry: ['baseUrl' => 'https://a', 'limit' => 1.0]));
	}//end testValueChangesChangeTheDigest()

	/**
	 * Unicode and slashes are hashed unescaped.
	 *
	 * @return void
	 */
	public function testUnicodeAndSlashesAreUnescaped(): void {
		self::assertSame(
			expected: 'sha256:' . hash(algo: 'sha256', data: '{"name":"Gemeente Zuiddrecht é/ü"}'),
			actual: (new DeclarationDigest())->digest(entry: ['name' => 'Gemeente Zuiddrecht é/ü'])
		);
	}//end testUnicodeAndSlashesAreUnescaped()
}//end class
