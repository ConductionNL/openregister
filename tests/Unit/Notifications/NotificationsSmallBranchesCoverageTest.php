<?php

/**
 * Small notification branches no other test reaches: an empty group list
 * clears a timeline entry's audience, and a `created` filter whose `_types`
 * context is not a map is evaluated as if no types were known.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use PHPUnit\Framework\TestCase;

/**
 * NotificationsSmallBranchesCoverageTest.
 */
final class NotificationsSmallBranchesCoverageTest extends TestCase {

	public function testAnEmptyGroupListClearsTheAudience(): void {
		$entry = new TimelineEntry();
		$entry->setAudienceGroupList(['team-a', 'team-b']);
		$this->assertSame(',team-a,team-b,', $entry->getAudienceGroups());

		$entry->setAudienceGroupList([]);

		$this->assertNull($entry->getAudienceGroups());
	}

	public function testANonMapTypesContextIsIgnoredByTheCreatedFilter(): void {
		$matcher = new NotificationTriggerMatcher(
			'created',
			['_data' => ['channel' => 'telefoon'], '_types' => 'not-a-map']
		);

		$this->assertTrue(
			$matcher->matches(['type' => 'created', 'filter' => ['field' => 'channel', 'operator' => '==', 'value' => 'telefoon']])
		);
		$this->assertFalse(
			$matcher->matches(['type' => 'created', 'filter' => ['field' => 'channel', 'operator' => '==', 'value' => 'email']])
		);
	}
}
