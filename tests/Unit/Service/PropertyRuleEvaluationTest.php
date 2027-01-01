<?php

/**
 * Unit tests for PropertyRuleEvaluation: whether a property's rules for one action admit the current user.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\PropertyRuleEvaluation;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\PropertyRuleEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
final class PropertyRuleEvaluationTest extends TestCase {

	/** @var ConditionMatcher&MockObject */
	private ConditionMatcher $matcher;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->matcher = $this->getMockBuilder(ConditionMatcher::class)->disableOriginalConstructor()->getMock();
		$this->logger  = $this->createMock(LoggerInterface::class);
	}

	/**
	 * The evaluation for a session user in the given groups.
	 *
	 * @param array<int, string> $groups The user's groups; null signs nobody in.
	 *
	 * @return PropertyRuleEvaluation The class under test.
	 */
	private function evaluation(?array $groups): PropertyRuleEvaluation {
		$session = $this->createMock(IUserSession::class);
		$manager = $this->createMock(IGroupManager::class);
		if ($groups !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('alice');
			$session->method('getUser')->willReturn($user);
			$manager->method('getUserGroupIds')->willReturn($groups);
			$manager->method('isAdmin')->willReturn(in_array('admin', $groups, true));
		}

		return new PropertyRuleEvaluation(
			new PropertyRbacCaller(userSession: $session, groupManager: $manager),
			new PropertyRbacRules(conditionMatcher: $this->matcher, stateFieldRules: $this->createMock(FieldRulesSourceInterface::class)),
			$this->logger
		);
	}

	public function testNoRulesIsNoOpinionAndGrants(): void {
		$this->assertTrue($this->evaluation(null)->grants([], new PropertyAccessRequest(object: [])));
	}

	public function testAGroupRuleGrantsOnlyItsMembers(): void {
		$this->assertTrue($this->evaluation(['editors'])->grants(['editors'], new PropertyAccessRequest(object: [])));
		$this->assertFalse($this->evaluation(['readers'])->grants(['editors'], new PropertyAccessRequest(object: [])));
		$this->assertTrue($this->evaluation(null)->grants(['public'], new PropertyAccessRequest(object: [])));
	}

	public function testAConditionalRuleAlsoNeedsTheObjectToMatch(): void {
		$this->matcher->method('objectMatchesConditions')->willReturnCallback(
			static fn (array $object, mixed $match): bool => ($object['status'] ?? null) === $match['status']
		);
		$rule = [['group' => 'editors', 'match' => ['status' => 'open']]];

		$this->assertTrue($this->evaluation(['editors'])->grants($rule, new PropertyAccessRequest(object: ['status' => 'open'])));
		$this->assertFalse($this->evaluation(['editors'])->grants($rule, new PropertyAccessRequest(object: ['status' => 'closed'])));
		$this->assertFalse($this->evaluation(['readers'])->grants($rule, new PropertyAccessRequest(object: ['status' => 'open'])));
	}

	public function testOnCreateAMatchLeftEmptyWithoutItsOrganisationGrants(): void {
		$this->matcher->method('filterOrganisationMatchForCreate')->willReturn([]);
		$this->matcher->expects($this->never())->method('objectMatchesConditions');
		$rule = [['group' => 'editors', 'match' => ['_organisation' => '$organisation']]];

		$this->assertTrue($this->evaluation(['editors'])->grants($rule, new PropertyAccessRequest(object: [], isCreate: true)));
	}

	public function testARuleOfAnUnknownShapeIsLoggedAndGrantsNothing(): void {
		$this->logger->expects($this->once())->method('warning');

		$this->assertFalse($this->evaluation(['editors'])->grants([42], new PropertyAccessRequest(object: [])));
	}

	public function testTheRequestCarriesTheSessionUserAndGroups(): void {
		$request = $this->evaluation(['editors'])->forCurrentUser(new PropertyAccessRequest(object: []));

		$this->assertTrue($request->qualifiesFor(group: 'editors'));
		$this->assertTrue($request->qualifiesFor(group: 'authenticated'));
		$this->assertFalse($request->isAdmin());
	}
}//end class
