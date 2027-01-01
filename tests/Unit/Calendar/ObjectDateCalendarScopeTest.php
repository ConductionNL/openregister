<?php

/**
 * ObjectDateCalendarScope derives its calendar key from the scope and reads its name and colour from one label.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\DeclaredDateCalendars;
use OCA\OpenRegister\Calendar\ObjectDateCalendarLabel;
use OCA\OpenRegister\Calendar\ObjectDateCalendarListing;
use OCA\OpenRegister\Calendar\ObjectDateCalendarScope;
use OCA\OpenRegister\Calendar\ObjectDateCalendarTarget;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectDateEventsSourceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Calendar\ObjectDateCalendarScope::class)]
#[CoversClass(\OCA\OpenRegister\Calendar\ObjectDateCalendarLabel::class)]
#[CoversClass(\OCA\OpenRegister\Calendar\ObjectDateCalendarListing::class)]
#[CoversClass(\OCA\OpenRegister\Calendar\ObjectDateCalendarTarget::class)]
class ObjectDateCalendarScopeTest extends TestCase {

	/**
	 * A schema calendar and a view calendar get the keys the declared prefixes name.
	 *
	 * @return void
	 */
	public function testTheKeyFollowsTheScope(): void {
		$label  = new ObjectDateCalendarLabel(displayName: 'Bezwaren', color: '#123456');
		$schema = new ObjectDateCalendarScope(
			label: $label,
			listing: new ObjectDateCalendarListing(
				target: new ObjectDateCalendarTarget(scopeType: ObjectDateEventsSourceInterface::SCOPE_SCHEMA, scopeId: '9'),
				principalUri: 'principals/users/alice'
			)
		);
		$view   = new ObjectDateCalendarScope(
			label: $label,
			listing: new ObjectDateCalendarListing(
				target: new ObjectDateCalendarTarget(scopeType: ObjectDateEventsSourceInterface::SCOPE_VIEW, scopeId: '12'),
				principalUri: 'principals/users/bob'
			)
		);

		$this->assertSame(expected: DeclaredDateCalendars::SCHEMA_KEY_PREFIX . '9', actual: $schema->key);
		$this->assertSame(expected: DeclaredDateCalendars::VIEW_KEY_PREFIX . '12', actual: $view->key);
		$this->assertSame(expected: 'Bezwaren', actual: $schema->displayName);
		$this->assertSame(expected: '#123456', actual: $schema->color);
		$this->assertSame(expected: '9', actual: $schema->scopeId);
		$this->assertSame(expected: 'principals/users/bob', actual: $view->principalUri);
	}//end testTheKeyFollowsTheScope()
	/**
	 * The listing's target and principal reach the scope unchanged, and the target names the key.
	 *
	 * @return void
	 */
	public function testTheListingReachesTheScope(): void {
		$target  = new ObjectDateCalendarTarget(scopeType: ObjectDateEventsSourceInterface::SCOPE_VIEW, scopeId: '31');
		$listing = new ObjectDateCalendarListing(target: $target, principalUri: 'principals/users/carol');
		$scope   = new ObjectDateCalendarScope(
			label: new ObjectDateCalendarLabel(displayName: 'Termijnen', color: '#abcdef'),
			listing: $listing
		);

		$this->assertSame(expected: $target, actual: $listing->target);
		$this->assertSame(expected: ObjectDateEventsSourceInterface::SCOPE_VIEW, actual: $scope->scopeType);
		$this->assertSame(expected: '31', actual: $scope->scopeId);
		$this->assertSame(expected: 'principals/users/carol', actual: $scope->principalUri);
		$this->assertSame(expected: DeclaredDateCalendars::VIEW_KEY_PREFIX . '31', actual: $scope->key);
	}//end testTheListingReachesTheScope()
}//end class
