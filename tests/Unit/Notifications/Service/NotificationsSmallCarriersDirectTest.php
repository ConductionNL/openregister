<?php

/**
 * Direct tests for small Notifications carriers whose public methods no test called.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\BusinessCalendarInterface;
use OCA\OpenRegister\Kernel\Contracts\BusinessTimeInterface;
use OCA\OpenRegister\Notifications\Service\ActivityEntry;
use OCA\OpenRegister\Notifications\Service\ActivitySubject;
use OCA\OpenRegister\Notifications\Service\Notification\AppRouteBase;
use OCA\OpenRegister\Notifications\Service\Notification\LinkableUrl;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceTopic;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;
use OCA\OpenRegister\Notifications\Service\PresenceBeat;
use OCA\OpenRegister\Notifications\Service\Timeline\NoteProjection;
use OCP\Activity\IEvent;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * PresenceBeat, AppRouteBase, LinkableUrl, PreferenceTopic, NoteProjection, ActivityEntry and ReminderPlan::moment.
 */
class NotificationsSmallCarriersDirectTest extends TestCase
{
    /**
     * Trimming keeps the moment and trims both identifiers.
     *
     * @return void
     */
    public function testPresenceBeatTrimmedTrimsIdsAndKeepsMoment(): void
    {
        $now  = new DateTimeImmutable('2026-12-06T10:00:00Z');
        $beat = (new PresenceBeat(userId: "  sanne \n", objectUuid: ' abc-1 ', now: $now))->trimmed();

        self::assertSame('sanne', $beat->userId);
        self::assertSame('abc-1', $beat->objectUuid);
        self::assertSame($now, $beat->now);
    }//end testPresenceBeatTrimmedTrimsIdsAndKeepsMoment()

    /**
     * Without a URL generator the base is the relative app path.
     *
     * @return void
     */
    public function testAppRouteBaseWithoutGeneratorIsRelativePath(): void
    {
        self::assertSame('/index.php/apps/dossiq/', (new AppRouteBase())->forApp('dossiq'));
    }//end testAppRouteBaseWithoutGeneratorIsRelativePath()

    /**
     * The app's dashboard page route is used when it resolves.
     *
     * @return void
     */
    public function testAppRouteBaseUsesDashboardRoute(): void
    {
        $urls = $this->createMock(IURLGenerator::class);
        $urls->expects(self::once())->method('linkToRouteAbsolute')->with('dossiq.dashboard.page')
            ->willReturn('https://nc.test/apps/dossiq/');
        $urls->expects(self::never())->method('getAbsoluteURL');

        self::assertSame('https://nc.test/apps/dossiq/', (new AppRouteBase(urlGenerator: $urls))->forApp('dossiq'));
    }//end testAppRouteBaseUsesDashboardRoute()

    /**
     * A route that does not exist falls back to the absolute app path.
     *
     * @return void
     */
    public function testAppRouteBaseFallsBackToAbsoluteAppPath(): void
    {
        $urls = $this->createMock(IURLGenerator::class);
        $urls->method('linkToRouteAbsolute')->willThrowException(new \RuntimeException('no route'));
        $urls->expects(self::once())->method('getAbsoluteURL')->with('/index.php/apps/pipelinq/')
            ->willReturn('https://nc.test/index.php/apps/pipelinq/');

        self::assertSame('https://nc.test/index.php/apps/pipelinq/', (new AppRouteBase(urlGenerator: $urls))->forApp('pipelinq'));
    }//end testAppRouteBaseFallsBackToAbsoluteAppPath()

    /**
     * Only valid http, https and mailto URLs are linkable.
     *
     * @return void
     */
    public function testLinkableUrlAcceptsOnlyKnownSchemes(): void
    {
        $url = new LinkableUrl();

        self::assertTrue($url->accepts('https://example.test/a'));
        self::assertTrue($url->accepts('http://example.test/'));
        self::assertTrue($url->accepts('mailto:info@example.test'));
        self::assertTrue($url->accepts('HTTPS://example.test/'));
        self::assertFalse($url->accepts('javascript:alert(1)'));
        self::assertFalse($url->accepts('ftp://example.test/file'));
        self::assertFalse($url->accepts('/relative/path'));
        self::assertFalse($url->accepts(''));
    }//end testLinkableUrlAcceptsOnlyKnownSchemes()

    /**
     * orNull returns the href itself or null.
     *
     * @return void
     */
    public function testLinkableUrlOrNull(): void
    {
        $url = new LinkableUrl();

        self::assertSame('https://example.test/a', $url->orNull('https://example.test/a'));
        self::assertNull($url->orNull('javascript:alert(1)'));
    }//end testLinkableUrlOrNull()

    /**
     * The lookup carries every topic field and the allowed channels.
     *
     * @return void
     */
    public function testPreferenceTopicLookupCarriesFields(): void
    {
        $topic  = new PreferenceTopic(schemaSlug: 'case', notificationKey: 'assigned', scopes: ['register' => 'zaken']);
        $lookup = $topic->lookup(['email']);

        self::assertSame('case', $lookup->schemaSlug);
        self::assertSame('assigned', $lookup->notificationKey);
        self::assertSame(['register' => 'zaken'], $lookup->scopes);
        self::assertSame(['email'], $lookup->allowedChannels);
        self::assertNull($topic->lookup(null)->allowedChannels);
    }//end testPreferenceTopicLookupCarriesFields()

