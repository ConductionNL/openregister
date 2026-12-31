<?php

/**
 * An app declares the rules it projects at runtime (REQ-RPG-001).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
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
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\RuntimeGroupRightsInterface;
use OCA\OpenRegister\Service\Authorization\DeclaredGroupRights;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use OCA\OpenRegister\Service\Authorization\RuntimeGroupRights;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Authorization\RuntimeGroupRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\DeclaredGroupRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RuntimeGroupRightsTest extends TestCase {

	/**
	 * The stored app-config values.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The app config.
	 *
	 * @var IAppConfig&MockObject
	 */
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
		$this->config->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->stored[$key]);
			}
		);
	}

	private function runtime(): RuntimeGroupRights {
		return new RuntimeGroupRights($this->config, new DeclaredGroupRights(new RbacGroupCollector()));
	}

	public function testItIsTheKernelContract(): void {
		$this->assertInstanceOf(RuntimeGroupRightsInterface::class, $this->runtime());
	}

	public function testADeclarationIsStoredUnderTheAppAndReadBack(): void {
		$team = ['group' => 'behandelaars', 'match' => ['caseType' => ['$in' => ['ct-1']]]];
		$block = ['read' => ['authenticated', $team], 'update' => [$team], 'roles' => ['x' => 'y'], 'public' => true];
		$this->runtime()->declare('dossiq', 'schema', 'Case', $block);

		$this->assertArrayHasKey('runtime_group_rights_dossiq', $this->stored);
		// Reserved principals, the role map and flags are not rights; the slug is lower-cased.
		$this->assertSame(
			['schemas' => ['case' => ['read' => [$team], 'update' => [$team]]], 'registers' => []],
			$this->runtime()->forApp('dossiq')
		);
	}

	public function testADeclarationReplacesThePreviousOneForThatOwnerOnly(): void {
		$runtime = $this->runtime();
		$runtime->declare('dossiq', 'schema', 'case', ['read' => ['team-a']]);
		$runtime->declare('dossiq', 'register', 'dossiq', ['read' => ['team-a']]);
		$runtime->declare('dossiq', 'schema', 'case', ['read' => ['team-b']]);

		$this->assertSame(
			['schemas' => ['case' => ['read' => ['team-b']]], 'registers' => ['dossiq' => ['read' => ['team-a']]]],
			$runtime->forApp('dossiq')
		);
	}

	public function testAnEmptyBlockWithdrawsTheDeclaration(): void {
		$runtime = $this->runtime();
		$runtime->declare('dossiq', 'schema', 'case', ['read' => ['team-a']]);
		$runtime->declare('dossiq', 'schema', 'case', []);

		$this->assertArrayNotHasKey('runtime_group_rights_dossiq', $this->stored);
		$this->assertSame(['schemas' => [], 'registers' => []], $runtime->forApp('dossiq'));
	}

	public function testAnUnreadableStoredValueReadsAsNothingDeclared(): void {
		$this->stored['runtime_group_rights_dossiq'] = '{not json';

		$this->assertSame(['schemas' => [], 'registers' => []], $this->runtime()->forApp('dossiq'));
	}

	/**
	 * @param string $appId The app id.
	 * @param string $kind  The owner kind.
	 * @param string $slug  The slug.
	 *
	 * @return void
	 */
	#[DataProvider('unusableOwners')]
	public function testAnUnusableOwnerIsRefused(string $appId, string $kind, string $slug): void {
		$this->expectException(InvalidArgumentException::class);

		$this->runtime()->declare($appId, $kind, $slug, ['read' => ['team-a']]);
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function unusableOwners(): array {
		return [
			'no app'       => ['', 'schema', 'case'],
			'odd app id'   => ['dossiq/../x', 'schema', 'case'],
			'app id with a line ending' => ["dossiq\n", 'schema', 'case'],
			'unknown kind' => ['dossiq', 'object', 'case'],
			'no slug'      => ['dossiq', 'schema', '  '],
		];
	}
}
