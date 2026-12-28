<?php

/**
 * GroupRightsReconciler: declarations the sweep skips, a declaration naming no
 * registers, and a sweep that fails outright.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Authorization\DeclaredGroupRights;
use OCA\OpenRegister\Service\Authorization\GroupDeclarationSources;
use OCA\OpenRegister\Service\Authorization\GroupRightsReconciler;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use OCA\OpenRegister\Service\Authorization\RuntimeGroupRights;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Authorization\GroupRightsReconciler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\GroupDeclarationSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\DeclaredGroupRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\RuntimeGroupRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\RbacGroupCollector::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class GroupRightsReconcilerSweepTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	private RegisterMapperInterface&MockObject $registers;

	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The reconciler over the given app config.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return GroupRightsReconciler The reconciler.
	 */
	private function reconciler(IAppConfig $config): GroupRightsReconciler {
		$rights  = new DeclaredGroupRights(new RbacGroupCollector());
		$sources = new GroupDeclarationSources(new SchemaCatalog($this->registers, $this->schemas, $this->createMock(MagicMapperInterface::class)), $config);

		return new GroupRightsReconciler($sources, $rights, $this->createMock(IEventDispatcher::class), $this->logger, new RuntimeGroupRights($config, $rights));
	}//end reconciler()

	/**
	 * An app config over the given stored values.
	 *
	 * @param array<string, string> $stored The stored values by key.
	 *
	 * @return IAppConfig The app config.
	 */
	private function config(array $stored): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getKeys')->willReturn(array_keys($stored));
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($stored[$key] ?? $default)
		);

		return $config;
	}//end config()

	/**
	 * A key with no app id, and an app that declares no groups, are both skipped.
	 *
	 * @return void
	 */
	public function testDeclarationsWithoutAppOrGroupsAreSkipped(): void {
		$rights = (string) json_encode(['schemas' => ['publicatie' => ['read' => ['g']]], 'registers' => []]);
		$config = $this->config(
			[
				'declared_group_rights_'           => $rights,
				'declared_group_rights_nogroups'   => $rights,
				'declared_groups_nogroups'         => '[]',
				'some_other_key'                   => 'x',
			]
		);
		$this->schemas->expects($this->never())->method('findByApplicationAndSlug');
		$this->registers->expects($this->never())->method('findAll');

		$this->assertSame([], $this->reconciler($config)->reconcile());
	}//end testDeclarationsWithoutAppOrGroupsAreSkipped()

	/**
	 * A declaration naming only schemas never lists the registers.
	 *
	 * @return void
	 */
	public function testADeclarationWithoutRegistersNeverListsThem(): void {
		$config = $this->config(
			[
				'declared_group_rights_opencatalogi' => (string) json_encode(['schemas' => ['publicatie' => ['read' => ['woo']]], 'registers' => []]),
				'declared_groups_opencatalogi'       => (string) json_encode(['woo']),
			]
		);
		$this->schemas->expects($this->once())->method('findByApplicationAndSlug')->with('publicatie', 'opencatalogi')->willReturn(null);
		$this->registers->expects($this->never())->method('findAll');
		$this->logger->expects($this->never())->method('error');

		$this->assertSame([], $this->reconciler($config)->reconcile());
	}//end testADeclarationWithoutRegistersNeverListsThem()

	/**
	 * A sweep whose configuration cannot be listed is logged and changes nothing.
	 *
	 * @return void
	 */
	public function testAFailingSweepIsLoggedAndChangesNothing(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getKeys')->willThrowException(new RuntimeException('config down'));
		$this->logger->expects($this->once())->method('error')
			->with('[GroupRightsReconciler] sweep failed: config down', $this->arrayHasKey('exception'));

		$this->assertSame([], $this->reconciler($config)->reconcile());
	}//end testAFailingSweepIsLoggedAndChangesNothing()
}//end class
