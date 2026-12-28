<?php

/**
 * DeclaredProviderResolverTailTest — the review of an invalid declaration whose rules are not a list.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Credential\DeclarationValidator;
use OCA\OpenRegister\Service\Credential\DeclaredProviderApprovals;
use OCA\OpenRegister\Service\Credential\DeclaredProviderLoader;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * DeclaredProviderResolver::review() for an invalid declaration.
 */
#[CoversClass(DeclaredProviderResolver::class)]
class DeclaredProviderResolverTailTest extends TestCase {

	/**
	 * An invalid declaration is listed with its reason, no lane, its identifier as title and no rules.
	 *
	 * @return void
	 */
	public function testAnInvalidDeclarationWithRulesThatAreNotAListShowsNoRules(): void {
		$declaration = [
			'app' => 'alpha',
			'valid' => false,
			'lane' => '',
			'reason' => 'allowRules must be a list',
			'entry' => ['identifier' => 'alpha:forge', 'baseUrl' => 'https://forge.example/api', 'allowRules' => 'everything'],
		];
		$loader = $this->createMock(DeclaredProviderLoader::class);
		$loader->method('all')->willReturn(['alpha:forge' => $declaration]);
		$loader->method('get')->with('alpha:forge')->willReturn($declaration);
		$approvals = $this->createMock(DeclaredProviderApprovals::class);
		$approvals->expects($this->never())->method('decisionsFor');

		$rows = (new DeclaredProviderResolver(
			loader: $loader,
			approvals: $approvals,
			validator: $this->createMock(DeclarationValidator::class)
		))->review();

		$this->assertCount(1, $rows);
		$this->assertSame('alpha:forge', $rows[0]['title']);
		$this->assertSame('invalid', $rows[0]['status']);
		$this->assertSame('', $rows[0]['lane']);
		$this->assertSame('forge.example', $rows[0]['host']);
		$this->assertSame([], $rows[0]['allowRules']);
		$this->assertSame('allowRules must be a list', $rows[0]['reason']);
	}//end testAnInvalidDeclarationWithRulesThatAreNotAListShowsNoRules()

	/**
	 * An invalid declaration that still names a lane is listed without it, and is never auto-admitted.
	 *
	 * @return void
	 */
	public function testAnInvalidDeclarationHidesTheLaneItNames(): void {
		$declaration = [
			'app' => 'alpha',
			'valid' => false,
			'lane' => DeclarationValidator::LANE_NARROWING,
			'reason' => 'baseUrl must be https',
			'entry' => ['identifier' => 'alpha:forge', 'baseUrl' => 'http://forge.example/api'],
		];
		$loader = $this->createMock(DeclaredProviderLoader::class);
		$loader->method('all')->willReturn(['alpha:forge' => $declaration]);
		$loader->method('get')->with('alpha:forge')->willReturn($declaration);

		$rows = (new DeclaredProviderResolver(
			loader: $loader,
			approvals: $this->createMock(DeclaredProviderApprovals::class),
			validator: $this->createMock(DeclarationValidator::class)
		))->review();

		$this->assertSame('', $rows[0]['lane']);
		$this->assertFalse($rows[0]['autoAdmitted']);
		$this->assertSame('baseUrl must be https', $rows[0]['reason']);
	}//end testAnInvalidDeclarationHidesTheLaneItNames()
}//end class
