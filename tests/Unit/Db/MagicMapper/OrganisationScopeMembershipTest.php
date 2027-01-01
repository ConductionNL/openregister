<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeMembership;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether an organisation scope holds an object's organisation, for every
 * scope mode, with and without an organisation on the object.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationScopeMembership::class)]
class OrganisationScopeMembershipTest extends TestCase {

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string|null, 2: bool}>
	 */
	public static function cases(): array {
		$uuids = ['org-a', 'org-b'];

		return [
			'all holds a member'               => [['mode' => 'all'], 'org-z', true],
			'all holds no organisation'        => [['mode' => 'all'], null, true],
			'none holds a member'              => [['mode' => 'none', 'uuids' => $uuids], 'org-a', false],
			'none holds no organisation'       => [['mode' => 'none'], null, false],
			'null-only holds no organisation'  => [['mode' => 'null-only'], null, true],
			'null-only refuses a member'       => [['mode' => 'null-only', 'uuids' => $uuids], 'org-a', false],
			'in holds a listed organisation'   => [['mode' => 'in', 'uuids' => $uuids], 'org-b', true],
			'in refuses an unlisted one'       => [['mode' => 'in', 'uuids' => $uuids], 'org-z', false],
			'in refuses no organisation'       => [['mode' => 'in', 'uuids' => $uuids], null, false],
			'in without uuids holds nothing'   => [['mode' => 'in'], 'org-a', false],
			'in-or-null holds a listed one'    => [['mode' => 'in-or-null', 'uuids' => $uuids], 'org-a', true],
			'in-or-null holds no organisation' => [['mode' => 'in-or-null', 'uuids' => $uuids], null, true],
			'in-or-null refuses an unlisted'   => [['mode' => 'in-or-null', 'uuids' => $uuids], 'org-z', false],
			'no mode holds nothing'            => [['uuids' => $uuids], 'org-a', false],
			'no mode refuses no organisation'  => [[], null, false],
		];
	}

	/**
	 * @param array<string, mixed> $scope        The scope.
	 * @param string|null          $organisation The object's organisation.
	 * @param bool                 $expected     Whether the scope holds it.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheScopeHoldsTheOrganisationAsItsModeSays(array $scope, ?string $organisation, bool $expected): void {
		$this->assertSame($expected, OrganisationScopeMembership::holds($scope, $organisation));
	}
}
