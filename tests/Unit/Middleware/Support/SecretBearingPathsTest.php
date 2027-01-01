<?php

/**
 * SecretBearingPathsTest: which API paths carry a capability token.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/openapi-generation/spec.md#requirement-error-responses-never-echo-a-secret-bearing-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\SecretBearingPaths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\SecretBearingPaths::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
class SecretBearingPathsTest extends TestCase {

	/**
	 * Paths and whether they carry a token.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function paths(): array {
		return [
			'webhook trigger'           => ['/api/flows/hooks/0123456789abcdef0123456789abcdef', true],
			'webhook trigger with path' => ['/api/flows/hooks/0123456789abcdef0123456789abcdef/a/b', true],
			'full request path'         => ['/index.php/apps/openregister/api/flows/hooks/0123', true],
			'versioned webhook trigger' => ['/index.php/apps/openregister/api/v1/flows/hooks/0123', true],
			'versioned share link'      => ['/api/v1/shared/t1', true],
			'run signal'                => ['/api/flow-run-signals/k1', true],
			'case token'                => ['/api/public/case-tokens/t1', true],
			'calendar feed'             => ['/api/public/calendar-feeds/t1.ics', true],
			'share link'                => ['/api/shared/t1', true],
			'import progress'           => ['/api/record-import/progress/t1', true],
			'flows'                     => ['/api/flows', false],
			'flow runs'                 => ['/api/flows/1/runs', false],
			'objects'                   => ['/apps/openregister/api/objects/1/2', false],
			'versioned flows'           => ['/api/v1/flows', false],
		];
	}//end paths()

	/**
	 * Each path is classified as expected.
	 *
	 * @param string $path     The path.
	 * @param bool   $expected Whether it carries a token.
	 *
	 * @return void
	 */
	#[DataProvider('paths')]
	public function testClassifiesThePath(string $path, bool $expected): void {
		$this->assertSame($expected, SecretBearingPaths::matches(path: $path));
	}//end testClassifiesThePath()
}//end class
