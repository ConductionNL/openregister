<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The object access port reads a schema's hierarchy with the same reader access inheritance uses.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PermissionHandlerHierarchyParentTest extends TestCase {

	/**
	 * Schema configurations and the parent property they declare.
	 *
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function configurations(): array {
		return [
			'no configuration'       => [null],
			'no hierarchy'           => [['other' => true]],
			'hierarchy not a block'  => [[Schema::HIERARCHY_ANNOTATION => 'parent']],
			'parent'                 => [[Schema::HIERARCHY_ANNOTATION => ['parent' => 'ouder']]],
			'older parentField'      => [[Schema::HIERARCHY_ANNOTATION => ['parentField' => 'ouder']]],
			'parent wins'            => [[Schema::HIERARCHY_ANNOTATION => ['parent' => 'boven', 'parentField' => 'ouder']]],
			'blank parent'           => [[Schema::HIERARCHY_ANNOTATION => ['parent' => '  ']]],
		];
	}

	#[DataProvider('configurations')]
	public function testTheHierarchyParentIsTheStaticReadersAnswer(?array $configuration): void {
		$schema = new Schema();
		$schema->setConfiguration($configuration);

		$this->assertSame(AccessDeclarationValidators::hierarchyParentOf(schema: $schema), $this->access()->hierarchyParentOf(schema: $schema));
	}

	public function testTheAnnotationIsTheSchemaConstant(): void {
		$this->assertSame(Schema::HIERARCHY_ANNOTATION, AccessDeclarationValidators::HIERARCHY_ANNOTATION);
	}

	private function access(): ObjectAccessInterface {
		return PermissionHandlerFactory::create(
			$this->createMock(IUserSession::class),
			$this->createMock(IUserManager::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(SchemaMapperInterface::class),
			$this->createMock(MagicMapperInterface::class),
			$this->createMock(ConditionMatcher::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(ContainerInterface::class)
		);
	}
}
