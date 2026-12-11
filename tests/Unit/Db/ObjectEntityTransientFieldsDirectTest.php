<?php

/**
 * Direct tests for ObjectEntity's request-scoped (transient) accessors no test called.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;

/**
 * Each transient setter lands in the rendered @self block under its key, and stays out of it while unset.
 */
class ObjectEntityTransientFieldsDirectTest extends TestCase
{
    /**
     * Rendered and reader fields appear under their render keys.
     *
     * @return void
     */
    public function testTransientSettersRenderUnderTheirKeys(): void
    {
        $object = new ObjectEntity();
        $object->setTranslationCompleteness(['en' => 0.5]);
        $object->setRetentionClocks(['archive' => '2030-01-01']);
        $object->setRegistryState(['state' => 'published']);
        $object->setFieldRules(['title' => ['readOnly' => true]]);
        $object->setIdentityKey('Z-2026-1');
        $object->setConfidentiality(['level' => 'internal']);
        $object->setMatchedFile('besluit.pdf');
        $object->setMatchedFileId(42);
        $object->setMatchedMember('docs/besluit.pdf');
        $object->setWatcherCount(3);
        $object->setUnread(true);
        $object->setViewedAt('2026-12-06T09:00:00+00:00');
        $object->setChildCount(2);
        $object->setParentHidden(true);
        $object->setCan(['update' => true]);
        $object->setUnreadCounts(['notes' => 2]);

        $self = $object->getObjectArray();

        self::assertSame(['en' => 0.5], $self['translationCompleteness']);
        self::assertSame(['archive' => '2030-01-01'], $self['_clocks']);
        self::assertSame(['state' => 'published'], $self['registry']);
        self::assertSame(['title' => ['readOnly' => true]], $self['fieldRules']);
        self::assertSame('Z-2026-1', $self['key']);
        self::assertSame(['level' => 'internal'], $self['confidentiality']);
        self::assertSame('besluit.pdf', $self['matchedFile']);
        self::assertSame(42, $self['matchedFileId']);
        self::assertSame('docs/besluit.pdf', $self['matchedMember']);
        self::assertSame(3, $self['watcherCount']);
        self::assertTrue($self['unread']);
        self::assertSame('2026-12-06T09:00:00+00:00', $self['viewedAt']);
        self::assertSame(2, $self['childCount']);
        self::assertTrue($self['parentHidden']);
        self::assertSame(['update' => true], $self['can']);
        self::assertSame(['notes' => 2], $self['unreadCounts']);
    }//end testTransientSettersRenderUnderTheirKeys()

    /**
     * Unset transient fields and an empty badge map are left out of the rendered block.
     *
     * @return void
     */
    public function testUnsetTransientFieldsAreLeftOut(): void
    {
        $object = new ObjectEntity();
        $object->setUnreadCounts([]);
        $self = $object->getObjectArray();

        foreach (['translationCompleteness', '_clocks', 'registry', 'fieldRules', 'key', 'confidentiality', 'matchedFile',
            'matchedFileId', 'matchedMember', 'watching', 'watcherCount', 'unread', 'watchNotify', 'favourite', 'viewedAt',
            'childCount', 'parentHidden', 'can', 'unreadCounts'] as $key) {
            self::assertArrayNotHasKey($key, $self, $key);
        }
    }//end testUnsetTransientFieldsAreLeftOut()

    /**
     * A follower carries its notify choice; someone who does not follow carries none, even when one is passed.
     *
     * @return void
     */
    public function testSetWatchingKeepsNotifyOnlyForFollowers(): void
    {
        $object = new ObjectEntity();
        $object->setWatching(true, false);
        $self = $object->getObjectArray();
        self::assertTrue($self['watching']);
        self::assertTrue($self['favourite']);
        self::assertFalse($self['watchNotify']);

        $object->setWatching(false, true);
        $self = $object->getObjectArray();
        self::assertFalse($self['watching']);
        self::assertArrayNotHasKey('watchNotify', $self);

        $object->setWatching(true);
        self::assertArrayNotHasKey('watchNotify', $object->getObjectArray());
    }//end testSetWatchingKeepsNotifyOnlyForFollowers()

    /**
     * The getters hand back what was set.
     *
     * @return void
     */
    public function testGettersRoundTrip(): void
    {
        $object = new ObjectEntity();
        self::assertNull($object->getImportJobId());
        self::assertNull($object->getRetentionClocks());
        self::assertNull($object->getFieldRules());
        self::assertNull($object->getCan());

        $object->setImportJobId('job-7');
        $object->setRetentionClocks(['a' => 1]);
        $object->setFieldRules(['b' => 2]);
        $object->setCan(['delete' => false]);

        self::assertSame('job-7', $object->getImportJobId());
        self::assertSame(['a' => 1], $object->getRetentionClocks());
        self::assertSame(['b' => 2], $object->getFieldRules());
        self::assertSame(['delete' => false], $object->getCan());
    }//end testGettersRoundTrip()

    /**
     * hydrateObject takes metadata from @self and the rest as the object's data.
     *
     * @return void
     */
    public function testHydrateObjectSplitsSelfFromData(): void
    {
        $object = (new ObjectEntity())->hydrateObject(['@self' => ['uuid' => 'u-1', 'owner' => 'sanne'], 'title' => 'Melding']);

        self::assertSame('u-1', $object->getUuid());
        self::assertSame('sanne', $object->getOwner());
        self::assertSame('Melding', $object->getObject()['title']);
        self::assertArrayNotHasKey('@self', $object->getObject());
    }//end testHydrateObjectSplitsSelfFromData()
}//end class
