<?php

/**
 * Direct tests for small listener carriers whose public methods no test called.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\LifecycleInitialReference;
use OCA\OpenRegister\Listener\NotificationTrigger;
use OCA\OpenRegister\Listener\StateFieldSaveRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An initial-state reference needs both parts; a save run's slug comes from its schema; a trigger's name leads its fields.
 */
#[CoversClass(\OCA\OpenRegister\Listener\LifecycleInitialReference::class)]
#[CoversClass(\OCA\OpenRegister\Listener\StateFieldSaveRun::class)]
#[CoversClass(\OCA\OpenRegister\Listener\NotificationTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ListenerCarriersDirectTest extends TestCase {
	public function testAnInitialReferenceIsCompleteOnlyWithNameAndField(): void {
		$this->assertTrue((new LifecycleInitialReference('statusDefinition', 'initial'))->isComplete());
		$this->assertFalse((new LifecycleInitialReference('', 'initial'))->isComplete());
		$this->assertFalse((new LifecycleInitialReference('statusDefinition', ''))->isComplete());
	}

	public function testASaveRunsSlugIsItsSchemasOrEmpty(): void {
		$run = new StateFieldSaveRun();
		$this->assertSame('', $run->slug());

		$run->schema = new Schema();
		$this->assertSame('', $run->slug());

		$run->schema->setSlug('zaak');
		$this->assertSame('zaak', $run->slug());
	}

	public function testATriggersNameLeadsItsDeferredFieldsUnlessTheContextNamesOne(): void {
		$this->assertSame(['trigger' => 'assigned'], (new NotificationTrigger('assigned'))->deferredFields());
		$this->assertSame(
			['trigger' => 'assigned', 'assignee' => 'anna'],
			(new NotificationTrigger('assigned', ['assignee' => 'anna']))->deferredFields()
		);
		$this->assertSame(['trigger' => 'other'], (new NotificationTrigger('assigned', ['trigger' => 'other']))->deferredFields());
	}
}
