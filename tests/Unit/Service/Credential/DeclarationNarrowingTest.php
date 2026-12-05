<?php

/**
 * Tests for the narrowing check of an `extends` provider declaration.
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
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-that-widens-beyond-its-base-is-rejected-never-escalated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DeclarationNarrowing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A declaration that extends a reviewed provider is accepted only when provably narrower.
 */
class DeclarationNarrowingTest extends TestCase {

	/**
	 * The reviewed catalogue the declarations extend.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function catalogue(): array {
		return [
			'github' => [
				'baseUrl' => 'https://api.github.com',
				'authScheme' => 'bearer',
				'allowRules' => [
					['method' => 'GET', 'pathPattern' => '/repos/*'],
					['method' => 'post', 'pathPattern' => '/repos/*/issues'],
				],
			],
			'vault' => [
				'baseUrl' => 'https://vault.example',
				'authScheme' => 'bearer',
				'inject_only' => true,
				'allowRules' => [['method' => 'GET', 'pathPattern' => '/*']],
			],
			'oauth' => [
				'baseUrl' => 'https://login.example',
				'authScheme' => 'oauth2',
				'kind' => 'oauth2',
				'allowRules' => [['method' => 'GET', 'pathPattern' => '/*']],
			],
			'norules' => [
				'baseUrl' => 'https://plain.example',
				'authScheme' => 'bearer',
				'allowRules' => 'not a list',
			],
		];
	}//end catalogue()

	/**
	 * A declared entry extending the github provider with the given rules.
	 *
	 * @param array<int, array{method: string, pathPattern: string}> $rules   The declared rules.
	 * @param string                                                  $extends The reviewed provider it extends.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(array $rules, string $extends='github'): array {
		return [
			'extends' => $extends,
			'baseUrl' => self::catalogue()[$extends]['baseUrl'] ?? 'https://api.github.com',
			'authScheme' => self::catalogue()[$extends]['authScheme'] ?? 'bearer',
			'allowRules' => $rules,
		];
	}//end entry()

	/**
	 * A narrower rule set is accepted.
	 *
	 * @return void
	 */
	public function testNarrowerDeclarationHasNoError(): void {
		$entry = self::entry(rules: [
			['method' => 'GET', 'pathPattern' => '/repos/conduction/openregister'],
			['method' => 'POST', 'pathPattern' => '/repos/*/issues'],
		]);

		self::assertNull(actual: (new DeclarationNarrowing())->narrowingError(entry: $entry, catalogue: self::catalogue()));
	}//end testNarrowerDeclarationHasNoError()

	/**
	 * An extends that names nothing reviewed, or no string, is refused.
	 *
	 * @return void
	 */
	public function testUnknownOrMissingBaseIsRefused(): void {
		$narrowing = new DeclarationNarrowing();
		$unknown = self::entry(rules: []);
		$unknown['extends'] = 'nope';
		$missing = self::entry(rules: []);
		unset($missing['extends']);

		self::assertSame(expected: 'extends names no reviewed provider', actual: $narrowing->narrowingError(entry: $unknown, catalogue: self::catalogue()));
		self::assertSame(expected: 'extends names no reviewed provider', actual: $narrowing->narrowingError(entry: $missing, catalogue: self::catalogue()));
	}//end testUnknownOrMissingBaseIsRefused()

	/**
	 * Inject-only and kind-typed providers cannot be narrowed.
	 *
	 * @return void
	 */
	public function testInjectOnlyAndKindProvidersCannotBeNarrowed(): void {
		$narrowing = new DeclarationNarrowing();
		$rule = [['method' => 'GET', 'pathPattern' => '/x']];

		self::assertSame(
			expected: 'extends names a provider that cannot be narrowed',
			actual: $narrowing->narrowingError(entry: self::entry(rules: $rule, extends: 'vault'), catalogue: self::catalogue())
		);
		self::assertSame(
			expected: 'extends names a provider that cannot be narrowed',
			actual: $narrowing->narrowingError(entry: self::entry(rules: $rule, extends: 'oauth'), catalogue: self::catalogue())
		);
	}//end testInjectOnlyAndKindProvidersCannotBeNarrowed()

	/**
	 * A changed base URL or auth scheme is refused.
	 *
	 * @return void
	 */
	public function testChangedBaseUrlOrAuthSchemeIsRefused(): void {
		$narrowing = new DeclarationNarrowing();
		$url = self::entry(rules: []);
		$url['baseUrl'] = 'https://evil.example';
		$scheme = self::entry(rules: []);
		$scheme['authScheme'] = 'basic';

		$refusal = 'extends must keep the base baseUrl and authScheme';
		self::assertSame(expected: $refusal, actual: $narrowing->narrowingError(entry: $url, catalogue: self::catalogue()));
		self::assertSame(expected: $refusal, actual: $narrowing->narrowingError(entry: $scheme, catalogue: self::catalogue()));
	}//end testChangedBaseUrlOrAuthSchemeIsRefused()

	/**
	 * A rule wider than the base, or with another method, names itself in the error.
	 *
	 * @return void
	 */
	public function testWiderRuleIsNamed(): void {
		$narrowing = new DeclarationNarrowing();

		self::assertSame(
			expected: 'the rule GET /users/* is not narrower than the base',
			actual: $narrowing->narrowingError(entry: self::entry(rules: [['method' => 'GET', 'pathPattern' => '/users/*']]), catalogue: self::catalogue())
		);
		self::assertSame(
			expected: 'the rule DELETE /repos/x is not narrower than the base',
			actual: $narrowing->narrowingError(entry: self::entry(rules: [['method' => 'DELETE', 'pathPattern' => '/repos/x']]), catalogue: self::catalogue())
		);
	}//end testWiderRuleIsNamed()

	/**
	 * A base whose allow-rules are not a list covers nothing.
	 *
	 * @return void
	 */
	public function testBaseWithoutRuleListCoversNothing(): void {
		self::assertSame(
			expected: 'the rule GET /x is not narrower than the base',
			actual: (new DeclarationNarrowing())->narrowingError(
				entry: self::entry(rules: [['method' => 'GET', 'pathPattern' => '/x']], extends: 'norules'),
				catalogue: self::catalogue()
			)
		);
	}//end testBaseWithoutRuleListCoversNothing()

	/**
	 * Base and declared patterns with the expected inclusion verdict.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function patterns(): array {
		return [
			'identical literal' => ['/repos/a', '/repos/a', true],
			'star absorbs a literal' => ['/repos/*', '/repos/a/b', true],
			'star absorbs a declared star' => ['/repos/*', '/repos/*/issues', true],
			'star in the middle' => ['/repos/*/issues', '/repos/x/issues', true],
			'two stars' => ['/*/x/*', '/a/x/b/c', true],
			'literal never absorbs a star' => ['/repos/a', '/repos/*', false],
			'different literal' => ['/repos/a', '/repos/b', false],
			'declared longer than a literal base' => ['/repos', '/repos/a', false],
			'empty base' => ['', '/repos', false],
			'empty declared' => ['/*', '', false],
			'declared not rooted' => ['*', 'repos', false],
			'declared question mark' => ['/*', '/repo?', false],
			'declared bracket' => ['/*', '/repo[s]', false],
			'declared backslash' => ['/*', '/repo\\s', false],
			'declared traversal segment' => ['/*', '/repos/../admin', false],
			'declared dot segment' => ['/*', '/repos/./x', false],
			'declared empty segment' => ['/*', '/repos//x', false],
			'declared trailing slash is fine' => ['/repos/*', '/repos/a/', true],
			'declared double dot inside a segment' => ['/*', '/repos/a..b', false],
			'base glob covers only itself' => ['/repo?', '/repo?', false],
			'base glob does not cover a literal' => ['/repo?', '/repos', false],
		];
	}//end patterns()

	/**
	 * Covers answers true only when inclusion is shown.
	 *
	 * @param string $base     The base pattern.
	 * @param string $declared The declared pattern.
	 * @param bool   $expected The verdict.
	 *
	 * @return void
	 */
	#[DataProvider('patterns')]
	public function testCovers(string $base, string $declared, bool $expected): void {
		self::assertSame(expected: $expected, actual: (new DeclarationNarrowing())->covers(basePattern: $base, declaredPattern: $declared));
	}//end testCovers()
}//end class
