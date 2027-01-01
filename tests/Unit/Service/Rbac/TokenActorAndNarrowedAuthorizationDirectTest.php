<?php

/**
 * PersonalTokenActor and NarrowedAuthorization called directly: how a personal token is named as an
 * actor, and when a (token-narrowed) authorization block declares no rule of its own.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\NarrowedAuthorization;
use OCA\OpenRegister\Service\Rbac\PersonalTokenActor;
use OCA\OpenRegister\Service\Rbac\TokenGrantNarrower;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TokenActorAndNarrowedAuthorizationDirectTest extends TestCase {

	public function testATokenIsNamedByItsIdBehindThePrefix(): void {
		$this->assertSame('app-password:', PersonalTokenActor::PREFIX);
		$this->assertSame('app-password:42', PersonalTokenActor::idOf('42'));
		$this->assertSame('app-password:', PersonalTokenActor::idOf(''));
	}

	public function testATokenNameNeverLooksLikeAConsumerUuid(): void {
		$id = PersonalTokenActor::idOf('5f0c6f1e-0000-4000-8000-000000000000');

		$this->assertStringStartsWith(PersonalTokenActor::PREFIX, $id);
		$this->assertSame(0, preg_match('/^[0-9a-f-]{36}$/', $id));
	}

	public static function blocks(): array {
		$marker = TokenGrantNarrower::MARKER;

		return [
			'no block'                   => [null, true],
			'empty block'                => [[], true],
			'only the token marker'      => [[$marker => ['verbs' => ['read']]], true],
			'marker with empty ceiling'  => [[$marker => []], true],
			'a rule of its own'          => [['read' => ['admin']], false],
			'a rule beside the marker'   => [[$marker => ['verbs' => ['read']], 'read' => []], false],
			'a closed rule'              => [['create' => []], false],
			'a list block'               => [[['group' => 'x']], false],
		];
	}

	#[DataProvider('blocks')]
	public function testDeclaresNoRules(?array $authorization, bool $expected): void {
		$this->assertSame($expected, NarrowedAuthorization::declaresNoRules($authorization));
	}
}
