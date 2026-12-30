<?php

/**
 * The access set of one object, for blocks written in every odd way.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ObjectPermissionsResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Principals named in objects, empty names, non-string keys, role maps and settings in one block.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectPermissionsResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PermissionCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\HoldersRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RoleActionMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleOrigin::class)]
class ObjectPermissionsResolverEdgesTest extends TestCase {

	/**
	 * The access set, one line per holder and rule, in block order.
	 *
	 * An entry names its principal by `principal`, `group`, `role` or `user`, first one
	 * set wins; an empty name, a number, a non-string key, a non-list entry and a setting
	 * grant nothing; a role's holders get every action of the role; an empty or non-array
	 * block is skipped; a deny is reported beside the grants.
	 *
	 * @return void
	 */
	public function testTheAccessSetKeepsBlockOrderAndSkipsWhatNamesNobody(): void {
		$set = (new ObjectPermissionsResolver())->holders(
			blocks: [
				'object'   => [
					'update' => [['user' => 'jan', 'match' => ['a' => 1]], '', 7, ['group' => ''], ['role' => 'r', 'group' => 'g']],
					'roles'  => ['behandelaar' => ['kees', ['group' => 'team'], ''], 5 => ['x'], 'leeg' => 'nope'],
					'read'   => ['piet'],
					3        => ['numeric'],
					'scope'  => ['org'],
					'deny'   => ['read' => [['principal' => 'waarnemers']]],
				],
				'schema'   => [],
				'register' => 'not-a-block',
			],
			roleDefinitions: [['name' => 'behandelaar', 'actions' => ['read', 'delete']]]
		);

		$lines = [];
		foreach ($set['holders'] as $holder) {
			foreach ($holder['rules'] as $rule) {
				$lines[] = implode(' ', [$holder['principal'], implode(',', $holder['verbs']), $rule['action'], $rule['level'], ($rule['role'] ?? '-'), ($rule['conditional'] === true ? 'conditional' : 'plain')]);
			}
		}

		$this->assertSame(
			[
				'jan update update object - conditional',
				'g update update object - plain',
				'kees read,delete read object behandelaar plain',
				'kees read,delete delete object behandelaar plain',
				'team read,delete read object behandelaar plain',
				'team read,delete delete object behandelaar plain',
				'piet read read object - plain',
			],
			$lines
		);
		$this->assertSame(['g'], [$set['holders'][1]['rules'][0]['rule']['group']]);
		$this->assertSame([['waarnemers', 'read', 'object']], array_map(static fn (array $rule): array => [$rule['principal'], $rule['action'], $rule['level']], $set['denied']));
	}//end testTheAccessSetKeepsBlockOrderAndSkipsWhatNamesNobody()
}//end class
