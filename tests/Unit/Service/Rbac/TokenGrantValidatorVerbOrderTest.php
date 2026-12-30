<?php

/**
 * Which verb refusal comes first: per verb in list order, then manage, unknown, wider.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogue;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The first refusal is the one the caller shows, so its order is pinned here.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\TokenGrantValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PermissionCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrant::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantReach::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTerms::class)]
class TokenGrantValidatorVerbOrderTest extends TestCase {

	/**
	 * Verb lists and the refusal each gets from an issuer holding only `read`.
	 *
	 * @return array<string, array{0: array<int, mixed>, 1: string|null}>
	 */
	public static function verbLists(): array {
		return [
			'manage before unknown'      => [['manage', 'no-such-verb'], '"manage" cannot be granted to a token: it changes the access rules themselves'],
			'unknown before wider'       => [['no-such-verb', 'delete'], '"no-such-verb" is not a permission verb this instance knows'],
			'wider of a known verb'      => [['read', 'delete'], '"delete" is wider than the issuer\'s own rights; a token narrows, it never mints'],
			'not a list'                 => ['read', 'a grant must name at least one verb; an empty list is not "every verb", it is a filter that filters nothing'],
			'every verb held'            => [['read'], null],
		];
	}//end verbLists()

	/**
	 * The first offending verb, and its first failing check, names the refusal.
	 *
	 * @param mixed       $verbs    The submitted verbs.
	 * @param string|null $expected The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('verbLists')]
	public function testTheFirstOffendingVerbNamesTheRefusal(mixed $verbs, ?string $expected): void {
		$validator = new TokenGrantValidator(catalogue: new PermissionCatalogue());
		$grant     = ['verbs' => $verbs, 'expiresAt' => '2026-11-01T00:00:00+00:00'];
		$issue     = new TokenGrantIssue(grant: $grant, issuerVerbs: ['read'], now: new DateTimeImmutable('2026-09-18T12:00:00+00:00'));

		$this->assertSame($expected, $validator->refusalFor(issue: $issue));
	}//end testTheFirstOffendingVerbNamesTheRefusal()
}//end class
