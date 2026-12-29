<?php

/**
 * MessageAudienceTest: the audience port hands every call to its service, unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Notifications\Service\Notification\MessageAudience;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceServiceInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolverInterface;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutAuthority;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutAuthorityInterface;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceResolution;
use OCA\OpenRegister\Notifications\Service\Notification\RateLimiterInterface;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each port method reaches exactly one service with the same arguments and
 * returns its answer. Also pins the mail opt-out port: OptOutAuthorityInterface
 * extends it and keeps today's constants.
 */
final class MessageAudienceTest extends TestCase {

	private NotificationRecipientResolverInterface&MockObject $recipients;

	private NotificationPreferenceServiceInterface&MockObject $preferences;

	private RateLimiterInterface&MockObject $rateLimiter;

	private MessageAudience $audience;

	protected function setUp(): void {
		$this->recipients = $this->createMock(NotificationRecipientResolverInterface::class);
		$this->preferences = $this->createMock(NotificationPreferenceServiceInterface::class);
		$this->rateLimiter = $this->createMock(RateLimiterInterface::class);
		$this->audience = new MessageAudience(
			recipients: $this->recipients,
			preferences: $this->preferences,
			rateLimiter: $this->rateLimiter,
		);
	}//end setUp()

	/**
	 * An instance of a value without running its constructor: only its type matters here.
	 *
	 * @template T of object
	 * @param class-string<T> $class The value class.
	 *
	 * @return T
	 */
	private function value(string $class): object {
		return (new ReflectionClass($class))->newInstanceWithoutConstructor();
	}//end value()

	public function testItIsThePort(): void {
		self::assertInstanceOf(MessageAudienceInterface::class, $this->audience);
	}//end testItIsThePort()

	public function testResolveAsksTheResolver(): void {
		$source = $this->value(RecipientSource::class);
		$spec = [['type' => 'user', 'id' => 'alice']];
		$this->recipients->expects(self::once())->method('resolve')->with($spec, self::identicalTo($source))->willReturn(['alice']);
		self::assertSame(['alice'], $this->audience->resolve(recipientsSpec: $spec, source: $source));
	}//end testResolveAsksTheResolver()

	public function testResolveFromSourceAsksTheResolver(): void {
		$source = $this->value(RecipientSource::class);
		$answer = ['uids' => ['bob'], 'unresolved' => [['kind' => 'group', 'id' => 'x', 'reason' => 'missing']]];
		$this->recipients->expects(self::once())->method('resolveFromSource')->with(['g'], self::identicalTo($source))->willReturn($answer);
		self::assertSame($answer, $this->audience->resolveFromSource(recipientsSpec: ['g'], source: $source));
	}//end testResolveFromSourceAsksTheResolver()

	public function testUserAndGroupExistAskTheResolver(): void {
		$this->recipients->expects(self::once())->method('userExists')->with('alice')->willReturn(true);
		$this->recipients->expects(self::once())->method('groupExists')->with('admins')->willReturn(false);
		self::assertTrue($this->audience->userExists(uid: 'alice'));
		self::assertFalse($this->audience->groupExists(gid: 'admins'));
	}//end testUserAndGroupExistAskTheResolver()

	public function testExtractUidsFromRelationAsksTheResolver(): void {
		$this->recipients->expects(self::once())->method('extractUidsFromRelation')->with(['a', 'b'])->willReturn(['a', 'b']);
		self::assertSame(['a', 'b'], $this->audience->extractUidsFromRelation(value: ['a', 'b']));
	}//end testExtractUidsFromRelationAsksTheResolver()

	public function testPreferencesForAsksThePreferenceService(): void {
		$resolution = $this->value(PreferenceResolution::class);
		$answer = ['enabled' => true, 'channels' => null, 'source' => 'default', 'scope' => 'rule', 'layers' => []];
		$this->preferences->expects(self::once())->method('resolve')->with(self::identicalTo($resolution))->willReturn($answer);
		self::assertSame($answer, $this->audience->preferencesFor(resolution: $resolution));
	}//end testPreferencesForAsksThePreferenceService()

	public function testTopicPreferenceForResolvesTheTopicWithTheGivenDefault(): void {
		$answer = ['enabled' => false, 'channels' => null, 'source' => 'user', 'scope' => 'flow', 'layers' => []];
		$this->preferences->expects(self::once())->method('resolve')->with(self::callback(
			static fn (PreferenceResolution $resolution): bool => $resolution->userId === 'alice'
				&& $resolution->schemaDefault === ['enabled' => true, 'channels' => ['email']]
				&& $resolution->groupIds === null
				&& $resolution->topic->schemaSlug === 'flow'
				&& $resolution->topic->notificationKey === 'send'
				&& $resolution->topic->scopes === []
		))->willReturn($answer);
		self::assertSame($answer, $this->audience->topicPreferenceFor(userId: 'alice', schemaSlug: 'flow', notificationKey: 'send', schemaDefault: ['enabled' => true, 'channels' => ['email']]));
	}//end testTopicPreferenceForResolvesTheTopicWithTheGivenDefault()

	public function testTryConsumeAsksTheRateLimiter(): void {
		$override = ['max' => 1];
		$this->rateLimiter->expects(self::once())->method('tryConsume')->with('rule-1', 'alice', $override)->willReturn(false);
		self::assertFalse($this->audience->tryConsume(ruleId: 'rule-1', recipient: 'alice', perRuleOverride: $override));
	}//end testTryConsumeAsksTheRateLimiter()

	public function testTryConsumeWithoutOverridePassesNull(): void {
		$this->rateLimiter->expects(self::once())->method('tryConsume')->with('rule-1', 'alice', null)->willReturn(true);
		self::assertTrue($this->audience->tryConsume(ruleId: 'rule-1', recipient: 'alice'));
	}//end testTryConsumeWithoutOverridePassesNull()

	public function testTheOptOutAuthorityIsTheMailOptOutPort(): void {
		self::assertTrue(is_subclass_of(OptOutAuthorityInterface::class, MailOptOutInterface::class));
		self::assertTrue(is_subclass_of(OptOutAuthority::class, MailOptOutInterface::class));
	}//end testTheOptOutAuthorityIsTheMailOptOutPort()

	public function testTheMailOptOutConstantsAreTodaysLiterals(): void {
		self::assertSame(['besluit', 'statutory', 'account', 'security', 'case-update', 'reminder', 'service', 'marketing'], MailOptOutInterface::CATEGORIES);
		self::assertSame('authority-unavailable', MailOptOutInterface::CODE_AUTHORITY_UNAVAILABLE);
		self::assertSame('service', MailOptOutInterface::DEFAULT_CATEGORY);
		self::assertSame(MailOptOutInterface::CATEGORIES, OptOutAuthorityInterface::CATEGORIES);
		self::assertSame(MailOptOutInterface::DEFAULT_CATEGORY, OptOutAuthority::DEFAULT_CATEGORY);
	}//end testTheMailOptOutConstantsAreTodaysLiterals()
}//end class
