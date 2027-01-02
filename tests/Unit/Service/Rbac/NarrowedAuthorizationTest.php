<?php

/**
 * Unit tests for the narrowed-authorization readers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\NarrowedAuthorization;
use OCA\OpenRegister\Service\Rbac\TokenGrantNarrower;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A block open to everybody is told apart from one that holds a rule, and only an anonymous caller is refused.
 */
final class NarrowedAuthorizationTest extends TestCase {

	/**
	 * Blocks and whether they declare no rule of their own.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: bool}>
	 */
	public static function blocks(): array {
		return [
			'no block'                    => [null, true],
			'empty block'                 => [[], true],
			'only the token marker'       => [[TokenGrantNarrower::MARKER => ['read']], true],
			'a rule for one verb'         => [['read' => ['public']], false],
			'a rule plus the token marker' => [['read' => ['editors'], TokenGrantNarrower::MARKER => ['read']], false],
		];
	}//end blocks()

	/**
	 * Only a rule of its own makes a block closed; the token marker does not.
	 *
	 * @param array<string, mixed>|null $block    The block.
	 * @param bool                      $expected Whether it declares no rules.
	 *
	 * @return void
	 */
	#[DataProvider('blocks')]
	public function testDeclaresNoRulesIgnoresTheTokenMarker(?array $block, bool $expected): void {
		$this->assertSame($expected, NarrowedAuthorization::declaresNoRules($block));
	}//end testDeclaresNoRulesIgnoresTheTokenMarker()

	/**
	 * An anonymous caller is refused by an open block and is not refused by a declared rule.
	 *
	 * @return void
	 */
	public function testTheDefaultRefusesAnAnonymousCallerOnlyWhenNoRuleIsDeclared(): void {
		$this->assertTrue(NarrowedAuthorization::defaultRefusesAnonymous(null, null));
		$this->assertTrue(NarrowedAuthorization::defaultRefusesAnonymous([TokenGrantNarrower::MARKER => ['read']], null));
		$this->assertFalse(NarrowedAuthorization::defaultRefusesAnonymous(['read' => ['public']], null));
	}//end testTheDefaultRefusesAnAnonymousCallerOnlyWhenNoRuleIsDeclared()

	/**
	 * A signed-in caller is never refused by the default, whatever the block holds.
	 *
	 * @return void
	 */
	public function testTheDefaultNeverRefusesASignedInCaller(): void {
		$this->assertFalse(NarrowedAuthorization::defaultRefusesAnonymous(null, 'alice'));
		$this->assertFalse(NarrowedAuthorization::defaultRefusesAnonymous([], 'alice'));
	}//end testTheDefaultNeverRefusesASignedInCaller()
}//end class
