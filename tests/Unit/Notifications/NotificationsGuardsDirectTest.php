<?php

/**
 * Direct tests for Notifications guards: ReadableObject::resolve, TimelineEntryService::assertAcceptsEntries,
 * NotificationBroadcastService::sendBroadcast and EntryMentionService::mayRead.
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
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Controller\Support\ReadableObject;
use OCA\OpenRegister\Notifications\Db\BroadcastMessage;
use OCA\OpenRegister\Notifications\Db\BroadcastWindow;
use OCA\OpenRegister\Notifications\Db\NotificationBroadcast;
use OCA\OpenRegister\Notifications\Db\NotificationBroadcastMapper;
use OCA\OpenRegister\Notifications\Db\NotificationBroadcastReceiptMapper;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationBroadcastService;
use OCA\OpenRegister\Notifications\Service\Notification\OutgoingBroadcast;
use OCA\OpenRegister\Notifications\Service\Timeline\EntryMentionService;
use OCA\OpenRegister\Notifications\Service\Timeline\MentionDelivery;
use OCA\OpenRegister\Notifications\Service\Timeline\MentionPrincipals;
use OCA\OpenRegister\Notifications\Service\Timeline\MentionReadCheck;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryRecords;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryGuards;

/**
 * Four guard methods that tests only reached through other paths.
 */
class NotificationsGuardsDirectTest extends TestCase
{
    /**
     * A readable object is looked up through the path and returned.
     *
     * @return void
     */
    public function testReadableObjectResolvesThePath(): void
    {
        $object  = new ObjectEntity();
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects(self::once())->method('setRegister')->with('zaken')->willReturnSelf();
        $objects->expects(self::once())->method('setSchema')->with('zaak')->willReturnSelf();
        $objects->expects(self::once())->method('setObject')->with('u-1')->willReturnSelf();
        $objects->method('getObject')->willReturn($object);

        self::assertSame($object, (new ReadableObject($objects))->resolve(['register' => 'zaken', 'schema' => 'zaak', 'id' => 'u-1']));
    }//end testReadableObjectResolvesThePath()

    /**
     * An unknown or unreadable object answers 404, as does a lookup that finds nothing.
     *
     * @return void
     */
    public function testReadableObjectAnswersNotFound(): void
    {
        $throws = $this->createMock(ObjectOperationsInterface::class);
        $throws->method('setRegister')->willReturnSelf();
        $throws->method('setSchema')->willReturnSelf();
        $throws->method('setObject')->willThrowException(new RuntimeException('not readable'));

        $empty = $this->createMock(ObjectOperationsInterface::class);
        $empty->method('setRegister')->willReturnSelf();
        $empty->method('setSchema')->willReturnSelf();
        $empty->method('setObject')->willReturnSelf();
        $empty->method('getObject')->willReturn(null);

        $path = ['register' => 'zaken', 'schema' => 'zaak', 'id' => 'u-1'];
        foreach ([$throws, $empty] as $objects) {
            $answer = (new ReadableObject($objects))->resolve($path);
            self::assertInstanceOf(JSONResponse::class, $answer);
            self::assertSame(404, $answer->getStatus());
            self::assertSame(['message' => 'Object not found'], $answer->getData());
        }
    }//end testReadableObjectAnswersNotFound()

    /**
     * The closure check is asked about the object's uuid and its refusal propagates.
     *
     * @return void
     */
    public function testAssertAcceptsEntriesAsksTheClosureCheck(): void
    {
        $closures = $this->createMock(EntryClosureCheckInterface::class);
        $closures->expects(self::exactly(2))->method('assertOpen')->with('u-1')
            ->willReturnOnConsecutiveCalls(null, self::throwException(new RuntimeException('closed')));

        $object = new ObjectEntity();
        $object->setUuid('u-1');
        $service = $this->timeline($closures);

        $service->assertAcceptsEntries($object);
        $this->expectExceptionMessage('closed');
        $service->assertAcceptsEntries($object);
    }//end testAssertAcceptsEntriesAsksTheClosureCheck()

    /**
     * Without a closure check every object accepts entries.
     *
     * @return void
     */
    public function testAssertAcceptsEntriesWithoutCheckAccepts(): void
    {
        $object = new ObjectEntity();
        $object->setUuid('u-1');

        $this->timeline(null)->assertAcceptsEntries($object);
        $this->addToAssertionCount(1);
    }//end testAssertAcceptsEntriesWithoutCheckAccepts()

    /**
     * A sendable broadcast is recorded under a fresh v4 uuid and logged.
     *
     * @return void
     */
    public function testSendBroadcastRecordsAndLogs(): void
    {
        $outgoing  = $this->outgoing('Onderhoud', '2026-12-06T10:00:00+00:00', '2026-12-06T12:00:00+00:00');
        $recorded  = new NotificationBroadcast();
        $broadcasts = $this->createMock(NotificationBroadcastMapper::class);
        $broadcasts->expects(self::once())->method('record')
            ->with(
                self::matchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/'),
                self::identicalTo($outgoing)
            )
            ->willReturn($recorded);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with(
            '[NotificationBroadcastService] "Onderhoud" sent by admin for 2026-12-06T10:00:00+00:00 to 2026-12-06T12:00:00+00:00'
        );

        $service = new NotificationBroadcastService($broadcasts, $this->createMock(NotificationBroadcastReceiptMapper::class), $logger);

        self::assertSame($recorded, $service->sendBroadcast($outgoing));
    }//end testSendBroadcastRecordsAndLogs()

