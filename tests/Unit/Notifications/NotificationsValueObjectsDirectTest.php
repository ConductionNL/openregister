<?php

/**
 * Direct tests for the Notifications value objects and the listener registrar, which tests only reached
 * through the services that build them.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications;

use DateTime;
use DateTimeImmutable;
use Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\AgentCreatedEvent;
use OCA\OpenRegister\Event\AgentUpdatedEvent;
use OCA\OpenRegister\Event\ConfigurationCreatedEvent;
use OCA\OpenRegister\Event\ConfigurationUpdatedEvent;
use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Notifications\BackgroundJob\TaskSweep;
use OCA\OpenRegister\Notifications\BackgroundJob\TaskSweepRun;
use OCA\OpenRegister\Notifications\Controller\Support\NoteUpdate;
use OCA\OpenRegister\Notifications\Controller\Support\ObjectNote;
use OCA\OpenRegister\Notifications\Db\HistoryListFilter;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar;
use OCA\OpenRegister\Notifications\Listener\SystemEntityNotificationListener;
use OCA\OpenRegister\Notifications\Service\Notification\BucketReading;
use OCA\OpenRegister\Notifications\Service\Notification\DeclaredNotification;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryDetail;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryRecord;
use OCA\OpenRegister\Notifications\Service\Notification\NoticeSubject;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationEvent;
use OCA\OpenRegister\Notifications\Service\Notification\TaskAdapterOptions;
use OCA\OpenRegister\Notifications\Service\Notification\TokenBucket;
use OCA\OpenRegister\Notifications\Service\Timeline\MentionRun;
use OCA\OpenRegister\Notifications\Service\Timeline\WrittenEntry;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Fifteen Notifications classes that no test constructed directly.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\BackgroundJob\TaskSweepRun::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Controller\Support\NoteUpdate::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Controller\Support\ObjectNote::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Db\HistoryListFilter::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerWiring::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\BucketReading::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredNotification::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\DeliveryDetail::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\DeliveryRecord::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NoticeSubject::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationEvent::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\TaskAdapterOptions::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Timeline\MentionRun::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\BackgroundJob\TaskSweep::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\TokenBucket::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Timeline\WrittenEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\TimelineEntry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class NotificationsValueObjectsDirectTest extends TestCase
{
    /**
     * The sweep run keeps the sweep and clock it was given, starts both counters at zero,
     * and carries an immutable copy of the clock that a later change to the mutable one does not move.
     *
     * @return void
     */
    public function testTaskSweepRunFreezesItsClock(): void
    {
        $sweep = new TaskSweep(name: 'overdue', filter: ['status' => 'open'], watched: ['dueDate'], schema: new Schema());
        $now   = new DateTime('2026-12-06T10:00:00+00:00');
        $run   = new TaskSweepRun(sweep: $sweep, now: $now);

        self::assertSame($sweep, $run->sweep);
        self::assertSame($now, $run->now);
        self::assertSame(0, $run->matched);
        self::assertSame(0, $run->dispatched);
        self::assertInstanceOf(DateTimeImmutable::class, $run->nowDt);
        self::assertSame('2026-12-06T10:00:00+00:00', $run->nowDt->format(DATE_ATOM));

        $now->modify('+1 day');
        self::assertSame('2026-12-06T10:00:00+00:00', $run->nowDt->format(DATE_ATOM));

        $run->matched    = 3;
        $run->dispatched = 2;
        self::assertSame(3, $run->matched);
        self::assertSame(2, $run->dispatched);
    }//end testTaskSweepRunFreezesItsClock()

    /**
     * The registrar hands every system-entity create and update event to the one notification listener,
     * and nothing else.
     *
     * @return void
     */
    public function testRegistrarWiresTheSixSystemEntityEvents(): void
    {
        $wired   = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->expects(self::exactly(6))->method('registerEventListener')->willReturnCallback(
            static function (string $event, string $listener) use (&$wired): void {
                $wired[$event] = $listener;
            }
        );

        NotificationsListenerRegistrar::register(context: $context);

        $events = [
            ConfigurationCreatedEvent::class,
            ConfigurationUpdatedEvent::class,
            SourceCreatedEvent::class,
            SourceUpdatedEvent::class,
            AgentCreatedEvent::class,
            AgentUpdatedEvent::class,
        ];
        self::assertSame(array_fill_keys($events, SystemEntityNotificationListener::class), $wired);
    }//end testRegistrarWiresTheSixSystemEntityEvents()

    /**
     * A delivery record carries its channel, recipient, status and detail; the detail defaults to nothing.
     *
     * @return void
     */
    public function testDeliveryRecordAndDetail(): void
    {
        $empty = new DeliveryDetail();
        self::assertNull($empty->subject);
        self::assertNull($empty->locale);
        self::assertNull($empty->errorMessage);

        $detail = new DeliveryDetail(subject: 'Zaak aangemaakt', locale: 'nl', errorMessage: 'SMTP 550');
        $record = new DeliveryRecord(channel: 'email', recipient: 'alice', status: 'failed', detail: $detail);

        self::assertSame('email', $record->channel);
        self::assertSame('alice', $record->recipient);
        self::assertSame('failed', $record->status);
        self::assertSame($detail, $record->detail);
        self::assertSame('Zaak aangemaakt', $detail->subject);
        self::assertSame('nl', $detail->locale);
        self::assertSame('SMTP 550', $detail->errorMessage);
    }//end testDeliveryRecordAndDetail()

    /**
     * A declared notification and a notification event keep what they were built from; the event's
     * context defaults to empty.
     *
     * @return void
     */
    public function testDeclaredNotificationAndEvent(): void
    {
        $spec     = ['trigger' => 'created', 'recipients' => ['group:handlers']];
        $declared = new DeclaredNotification(schemaSlug: 'zaak', key: 'new-case', spec: $spec);
        self::assertSame('zaak', $declared->schemaSlug);
        self::assertSame('new-case', $declared->key);
        self::assertSame($spec, $declared->spec);

        $object = new ObjectEntity();
        $bare   = new NotificationEvent(object: $object, trigger: 'created');
        self::assertSame($object, $bare->object);
        self::assertSame('created', $bare->trigger);
        self::assertSame([], $bare->context);

        $withContext = new NotificationEvent(object: $object, trigger: 'updated', context: ['old' => ['status' => 'open']]);
        self::assertSame(['old' => ['status' => 'open']], $withContext->context);
    }//end testDeclaredNotificationAndEvent()

    /**
     * A bucket reading keeps its bucket, the fractional token count and its label.
     *
     * @return void
     */
    public function testBucketReading(): void
    {
        $bucket  = new TokenBucket(key: 'rate:alice', size: 10, refillSeconds: 6, now: 1796596322);
        $reading = new BucketReading(bucket: $bucket, tokens: 2.5, label: 'per-user');

        self::assertSame($bucket, $reading->bucket);
        self::assertSame(2.5, $reading->tokens);
        self::assertSame('per-user', $reading->label);
    }//end testBucketReading()

    /**
     * A notice subject may lack a subject id; the task adapter options default to empty arrays.
     *
     * @return void
     */
    public function testNoticeSubjectAndTaskAdapterOptions(): void
    {
        $subject = new NoticeSubject(objectUuid: 'u-1', subjectId: null);
        self::assertSame('u-1', $subject->objectUuid);
        self::assertNull($subject->subjectId);
        self::assertSame('s-9', (new NoticeSubject(objectUuid: 'u-1', subjectId: 's-9'))->subjectId);

        $defaults = new TaskAdapterOptions();
        self::assertSame([], $defaults->row);
        self::assertSame([], $defaults->extra);

        $options = new TaskAdapterOptions(row: ['id' => 4], extra: ['calendar' => 'tasks']);
        self::assertSame(['id' => 4], $options->row);
        self::assertSame(['calendar' => 'tasks'], $options->extra);
    }//end testNoticeSubjectAndTaskAdapterOptions()

    /**
     * A history filter keeps its filters and the moment it reads as of.
     *
     * @return void
     */
    public function testHistoryListFilter(): void
    {
        $asOf   = new DateTime('2026-12-01T00:00:00+00:00');
        $filter = new HistoryListFilter(filters: ['channel' => 'email'], asOf: $asOf);

        self::assertSame(['channel' => 'email'], $filter->filters);
        self::assertSame($asOf, $filter->asOf);
    }//end testHistoryListFilter()

    /**
     * A note update names its target note and the new and previous values, any of which may be absent.
     *
     * @return void
     */
    public function testObjectNoteAndNoteUpdate(): void
    {
        $object = new ObjectEntity();
        $target = new ObjectNote(object: $object, noteId: 42);
        self::assertSame($object, $target->object);
        self::assertSame(42, $target->noteId);

        $update = new NoteUpdate(target: $target, message: 'Bijgewerkt', visibility: 'internal', previous: 'Eerste versie');
        self::assertSame($target, $update->target);
        self::assertSame('Bijgewerkt', $update->message);
        self::assertSame('internal', $update->visibility);
        self::assertSame('Eerste versie', $update->previous);

        $visibilityOnly = new NoteUpdate(target: $target, message: null, visibility: 'public', previous: null);
        self::assertNull($visibilityOnly->message);
        self::assertNull($visibilityOnly->previous);
    }//end testObjectNoteAndNoteUpdate()

    /**
     * A mention run keeps the written entry and the register, schema and author, each of which may be absent.
     *
     * @return void
     */
    public function testMentionRun(): void
    {
        $written = new WrittenEntry(object: new ObjectEntity(), entry: new TimelineEntry(), message: 'Hoi @bob');
        $run     = new MentionRun(written: $written, register: 'zaken', schema: 'zaak', author: 'alice');

        self::assertSame($written, $run->written);
        self::assertSame('zaken', $run->register);
        self::assertSame('zaak', $run->schema);
        self::assertSame('alice', $run->author);

        $anonymous = new MentionRun(written: $written, register: null, schema: null, author: null);
        self::assertNull($anonymous->register);
        self::assertNull($anonymous->schema);
        self::assertNull($anonymous->author);
    }//end testMentionRun()

    /**
     * The value objects are read-only once built, so a service cannot change one another service holds.
     *
     * @return void
     */
    public function testValueObjectsRefuseAWrite(): void
    {
        $record = new DeliveryRecord(channel: 'email', recipient: 'alice', status: 'sent', detail: new DeliveryDetail());

        $this->expectException(Error::class);
        $this->expectExceptionMessageMatches('/readonly/');
        $record->status = 'failed';
    }//end testValueObjectsRefuseAWrite()
}//end class
