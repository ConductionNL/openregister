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
use OCA\OpenRegister\Calendar\ObjectDateCalendarScope;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectDateEventsSourceInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Calendar\ObjectDateCalendarScope
 * @covers \OCA\OpenRegister\Calendar\ObjectDateCalendarLabel
 */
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
			scopeType: ObjectDateEventsSourceInterface::SCOPE_SCHEMA,
			scopeId: '9',
			principalUri: 'principals/users/alice'
		);
		$view   = new ObjectDateCalendarScope(
			label: $label,
			scopeType: ObjectDateEventsSourceInterface::SCOPE_VIEW,
			scopeId: '12',
			principalUri: 'principals/users/bob'
		);

		$this->assertSame(expected: DeclaredDateCalendars::SCHEMA_KEY_PREFIX . '9', actual: $schema->key);
		$this->assertSame(expected: DeclaredDateCalendars::VIEW_KEY_PREFIX . '12', actual: $view->key);
		$this->assertSame(expected: 'Bezwaren', actual: $schema->displayName);
		$this->assertSame(expected: '#123456', actual: $schema->color);
		$this->assertSame(expected: '9', actual: $schema->scopeId);
		$this->assertSame(expected: 'principals/users/bob', actual: $view->principalUri);
	}//end testTheKeyFollowsTheScope()
}//end class