    /**
     * A blank subject or a window that ends before it starts is refused before anything is recorded.
     *
     * @return void
     */
    public function testSendBroadcastRefusesUnsendable(): void
    {
        $broadcasts = $this->createMock(NotificationBroadcastMapper::class);
        $broadcasts->expects(self::never())->method('record');
        $service = new NotificationBroadcastService(
            $broadcasts,
            $this->createMock(NotificationBroadcastReceiptMapper::class),
            $this->createMock(LoggerInterface::class)
        );

        $cases = [
            'A broadcast needs a subject.' => $this->outgoing('  ', '2026-12-06T10:00:00+00:00', '2026-12-06T12:00:00+00:00'),
            'A broadcast cannot end before it starts.' => $this->outgoing('Onderhoud', '2026-12-06T12:00:00+00:00', '2026-12-06T10:00:00+00:00'),
        ];
        foreach ($cases as $message => $outgoing) {
            try {
                $service->sendBroadcast($outgoing);
                self::fail('Expected a refusal: '.$message);
            } catch (InvalidArgumentException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }

        $same = $this->outgoing('Onderhoud', '2026-12-06T10:00:00+00:00', '2026-12-06T10:00:00+00:00');
        $broadcasts2 = $this->createMock(NotificationBroadcastMapper::class);
        $broadcasts2->expects(self::once())->method('record')->willReturn(new NotificationBroadcast());
        (new NotificationBroadcastService($broadcasts2, $this->createMock(NotificationBroadcastReceiptMapper::class), $this->createMock(LoggerInterface::class)))
            ->sendBroadcast($same);
    }//end testSendBroadcastRefusesUnsendable()

    /**
     * mayRead asks a read permission for the mentioned user on the object's schema.
     *
     * @return void
     */
    public function testMayReadAsksReadPermission(): void
    {
        $schema = new Schema();
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->expects(self::once())->method('find')
            ->with(self::callback(static fn ($id): bool => $id === '12'), self::anything(), false, false)
            ->willReturn($schema);

        $object = new ObjectEntity();
        $object->setSchema('12');
        $object->setOwner('owner-1');

        $asked = null;
        $permissions = $this->createMock(ObjectAccessInterface::class);
        $permissions->expects(self::once())->method('hasPermission')
            ->willReturnCallback(static function (PermissionAsk $ask) use (&$asked): bool {
                // The port asks with RBAC on: it has no flag to switch it off.
                $asked = [$ask];
                return true;
            });

        self::assertTrue($this->mentions($schemas, $permissions)->mayRead($object, 'sanne'));
        self::assertSame($schema, $asked[0]->schema);
        self::assertSame('read', $asked[0]->action);
        self::assertSame('sanne', $asked[0]->userId);
        self::assertSame('owner-1', $asked[0]->objectOwner);
        self::assertSame($object, $asked[0]->object);
    }//end testMayReadAsksReadPermission()

    /**
     * A refused permission or an unresolvable schema refuses the mention.
     *
     * @return void
     */
    public function testMayReadRefuses(): void
    {
        $object = new ObjectEntity();
        $object->setSchema('12');

        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('find')->willReturn(new Schema());
        $denies = $this->createMock(ObjectAccessInterface::class);
        $denies->method('hasPermission')->willReturn(false);
        self::assertFalse($this->mentions($schemas, $denies)->mayRead($object, 'sanne'));

        $missing = $this->createMock(SchemaMapperInterface::class);
        $missing->method('find')->willThrowException(new RuntimeException('gone'));
        $never = $this->createMock(ObjectAccessInterface::class);
        $never->expects(self::never())->method('hasPermission');
        self::assertFalse($this->mentions($missing, $never)->mayRead($object, 'sanne'));
    }//end testMayReadRefuses()

    /**
     * A timeline service with mocked collaborators.
     *
     * @param EntryClosureCheckInterface|null $closures The closure check.
     *
     * @return TimelineEntryService
     */
    private function timeline(?EntryClosureCheckInterface $closures): TimelineEntryService
    {
        return new TimelineEntryService(
            records: (new \ReflectionClass(TimelineEntryRecords::class))->newInstanceWithoutConstructor(),
            visibility: (new \ReflectionClass(TimelineVisibilityService::class))->newInstanceWithoutConstructor(),
            guards: new TimelineEntryGuards(
                audience: new TimelineAudience(
                    userSession: $this->createMock(originalClassName: IUserSession::class),
                    groups: null
                ),
                closures: $closures
            ),
            logger: $this->createMock(originalClassName: LoggerInterface::class)
        );
    }//end timeline()

    /**
     * A mention service over the given schema mapper and permission handler.
     *
     * @param SchemaMapperInterface      $schemas     Schemas.
     * @param ObjectAccessInterface $permissions Permissions.
     *
     * @return EntryMentionService
     */
    private function mentions(SchemaMapperInterface $schemas, ObjectAccessInterface $permissions): EntryMentionService
    {
        return new EntryMentionService(
            (new \ReflectionClass(MentionPrincipals::class))->newInstanceWithoutConstructor(),
            new MentionReadCheck($schemas, $permissions),
            (new \ReflectionClass(MentionDelivery::class))->newInstanceWithoutConstructor(),
            $this->createMock(LoggerInterface::class)
        );
    }//end mentions()

    /**
     * An outgoing broadcast from admin.
     *
     * @param string $subject Subject.
     * @param string $starts  Start (ATOM).
     * @param string $ends    End (ATOM).
     *
     * @return OutgoingBroadcast
     */
    private function outgoing(string $subject, string $starts, string $ends): OutgoingBroadcast
    {
        return new OutgoingBroadcast(
            message: new BroadcastMessage(subject: $subject, body: null),
            sender: 'admin',
            window: new BroadcastWindow(startsAt: new DateTime($starts), endsAt: new DateTime($ends))
        );
    }//end outgoing()
}//end class
