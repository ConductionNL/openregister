<?php

/**
 * The Processes setting keys on the port equal today's literals, and the classes that carried them define theirs as the port's.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\Processes\ProcessSettingKeysInterface;
use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenServiceInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicy;
use OCA\OpenRegister\Service\Party\PartySearchService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class ProcessSettingKeysTest extends TestCase {

	/**
	 * Every constant equals the literal the Processes classes carried before the port.
	 *
	 * @return void
	 */
	public function testEveryKeyEqualsTodaysLiteral(): void {
		$this->assertSame('party_query_cap', ProcessSettingKeysInterface::PARTY_SEARCH_CAP_KEY);
		$this->assertSame(50, ProcessSettingKeysInterface::PARTY_SEARCH_DEFAULT_CAP);
		$this->assertSame('anonymisationReview', ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY);
		$this->assertSame('x-openregister-review', ProcessSettingKeysInterface::REVIEW_POLICY_ANNOTATION);
		$this->assertSame('calendar_feed_token_ttl_seconds', ProcessSettingKeysInterface::FEED_TOKEN_TTL_KEY);
		$this->assertSame(31536000, ProcessSettingKeysInterface::FEED_TOKEN_TTL_SECONDS);
	}//end testEveryKeyEqualsTodaysLiteral()

	/**
	 * The classes keep their own constant names, now defined as the port's.
	 *
	 * @return void
	 */
	public function testTheClassesKeepTheirConstantsAsThePorts(): void {
		$this->assertSame(ProcessSettingKeysInterface::PARTY_SEARCH_CAP_KEY, PartySearchService::CAP_KEY);
		$this->assertSame(ProcessSettingKeysInterface::PARTY_SEARCH_DEFAULT_CAP, PartySearchService::DEFAULT_CAP);
		$this->assertSame(ProcessSettingKeysInterface::REVIEW_POLICY_SETTINGS_KEY, ReviewPolicy::SETTINGS_KEY);
		$this->assertSame(ProcessSettingKeysInterface::REVIEW_POLICY_ANNOTATION, ReviewPolicy::ANNOTATION);
		$this->assertSame(ProcessSettingKeysInterface::FEED_TOKEN_TTL_KEY, CalendarFeedTokenServiceInterface::DEFAULT_TTL_KEY);
		$this->assertSame(ProcessSettingKeysInterface::FEED_TOKEN_TTL_SECONDS, CalendarFeedTokenServiceInterface::DEFAULT_TTL_SECONDS);
	}//end testTheClassesKeepTheirConstantsAsThePorts()
}//end class
