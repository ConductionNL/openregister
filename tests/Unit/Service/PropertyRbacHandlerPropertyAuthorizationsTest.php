<?php

/**
 * PropertyRbacHandler::propertyAuthorizations: the authorization block of every
 * governed property, read by Core so an area above it does not ask the entity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
final class PropertyRbacHandlerPropertyAuthorizationsTest extends TestCase {

	/**
	 * A handler; the caller's identity plays no part in this read.
	 *
	 * @return PropertyRbacHandler The handler.
	 */
	private function handler(): PropertyRbacHandler {
		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), $this->createMock(StateFieldRuleResolver::class)),
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end handler()

	/**
	 * A schema with the given properties.
	 *
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	public function testOnlyGovernedPropertiesAreListedWithTheirBlock(): void {
		$schema = self::schema([
			'bsn'   => ['type' => 'string', 'authorization' => ['read' => ['privacy'], 'update' => ['privacy']]],
			'title' => ['type' => 'string'],
			'note'  => ['type' => 'string', 'authorization' => []],
			'odd'   => 'not-an-array',
		]);

		$this->assertSame(
			['bsn' => ['read' => ['privacy'], 'update' => ['privacy']]],
			$this->handler()->propertyAuthorizations(schema: $schema)
		);
	}//end testOnlyGovernedPropertiesAreListedWithTheirBlock()

	public function testASchemaWithoutPropertiesListsNothing(): void {
		$this->assertSame([], $this->handler()->propertyAuthorizations(schema: new Schema()));
	}//end testASchemaWithoutPropertiesListsNothing()

	public function testTheMapIsTheOneTheDeprecatedEntityReaderGives(): void {
		$schema = self::schema([
			'bsn'     => ['type' => 'string', 'authorization' => ['read' => ['privacy', ['group' => 'audit']]]],
			'team'    => ['type' => 'string', 'scope' => 'team'],
			'summary' => ['type' => 'string'],
		]);

		$this->assertSame(
			$schema->getPropertiesWithAuthorization(),
			$this->handler()->propertyAuthorizations(schema: $schema)
		);
		$this->assertSame(['bsn', 'team'], array_keys($this->handler()->propertyAuthorizations(schema: $schema)), 'a scope governs its property too');
	}//end testTheMapIsTheOneTheDeprecatedEntityReaderGives()
}//end class
