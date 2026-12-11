<?php

/**
 * Tail tests for ForcedChannelPolicy: a channel list spelled as something other than a list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\ForcedChannelPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A channel value that is not a list reads as no channels at all.
 */
#[CoversClass(ForcedChannelPolicy::class)]
final class ForcedChannelPolicyTailTest extends TestCase {

	/**
	 * A forced channel given as a bare string is not a forced channel, so no reason is demanded.
	 *
	 * @return void
	 */
	public function testForcedChannelsAsAStringForceNothing(): void {
		$this->assertSame([], (new ForcedChannelPolicy())->validate(['forcedChannels' => 'email']));
	}//end testForcedChannelsAsAStringForceNothing()

	/**
	 * An internal-only kind whose channels are a string has no internal channel to send on.
	 *
	 * @return void
	 */
	public function testInternalOnlyWithChannelsAsAStringHasNoInternalChannel(): void {
		$errors = (new ForcedChannelPolicy())->validate(['internalOnly' => true, 'channels' => 'nc-notification']);

		$this->assertSame(['notification-internal-only-has-no-internal-channel'], array_column($errors, 'code'));
	}//end testInternalOnlyWithChannelsAsAStringHasNoInternalChannel()
}//end class