    /**
     * The label is the note id, '?' without one; labels name register and schema.
     *
     * @return void
     */
    public function testNoteProjectionLabelAndLabels(): void
    {
        $note = new NoteProjection(note: ['id' => 42, 'message' => 'Hallo'], register: 'zaken', schema: 'zaak');

        self::assertSame('42', $note->label());
        self::assertSame(['register' => 'zaken', 'schema' => 'zaak'], $note->labels());
        self::assertSame('?', (new NoteProjection(note: []))->label());
        self::assertSame(['register' => null, 'schema' => null], (new NoteProjection(note: []))->labels());
    }//end testNoteProjectionLabelAndLabels()

    /**
     * Filling an activity event sets app, type, author, subject, object and the link.
     *
     * @return void
     */
    public function testActivityEntryFillSetsEveryField(): void
    {
        $event = $this->createMock(IEvent::class);
        $event->expects(self::once())->method('setApp')->with('openregister')->willReturnSelf();
        $event->expects(self::once())->method('setType')->with('openregister_objects')->willReturnSelf();
        $event->expects(self::once())->method('setAuthor')->with('sanne')->willReturnSelf();
        $event->expects(self::once())->method('setTimestamp')->willReturnSelf();
        $event->expects(self::once())->method('setSubject')->with('object_created', ['a' => 'b'])->willReturnSelf();
        $event->expects(self::once())->method('setObject')->with('object', 7, 'Melding')->willReturnSelf();
        $event->expects(self::once())->method('setLink')->with('https://nc.test/x')->willReturnSelf();

        $entry = new ActivityEntry(
            about: new ActivitySubject(kind: 'object', id: '7', title: 'Melding', owner: null),
            action: 'created',
            parameters: ['a' => 'b'],
            link: 'https://nc.test/x'
        );

        self::assertSame($event, $entry->fill($event, 'sanne'));
    }//end testActivityEntryFillSetsEveryField()

    /**
     * An entry without a link leaves the event's link alone.
     *
     * @return void
     */
    public function testActivityEntryFillWithoutLinkSetsNoLink(): void
    {
        $event = $this->createMock(IEvent::class);
        foreach (['setApp', 'setType', 'setAuthor', 'setTimestamp', 'setSubject', 'setObject'] as $method) {
            $event->method($method)->willReturnSelf();
        }

        $event->expects(self::never())->method('setLink');

        $entry = new ActivityEntry(
            about: new ActivitySubject(kind: 'register', id: '3', title: 'Zaken', owner: 'admin'),
            action: 'updated',
            parameters: [],
            link: ''
        );
        $entry->fill($event, 'admin');
    }//end testActivityEntryFillWithoutLinkSetsNoLink()

    /**
     * The moment adds the offset once and the repeat interval once per earlier reminder.
     *
     * @return void
     */
    public function testReminderPlanMomentAddsOffsetThenIntervals(): void
    {
        $calendar = $this->createMock(BusinessCalendarInterface::class);
        $time     = new class implements BusinessTimeInterface {
            /** @var list<array{float, string, bool}> */
            public array $calls = [];

            /**
             * Not used by moment().
             *
             * @param string|null $organisation Organisation.
             *
             * @return BusinessCalendarInterface
             */
            public function calendarFor(?string $organisation): BusinessCalendarInterface
            {
                throw new \LogicException('not used');
            }//end calendarFor()

            /**
             * Adds whole days and records the call.
             *
             * @param DateTimeImmutable              $start    Start.
             * @param float                          $value    Amount.
             * @param string                         $unit     Unit.
             * @param BusinessCalendarInterface|null $calendar Calendar.
             *
             * @return DateTimeImmutable
             */
            public function add(DateTimeImmutable $start, float $value, string $unit, ?BusinessCalendarInterface $calendar): DateTimeImmutable
            {
                $this->calls[] = [$value, $unit, $calendar !== null];
                return $start->modify('+' . (int)$value . ' days');
            }//end add()
        };

        $plan   = new ReminderPlan(
            reminder: [
                'offset' => ['value' => 3, 'unit' => 'businessDays'],
                'repeat' => ['max' => 3, 'interval' => ['value' => 2]],
            ],
            time: $time
        );
        $anchor = new DateTimeImmutable('2026-12-01T09:00:00Z');

        self::assertSame('2026-12-04', $plan->at(now: $anchor, calendar: $calendar)->moment($anchor, 0)->format('Y-m-d'));
        self::assertSame('2026-12-08', $plan->at(now: $anchor, calendar: $calendar)->moment($anchor, 2)->format('Y-m-d'));
        self::assertSame([3.0, 'businessDays', true], $time->calls[0]);
        self::assertSame([2.0, 'calendarDays', true], $time->calls[2]);
    }//end testReminderPlanMomentAddsOffsetThenIntervals()

    /**
     * A zero or missing offset leaves the anchor untouched without asking the clock.
     *
     * @return void
     */
    public function testReminderPlanMomentWithoutOffsetIsAnchor(): void
    {
        $time = $this->createMock(BusinessTimeInterface::class);
        $time->expects(self::never())->method('add');
        $anchor = new DateTimeImmutable('2026-12-01T09:00:00Z');

        self::assertSame($anchor, (new ReminderPlan(reminder: [], time: $time))->moment($anchor, 0));
        $zero = new ReminderPlan(reminder: ['offset' => ['value' => 0, 'unit' => 'hours']], time: $time);
        self::assertSame($anchor, $zero->moment($anchor, 1));
    }//end testReminderPlanMomentWithoutOffsetIsAnchor()
}//end class
