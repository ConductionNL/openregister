<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: DispatchThrottle (rateAllows,
 * coalesceAllows, both open without their collaborator), PoiDraft (copies on
 * every change), MultiSchemaSearch (securedBy, withFlags), FlowDeadEndSteps::inGraph
 * (only dead-end warnings) and ValidationLookups (preferredLanguage, organisations).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MultiSchemaSearch;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\CoalesceBucket;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationCoalescer;
use OCA\OpenRegister\Notifications\Service\Notification\RateLimiter;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Service\Flow\FlowDeadEndSteps;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\PoiDraft;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle::class)]
#[CoversClass(\OCA\OpenRegister\Service\PoiDraft::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MultiSchemaSearch::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndSteps::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ValidationLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\CoalesceBucket::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleFiring::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class ThrottleDraftAndLookupServicesTest extends TestCase {

	private function firing(): RuleFiring {
		$firing = new RuleFiring(
			rule: new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule(ruleId: 'rule-1', spec: [], schema: new Schema(), subjectKey: 'subject'),
			object: new ObjectEntity(),
			context: []
		);
		$firing->rateLimit = ['perHour' => 3];
		$firing->coalesce  = ['window' => 60];
		return $firing;
	}//end firing()

	public function testThrottleWithoutCollaboratorsAllows(): void {
		$throttle = new DispatchThrottle();

		$this->assertTrue($throttle->rateAllows($this->firing(), 'anna'));
		$this->assertTrue($throttle->coalesceAllows($this->firing(), 'anna'));
	}//end testThrottleWithoutCollaboratorsAllows()

	public function testRateAllowsAsksTheLimiterWithTheRuleOverride(): void {
		$limiter = $this->createMock(RateLimiter::class);
		$limiter->expects($this->once())->method('tryConsume')
			->with('rule-1', 'anna', ['perHour' => 3])
			->willReturn(false);

		$this->assertFalse((new DispatchThrottle(rateLimiter: $limiter))->rateAllows($this->firing(), 'anna'));
	}//end testRateAllowsAsksTheLimiterWithTheRuleOverride()

	public function testCoalesceAllowsAsksForTheRecipientBucket(): void {
		$coalescer = $this->createMock(NotificationCoalescer::class);
		$coalescer->expects($this->once())->method('shouldDispatch')
			->with(
				$this->callback(static fn (CoalesceBucket $bucket): bool => $bucket->ruleId === 'rule-1' && $bucket->recipient === 'anna'),
				['window' => 60]
			)
			->willReturn(false);

		$this->assertFalse((new DispatchThrottle(coalescer: $coalescer))->coalesceAllows($this->firing(), 'anna'));
	}//end testCoalesceAllowsAsksForTheRecipientBucket()

	public function testPoiDraftCopies(): void {
		$draft   = new PoiDraft(name: 'Stadhuis');
		$located = $draft->locatedAt(52.37, 4.89);
		$noted   = $located->withNotes('gebouw', 'ingang aan de achterkant');

		$this->assertSame(0.0, $draft->lat());
		$this->assertSame(0.0, $draft->lng());
		$this->assertNull($located->category());
		$this->assertSame(52.37, $noted->lat());
		$this->assertSame(4.89, $noted->lng());
		$this->assertSame('gebouw', $noted->category());
		$this->assertSame('ingang aan de achterkant', $noted->comment());
		$this->assertNull($located->comment());
		$this->assertSame('Stadhuis', $noted->name);
	}//end testPoiDraftCopies()

	public function testMultiSchemaSearchFlags(): void {
		$search = new MultiSchemaSearch(searchQuery: [], countQuery: [], registerIds: [1], schemaIds: [2]);

		$this->assertSame(['q' => 'x', '_rbac' => true, '_multitenancy' => true], $search->withFlags(['q' => 'x']));
		$this->assertSame($search, $search->securedBy(false, true));
		$this->assertSame(['_rbac' => false, '_multitenancy' => true], $search->withFlags(['_rbac' => true]));
		$search->securedBy(true, false);
		$this->assertSame(['_rbac' => true, '_multitenancy' => false], $search->withFlags([]));
	}//end testMultiSchemaSearchFlags()

	public function testDeadEndStepsKeepsOnlyDeadEndWarnings(): void {
		$preflight = $this->createMock(FlowNodePreflight::class);
		$preflight->expects($this->once())->method('inspect')
			->with(['nodes' => [['id' => 'a']], 'edges' => []])
			->willReturn(
				[
					'warnings' => [
						['reason' => FlowNodePreflight::REASON_DEAD_END, 'step' => 'a'],
						['reason' => 'other', 'step' => 'b'],
						['reason' => FlowNodePreflight::REASON_DEAD_END],
					],
				]
			);

		$this->assertSame(['a', ''], (new FlowDeadEndSteps($preflight))->inGraph(['nodes' => [['id' => 'a']]]));
	}//end testDeadEndStepsKeepsOnlyDeadEndWarnings()

	public function testDeadEndStepsWithoutWarnings(): void {
		$preflight = $this->createStub(FlowNodePreflight::class);
		$preflight->method('inspect')->willReturn([]);

		$this->assertSame([], (new FlowDeadEndSteps($preflight))->inGraph([]));
	}//end testDeadEndStepsWithoutWarnings()

	public function testPreferredLanguage(): void {
		$mapper = $this->createStub(MagicMapperInterface::class);
		$users  = $this->createStub(IUserManager::class);

		$language = $this->createStub(LanguageService::class);
		$language->method('getPreferredLanguage')->willReturn('nl');
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($language);

		$failing = $this->createStub(ContainerInterface::class);
		$failing->method('get')->willThrowException(new RuntimeException('not registered'));

		$this->assertSame('nl', (new ValidationLookups($mapper, $users, $container))->preferredLanguage());
		$this->assertNull((new ValidationLookups($mapper, $users, $failing))->preferredLanguage());
		$this->assertNull((new ValidationLookups($mapper, $users))->preferredLanguage());
		$this->assertNull((new ValidationLookups($mapper, $users))->organisations());
	}//end testPreferredLanguage()
}//end class
