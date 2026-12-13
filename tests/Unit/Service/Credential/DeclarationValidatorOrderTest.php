<?php

/**
 * DeclarationValidatorOrderTest: which problem an entry with several is refused for.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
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
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-must-be-a-host-locked-proxy-entry
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DeclarationValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The checks run in a fixed order and the first problem is the reason given.
 */
#[CoversClass(DeclarationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\DeclarationDigest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\DeclarationNarrowing::class)]
final class DeclarationValidatorOrderTest extends TestCase {

	/**
	 * A sound novel declaration of app `alpha`, with overrides.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function entry(array $overrides=[]): array {
		return array_merge(
			[
				'identifier' => 'alpha:codeberg',
				'title' => 'Codeberg',
				'baseUrl' => 'https://codeberg.org/api/v1',
				'authScheme' => ['header' => 'Authorization', 'template' => 'token {secret}'],
				'allowRules' => [['method' => 'GET', 'pathPattern' => '/repos/*']],
			],
			$overrides
		);
	}//end entry()

	/**
	 * The entry is refused for the expected reason.
	 *
	 * @param array<string, mixed> $entry  The entry.
	 * @param string               $reason The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('faultyEntries')]
	public function testTheFirstProblemIsTheReason(array $entry, string $reason): void {
		$outcome = (new DeclarationValidator())->validate(appId: 'alpha', key: 'alpha:codeberg', entry: $entry, catalogue: []);

		$this->assertSame(['valid' => false, 'reason' => $reason, 'lane' => ''], $outcome);
	}//end testTheFirstProblemIsTheReason()

	/**
	 * Entries with one or more problems and the reason each is refused for.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function faultyEntries(): array {
		return [
			'inject_only before unknown fields' => [self::entry(['inject_only' => true, 'x' => 1]), 'a declared provider cannot be inject_only'],
			'unknown field before identifier' => [self::entry(['x' => 1, 'identifier' => 'beta:x']), 'unknown field "x"'],
			'identifier before title' => [self::entry(['identifier' => 7, 'title' => '']), 'the identifier must equal its key'],
			'title before baseUrl' => [self::entry(['title' => ' ', 'baseUrl' => 'http://x']), 'the entry has no title'],
			'baseUrl before authScheme' => [self::entry(['baseUrl' => 'https://u:p@x', 'authScheme' => null]), 'the entry has no https baseUrl'],
			'authScheme before rules' => [self::entry(['authScheme' => ['header' => 'A'], 'allowRules' => null]), 'the authScheme must name a header and a template carrying {secret}'],
			'an extra auth field' => [self::entry(['authScheme' => ['header' => 'A', 'template' => '{secret}', 'x' => 1]]), 'the authScheme must carry only a header and a template'],
			'a header with a space' => [self::entry(['authScheme' => ['header' => 'X Key', 'template' => '{secret}']]), 'the authScheme must name a header and a template carrying {secret}'],
			'rules as a map' => [self::entry(['allowRules' => ['a' => ['method' => 'GET', 'pathPattern' => '/']]]), 'the entry has no allowRules'],
			'the first bad rule wins' => [self::entry(['allowRules' => [['method' => 'GET', 'pathPattern' => '/'], ['method' => 'get', 'pathPattern' => ''], ['x' => 1]]]), 'an allow-rule must name an upper-case method'],
			'a rule that is not an object' => [self::entry(['allowRules' => ['GET /']]), 'an allow-rule may carry only a method and a pathPattern'],
			'an empty pattern' => [self::entry(['allowRules' => [['method' => 'GET', 'pathPattern' => '']]]), 'an allow-rule must carry a /-rooted pathPattern'],
			'a relative pattern' => [self::entry(['allowRules' => [['method' => 'GET', 'pathPattern' => 'repos']]]), 'an allow-rule must carry a /-rooted pathPattern'],
			'a missing local id' => [self::entry(['identifier' => 'alpha:']), 'the identifier must equal its key'],
		];
	}//end faultyEntries()
}//end class
