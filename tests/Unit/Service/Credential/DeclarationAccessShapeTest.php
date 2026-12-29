<?php

/**
 * Tests for the auth-scheme and allow-rule checks of a declared provider entry.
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
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-must-be-a-host-locked-proxy-entry
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DeclarationAccessShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A sound auth scheme and sound allow-rules pass; each kind of fault is named.
 */
#[CoversClass(DeclarationAccessShape::class)]
class DeclarationAccessShapeTest extends TestCase {

	/**
	 * A header with a `{secret}` template is a sound auth scheme.
	 *
	 * @return void
	 */
	public function testASoundAuthSchemePasses(): void {
		$shape = new DeclarationAccessShape();

		$this->assertNull(actual: $shape->authSchemeError(scheme: ['header' => 'X-Api-Key', 'template' => 'Bearer {secret}']));
	}//end testASoundAuthSchemePasses()

	/**
	 * The auth schemes that are refused, and why.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function badAuthSchemes(): array {
		$fields = 'the authScheme must carry only a header and a template';
		$parts = 'the authScheme must name a header and a template carrying {secret}';
		return [
			'not an object'           => ['Bearer {secret}', $fields],
			'an extra field'          => [['header' => 'X-Key', 'template' => '{secret}', 'query' => 'k'], $fields],
			'no header'               => [['template' => '{secret}'], $parts],
			'a header with a space'   => [['header' => 'X Key', 'template' => '{secret}'], $parts],
			'a template without slot' => [['header' => 'X-Key', 'template' => 'Bearer token'], $parts],
			'a template not a string' => [['header' => 'X-Key', 'template' => 42], $parts],
		];
	}//end badAuthSchemes()

	/**
	 * Each faulty auth scheme is refused with its reason.
	 *
	 * @param mixed  $scheme The auth scheme.
	 * @param string $reason The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('badAuthSchemes')]
	public function testAFaultyAuthSchemeIsNamed(mixed $scheme, string $reason): void {
		$this->assertSame(expected: $reason, actual: (new DeclarationAccessShape())->authSchemeError(scheme: $scheme));
	}//end testAFaultyAuthSchemeIsNamed()

	/**
	 * A list of rules with an upper-case method and a rooted pattern passes, `$why` included.
	 *
	 * @return void
	 */
	public function testSoundRulesPass(): void {
		$rules = [
			['method' => 'GET', 'pathPattern' => '/items/*'],
			['method' => 'POST', 'pathPattern' => '/items', '$why' => 'create items'],
		];

		$this->assertNull(actual: (new DeclarationAccessShape())->rulesError(rules: $rules));
	}//end testSoundRulesPass()

	/**
	 * The allow-rule lists that are refused, and why.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function badRules(): array {
		$none   = 'the entry has no allowRules';
		$fields = 'an allow-rule may carry only a method and a pathPattern';
		$method = 'an allow-rule must name an upper-case method';
		$rooted = 'an allow-rule must carry a /-rooted pathPattern';
		return [
			'missing'               => [null, $none],
			'empty'                 => [[], $none],
			'a map, not a list'     => [['a' => ['method' => 'GET', 'pathPattern' => '/']], $none],
			'a rule not an object'  => [['GET /'], $fields],
			'an extra rule field'   => [[['method' => 'GET', 'pathPattern' => '/', 'host' => 'x']], $fields],
			'a lower-case method'   => [[['method' => 'get', 'pathPattern' => '/']], $method],
			'no method'             => [[['pathPattern' => '/']], $method],
			'an unrooted pattern'   => [[['method' => 'GET', 'pathPattern' => 'items']], $rooted],
			'an empty pattern'      => [[['method' => 'GET', 'pathPattern' => '']], $rooted],
			'the second rule fails' => [[['method' => 'GET', 'pathPattern' => '/'], ['method' => 'DELETE']], $rooted],
		];
	}//end badRules()

	/**
	 * Each faulty allow-rule list is refused with the first fault found.
	 *
	 * @param mixed  $rules  The allow-rules.
	 * @param string $reason The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('badRules')]
	public function testFaultyRulesAreNamed(mixed $rules, string $reason): void {
		$this->assertSame(expected: $reason, actual: (new DeclarationAccessShape())->rulesError(rules: $rules));
	}//end testFaultyRulesAreNamed()
}//end class
