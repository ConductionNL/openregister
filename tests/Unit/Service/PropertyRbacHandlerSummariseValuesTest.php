<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The property access port answers "may a grouping over this property be shown" as the
 * AggregateVisibility built over the same handler does.
 */
#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacRuleChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
final class PropertyRbacHandlerSummariseValuesTest extends TestCase {
	use BuildsStateFieldRuleResolver;

	/**
	 * The caller's groups and the property asked about.
	 *
	 * @return array<string, array{0: list<string>, 1: string|null}>
	 */
	public static function questions(): array {
		return [
			'ungoverned property'                 => [['staff'], 'naam'],
			'governed, caller in the group'       => [['staff'], 'bsn'],
			'governed, caller not in the group'   => [['public'], 'bsn'],
			'explicit reveal, caller in group'    => [['staff'], 'geheim'],
			'unknown property'                    => [['staff'], 'onbekend'],
			'metadata field (no schema)'          => [['staff'], null],
		];
	}

	#[DataProvider('questions')]
	public function testTheAnswerIsTheAggregateVisibilityOverTheSameHandler(array $groups, ?string $property): void {
		$handler = $this->handlerFor(groups: $groups);
		$schema  = $property === null ? null : $this->schema();
		$name    = $property ?? '@self.created';

		$expected = RbacRuleChecks::aggregateVisibility(rbac: $handler, logger: $this->createMock(LoggerInterface::class))->maySummariseValues(schema: $schema, property: $name);

		$this->assertInstanceOf(PropertyAccessInterface::class, $handler);
		$this->assertSame($expected, $handler->maySummariseValues(schema: $schema, property: $name));
	}

	public function testAGovernedPropertyOutsideTheCallersGroupIsRefused(): void {
		$this->assertFalse($this->handlerFor(groups: ['public'])->maySummariseValues(schema: $this->schema(), property: 'bsn'));
		$this->assertTrue($this->handlerFor(groups: ['staff'])->maySummariseValues(schema: $this->schema(), property: 'bsn'));
	}

	private function handlerFor(array $groups): PropertyRbacHandler {
		$session = $this->createMock(IUserSession::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$session->method('getUser')->willReturn($user);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$groupManager->method('isAdmin')->willReturn(false);

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller($session, $groupManager),
			rules: new PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($session, $groupManager)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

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
	}
}
