<?php

/**
 * RuntimeGroupRightsAddToTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Authorization\RuntimeGroupRights::addTo}:
 * an app's runtime-declared rules join the rights of the groups it manages,
 * after the rules already there, each rule once (key order does not make a
 * second one), schemas and registers alike; a rule of a group the app does not
 * manage is left out and an action that gains nothing is not created.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Authorization\DeclaredGroupRights;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use OCA\OpenRegister\Service\Authorization\RuntimeGroupRights;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class RuntimeGroupRightsAddToTest extends TestCase {

	private array $stored = [];

	private IAppConfig&MockObject $config;

	protected function setUp(): void {
		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);
		$this->config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
	}

	private function runtime(): RuntimeGroupRights {
		return new RuntimeGroupRights($this->config, new DeclaredGroupRights(new RbacGroupCollector()));
	}

	public function testNothingDeclaredLeavesTheRightsAsTheyAre(): void {
		$rights = ['schemas' => ['case' => ['read' => ['team-a']]], 'registers' => []];

		$this->assertSame($rights, $this->runtime()->addTo('dossiq', $rights, ['team-a', 'team-b']));
	}

	public function testManagedRulesAreAddedAfterTheExistingOnes(): void {
		$runtime = $this->runtime();
		$runtime->declare('dossiq', 'schema', 'case', ['read' => ['team-b'], 'update' => ['team-b']]);
		$runtime->declare('dossiq', 'register', 'dossiq', ['read' => ['team-b']]);

		$this->assertSame(
			[
				'schemas'   => ['case' => ['read' => ['team-a', 'team-b'], 'update' => ['team-b']]],
				'registers' => ['dossiq' => ['read' => ['team-b']]],
			],
			$runtime->addTo('dossiq', ['schemas' => ['case' => ['read' => ['team-a']]], 'registers' => []], ['team-b'])
		);
	}

	public function testARuleOfAGroupTheAppDoesNotManageIsLeftOut(): void {
		$runtime = $this->runtime();
		$runtime->declare('dossiq', 'schema', 'case', ['read' => ['team-b', 'team-c'], 'delete' => ['team-c']]);

		$result = $runtime->addTo('dossiq', ['schemas' => [], 'registers' => []], ['team-b']);

		$this->assertSame(['schemas' => ['case' => ['read' => ['team-b']]], 'registers' => []], $result);
		$this->assertArrayNotHasKey('delete', $result['schemas']['case'], 'an action that gains nothing is not created');
	}

	public function testARulePresentAlreadyIsNotAddedTwiceWhateverItsKeyOrder(): void {
		$team = ['group' => 'team-b', 'match' => ['caseType' => 'ct-1', 'status' => 'open']];
		$same = ['match' => ['status' => 'open', 'caseType' => 'ct-1'], 'group' => 'team-b'];
		$runtime = $this->runtime();
		$runtime->declare('dossiq', 'schema', 'case', ['read' => [$team, 'team-b']]);

		$result = $runtime->addTo('dossiq', ['schemas' => ['case' => ['read' => [$same]]], 'registers' => []], ['team-b']);

		$this->assertSame([$same, 'team-b'], $result['schemas']['case']['read']);
	}

	public function testARuleDeclaredTwiceIsAddedOnce(): void {
		$runtime = $this->runtime();
		$runtime->declare('dossiq', 'schema', 'case', ['read' => ['team-b', 'team-b']]);

		$this->assertSame(['team-b'], $runtime->addTo('dossiq', ['schemas' => [], 'registers' => []], ['team-b'])['schemas']['case']['read']);
	}

	public function testOnlyTheNamedAppsDeclarationsAreAdded(): void {
		$runtime = $this->runtime();
		$runtime->declare('pipelinq', 'schema', 'case', ['read' => ['team-b']]);

		$this->assertSame(['schemas' => [], 'registers' => []], $runtime->addTo('dossiq', ['schemas' => [], 'registers' => []], ['team-b']));
	}
}
