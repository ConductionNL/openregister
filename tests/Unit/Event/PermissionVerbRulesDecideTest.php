<?php

/**
 * A verb declared with `rulesDecide` carries the flag into the catalogue; one without looks as before.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\PermissionsDeclaringEvent;
use OCA\OpenRegister\Event\PermissionVerb;
use PHPUnit\Framework\TestCase;

/**
 * The rulesDecide flag on a declaration.
 */
class PermissionVerbRulesDecideTest extends TestCase {

	/**
	 * Set when asked for, absent otherwise.
	 *
	 * @return void
	 */
	public function testTheFlagIsKeptOnlyWhenSet(): void {
		$event = new PermissionsDeclaringEvent();
		$event->addVerb(declaration: new PermissionVerb(verb: 'handle', app: 'dossiq', description: 'Act on a case.', rulesDecide: true));
		$event->declareVerb(verb: 'sign', app: 'zaken-app', description: 'Sign it.');

		$declared = $event->getDeclared();

		$this->assertTrue($declared['handle']['rulesDecide']);
		$this->assertArrayNotHasKey('rulesDecide', $declared['sign']);
	}//end testTheFlagIsKeptOnlyWhenSet()
}//end class
