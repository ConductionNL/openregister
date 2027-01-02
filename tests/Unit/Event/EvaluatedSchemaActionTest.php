<?php

/**
 * Unit tests for EvaluatedSchemaAction.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ActionEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatedEvent;
use OCA\OpenRegister\Event\EvaluatedSchemaAction;
use PHPUnit\Framework\TestCase;

/**
 * The asked schema, action and user travel unchanged into both decision events.
 */
class EvaluatedSchemaActionTest extends TestCase {
	/**
	 * The value object keeps what it was given, an anonymous user as null.
	 *
	 * @return void
	 */
	public function testItKeepsSchemaActionAndUser(): void {
		$schema = new Schema();

		$asked     = new EvaluatedSchemaAction(schema: $schema, action: 'approve', userId: 'alice');
		$anonymous = new EvaluatedSchemaAction(schema: $schema, action: 'read', userId: null);

		$this->assertSame([$schema, 'approve', 'alice'], [$asked->schema, $asked->action, $asked->userId]);
		$this->assertNull($anonymous->userId);
		$this->assertSame('read', $anonymous->action);
	}//end testItKeepsSchemaActionAndUser()

	/**
	 * The action event reports the asked user as its actor, and the custom-scope
	 * event as its user, so neither event mixes up the fields it is built from.
	 *
	 * @return void
	 */
	public function testBothEventsReadTheAskedFields(): void {
		$schema = new Schema();
		$asked  = new EvaluatedSchemaAction(schema: $schema, action: 'sendMail', userId: 'bob');

		$action = new ActionEvaluatedEvent(asked: $asked, granted: false);
		$scope  = new CustomScopeEvaluatedEvent(asked: $asked, verdict: true, fromListener: false);

		$this->assertSame([$schema, 'sendMail', 'bob'], [$action->getSchema(), $action->getAction(), $action->getActor()]);
		$this->assertSame([$schema, 'sendMail', 'bob'], [$scope->getSchema(), $scope->getAction(), $scope->getUserId()]);
		$this->assertTrue($action->isRefused());
		$this->assertSame([true, false], [$scope->getVerdict(), $scope->isFromListener()]);
	}//end testBothEventsReadTheAskedFields()
}//end class
