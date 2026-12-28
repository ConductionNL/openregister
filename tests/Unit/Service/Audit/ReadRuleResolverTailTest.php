<?php

/**
 * Tail tests for ReadRuleResolver: an object that is not an ObjectEntity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Audit\ReadRuleCaller;
use OCA\OpenRegister\Service\Audit\ReadRuleCallers;
use OCA\OpenRegister\Service\Audit\ReadRuleResolver;
use OCA\OpenRegister\Service\Audit\ReadRuleSchemaBlocks;
use OCA\OpenRegister\Service\Audit\ReadRuleRequests;
use OCA\OpenRegister\Service\Audit\ReadRuleBlock;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A `match` clause reads the plain object data of an object that has no match envelope.
 *
 * @covers \OCA\OpenRegister\Service\Audit\ReadRuleResolver
 * @covers \OCA\OpenRegister\Service\Audit\ReadRuleRequests
 * @uses \OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch
 * @uses \OCA\OpenRegister\Service\Audit\ReadRuleCaller
 * @uses \OCA\OpenRegister\Service\Audit\RuleDigest
 * @uses \OCA\OpenRegister\Service\ConditionMatcher
 * @uses \OCA\OpenRegister\Service\ConditionUserResolvers
 * @uses \OCA\OpenRegister\Service\Object\GroupRuleEntries
 * @uses \OCA\OpenRegister\Service\Object\GroupRuleRequest
 * @uses \OCA\OpenRegister\Service\OperatorEvaluator
 * @uses \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Service\Rbac\NestedMatchPath
 * @uses \OCA\OpenRegister\Service\Rbac\RecordMetadataConditions
 * @uses \OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions
 * @uses \OCA\OpenRegister\Service\Audit\ReadRuleCallers
 * @uses \OCA\OpenRegister\Service\Audit\ReadRuleBlock
 * @uses \OCA\OpenRegister\Service\Audit\ReadRuleSchemaBlocks
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class ReadRuleResolverTailTest extends TestCase {

	/**
	 * The handler rule admits the handler on an interface-only object.
	 *
	 * @return void
	 */
	public function testAMatchClauseReadsAnInterfaceObjectsData(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$resolver = new ReadRuleResolver(
			blocks: new ReadRuleSchemaBlocks(schemas: $this->createMock(SchemaMapperInterface::class), logger: new NullLogger()),
			callers: new ReadRuleCallers(userSession: $session, groupManager: $this->createMock(IGroupManager::class)),
			conditionMatcher: new ConditionMatcher(
				new ConditionUserResolvers($session),
				$this->createMock(ContainerInterface::class),
				new OperatorEvaluator(logger: new NullLogger()),
				new NullLogger()
			)
		);
		$rule = ['group' => 'behandelaars', 'match' => ['behandelaar' => '$userId']];
		$object = $this->createMock(ObjectEntityInterface::class);
		$object->method('getObject')->willReturn(['behandelaar' => 'jan']);
		$object->method('getOwner')->willReturn('creator');
		$object->method('getOrganisation')->willReturn(null);

		$match = $resolver->matchFor(
			new ReadRuleBlock(authorization: ['read' => [$rule]], version: '1.0.0'),
			new ReadRuleRequests(caller: new ReadRuleCaller(userId: 'jan', groups: ['behandelaars'], administrator: false), object: $object)
		);

		$this->assertNotNull($match);
		$this->assertSame($rule, $match->rule);
	}//end testAMatchClauseReadsAnInterfaceObjectsData()
}//end class
