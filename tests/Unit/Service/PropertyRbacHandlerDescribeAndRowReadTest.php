<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\Permission\PropertyReadAccessInterface;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * PropertyRbacHandler answers maySummarise() and mayReadOnSomeRow() through the same AggregateVisibility,
 * so Search's TypeMapperHandler asks the handler it holds instead of building the rule check itself.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class PropertyRbacHandlerDescribeAndRowReadTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * @return array<string, array{0: list<string>, 1: string}>
	 */
	public static function questions(): array {
		return [
			'ungoverned property'               => [['staff'], 'naam'],
			'governed, caller in the group'     => [['staff'], 'bsn'],
			'governed, caller not in the group' => [['public'], 'bsn'],
			'explicit reveal, caller in group'  => [['staff'], 'geheim'],
			'explicit reveal, caller outside'   => [['public'], 'geheim'],
			'unknown property'                  => [['staff'], 'onbekend'],
		];
	}//end questions()

	#[DataProvider('questions')]
	public function testBothAnswersAreTheAggregateVisibilityOverTheSameHandler(array $groups, string $property): void {
		$handler    = $this->handlerFor(groups: $groups);
		$schema     = $this->schema();
		$visibility = RbacRuleChecks::aggregateVisibility(rbac: $handler, logger: $this->createMock(LoggerInterface::class));

		$this->assertInstanceOf(PropertyReadAccessInterface::class, $handler);
		$this->assertSame($visibility->maySummarise(schema: $schema, property: $property), $handler->maySummarise(schema: $schema, property: $property));
		$this->assertSame($visibility->mayReadOnSomeRow(schema: $schema, property: $property), $handler->mayReadOnSomeRow(schema: $schema, property: $property));
	}//end testBothAnswersAreTheAggregateVisibilityOverTheSameHandler()

	public function testAGovernedPropertyIsReadOnSomeRowOnlyByItsGroup(): void {
		$this->assertTrue($this->handlerFor(groups: ['staff'])->mayReadOnSomeRow(schema: $this->schema(), property: 'bsn'));
		$this->assertFalse($this->handlerFor(groups: ['public'])->mayReadOnSomeRow(schema: $this->schema(), property: 'bsn'));
		$this->assertTrue($this->handlerFor(groups: ['public'])->mayReadOnSomeRow(schema: $this->schema(), property: 'naam'));
	}//end testAGovernedPropertyIsReadOnSomeRowOnlyByItsGroup()

	public function testAnUngovernedPropertyMayBeDescribed(): void {
		$this->assertTrue($this->handlerFor(groups: ['public'])->maySummarise(schema: $this->schema(), property: 'naam'));
	}//end testAnUngovernedPropertyMayBeDescribed()

	private function handlerFor(array $groups): PropertyRbacHandler {
		$session      = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$user         = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$session->method('getUser')->willReturn($user);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$groupManager->method('isAdmin')->willReturn(false);

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller($session, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($session, $groupManager)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end handlerFor()

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'naam'   => ['type' => 'string'],
				'bsn'    => ['type' => 'string', 'authorization' => ['read' => [['group' => 'staff']]]],
				'geheim' => ['type' => 'string', 'authorization' => ['read' => [['group' => 'staff']], 'reveal' => 'explicit']],
			]
		);
		return $schema;
	}//end schema()
}//end class
