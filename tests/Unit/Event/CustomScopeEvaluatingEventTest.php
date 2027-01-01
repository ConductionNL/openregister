<?php

/**
 * Unit tests for CustomScopeEvaluatingEvent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\CustomScopeEvaluatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * CustomScopeEvaluatingEvent carries the asker and keeps the first verdict a listener gives.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
#[CoversClass(CustomScopeEvaluatingEvent::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
final class CustomScopeEvaluatingEventTest extends TestCase
{

    /**
     * An event for `alice` in two groups, about an object.
     *
     * @param ObjectEntity|null $object The object, or null for a collection ask.
     *
     * @return CustomScopeEvaluatingEvent
     */
    private static function event(?ObjectEntity $object=null): CustomScopeEvaluatingEvent
    {
        return new CustomScopeEvaluatingEvent(
            schema: new Schema(),
            action: 'read',
            userId: 'alice',
            userGroups: ['editors', 'staff'],
            object: $object
        );
    }//end event()

    /**
     * The groups and the object asked about come back as given.
     *
     * @return void
     */
    public function testItCarriesTheGroupsAndTheObject(): void
    {
        $object = new ObjectEntity();

        $this->assertSame(['editors', 'staff'], self::event(object: $object)->getUserGroups());
        $this->assertSame($object, self::event(object: $object)->getObject());
        $this->assertNull(self::event()->getObject());
    }//end testItCarriesTheGroupsAndTheObject()

    /**
     * Without a listener's answer there is no verdict.
     *
     * @return void
     */
    public function testNoVerdictUntilAListenerAnswers(): void
    {
        $event = self::event();

        $this->assertFalse($event->hasVerdict());
        $this->assertNull($event->getVerdict());
    }//end testNoVerdictUntilAListenerAnswers()

    /**
     * Allow and deny each set the verdict.
     *
     * @return void
     */
    public function testAllowAndDenySetTheVerdict(): void
    {
        $allowed = self::event();
        $allowed->allow();
        $denied = self::event();
        $denied->deny();

        $this->assertTrue($allowed->hasVerdict());
        $this->assertTrue($allowed->getVerdict());
        $this->assertTrue($denied->hasVerdict());
        $this->assertFalse($denied->getVerdict());
    }//end testAllowAndDenySetTheVerdict()

    /**
     * The first verdict stands: a later allow or deny does not change it.
     *
     * @return void
     */
    public function testTheFirstVerdictStands(): void
    {
        $allowedFirst = self::event();
        $allowedFirst->allow();
        $allowedFirst->deny();
        $deniedFirst = self::event();
        $deniedFirst->deny();
        $deniedFirst->allow();

        $this->assertTrue($allowedFirst->getVerdict());
        $this->assertFalse($deniedFirst->getVerdict());
    }//end testTheFirstVerdictStands()
}//end class
