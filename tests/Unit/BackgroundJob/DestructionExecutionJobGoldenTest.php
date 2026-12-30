<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Service\ExecutedDestruction;
use OCA\OpenRegister\BackgroundJob\DestructionExecutionJob;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Deletion\ApprovedObjectDeleter;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionRecorder;
use OCA\OpenRegister\Service\Deletion\DestructionScopeService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\ObjectWriteChecks;
use OCA\OpenRegister\Service\Object\RetentionDestruction;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\SaveObjectArgs;

/**
 * Golden test for DestructionExecutionJob::run().
 *
 * Each case runs the job once over a scripted destruction list; the recording
 * holds every container lookup and every call to the logger, the object
 * mapper, the hold check, the audit trail, the delete, the certificate save
 * and the notification manager. Timestamps are masked. Compared with
 * fixtures/destruction-execution-job-golden.json; set UPDATE_GOLDEN=1 to
 * rewrite it.
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\DestructionExecutionJob::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RetentionDestruction::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\DestructionListRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExecutedDestruction::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionCopies::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DestructionServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectWrites::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectWriteChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectWriteRunState::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\ApprovedObjectDeleter::class)]
class DestructionExecutionJobGoldenTest extends TestCase
{

    private const FIXTURE = __DIR__.'/fixtures/destruction-execution-job-golden.json';

    /**
     * @var list<array<string, mixed>>
     */
    private array $trace = [];

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function cases(): array
    {
        $entries = [
            ['classification' => 'A'],
            ['uuid' => 'retain', 'decision' => 'retain'],
            ['uuid' => 'transfer', 'decision' => 'transfer'],
            ['uuid' => 'unreadable'],
            ['uuid' => 'held'],
            ['uuid' => 'one', 'classification' => '1.1', 'decision' => 'destroy'],
            ['uuid' => 'undeletable'],
            ['uuid' => 'two'],
        ];
        $archival = ['destructionBatchSize' => 4, 'archivalRegister' => 5, 'destructionListSchema' => 6];

        return [
            'no list uuid'          => [['argument' => []]],
            'list not found'        => [['list' => 'none']],
            'list lookup throws'    => [['list' => 'throw']],
            'list not approved'     => [['list' => ['status' => 'draft']]],
            'every entry branch'    => [['entries' => $entries, 'settings' => $archival, 'users' => ['ann', 'bob']]],
            'default batch, no cert' => [['entries' => [['uuid' => 'one'], ['uuid' => 'two']], 'settings' => []]],
            'cert save throws'      => [['entries' => [['uuid' => 'one']], 'settings' => $archival, 'cert' => 'throw']],
            'held without group'    => [['entries' => [['uuid' => 'held']], 'settings' => [], 'users' => null]],
            'notify throws'         => [['entries' => [['uuid' => 'held']], 'settings' => [], 'users' => 'throw']],
            'settings throw'        => [['settings' => 'throw']],
            'empty list'            => [['entries' => [], 'settings' => ['archivalRegister' => 5]]],
            'default batch of 50'   => [['entries' => array_fill(0, 51, ['decision' => 'retain']), 'settings' => []]],
            'default batch, full'   => [['entries' => array_fill(0, 50, ['decision' => 'retain']), 'settings' => []]],
        ];
    }//end cases()

    #[DataProvider('cases')]
    public function testRunMatchesGolden(array $case): void
    {
        $job = new DestructionExecutionJob($this->createMock(ITimeFactory::class), $this->container($case));
        $run = new ReflectionMethod($job, 'run');
        $run->invoke($job, ($case['argument'] ?? ['destructionListUuid' => 'list-1']));

        $name = (string) $this->dataName();
        $all = is_file(self::FIXTURE) === true ? json_decode((string) file_get_contents(self::FIXTURE), true) : [];
        if (getenv('UPDATE_GOLDEN') === '1') {
            $all[$name] = $this->trace;
            ksort($all);
            file_put_contents(self::FIXTURE, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        }

        $this->assertArrayHasKey($name, $all);
        $this->assertSame($all[$name], $this->trace);
    }//end testRunMatchesGolden()

    private function record(string $call, array $args): void
    {
        $this->trace[] = [$call => $args];
    }//end record()

    private static function mask(array $data): array
    {
        foreach (['executingAt', 'executedAt'] as $key) {
            if (isset($data[$key]) === true) {
                $data[$key] = 'T';
            }
        }

        return $data;
    }//end mask()

    private function container(array $case): ContainerInterface
    {
        $services = [
            LoggerInterface::class           => $this->logger(),
            RetentionServiceInterface::class => $this->retention(),
            ArchivalSettingsInterface::class => $this->settings($case),
            ObjectReaderInterface::class     => $this->mapper($case),
            ObjectAuditRecorderInterface::class => $this->audit(),
            ObjectDestructionInterface::class   => new DestructionServices(
                scope: $this->createMock(DestructionScopeService::class),
                recorder: $this->createMock(DestructionRecorder::class),
                destroyRight: $this->createMock(DestroyRightService::class),
                clocks: $this->createMock(RetentionClockService::class),
                approvedDeleter: new ApprovedObjectDeleter(deleter: $this->deleter(), retentionDestruction: new RetentionDestruction())
            ),
            ObjectWriterInterface::class     => new ObjectWrites(
mapper: $this->updater(),
saver: $this->saver($case),
checks: new ObjectWriteChecks(validator: $this->createMock(ObjectValidatorInterface::class)),
runState: new ObjectWriteRunState(runLocks: $this->createMock(RunLockReleaseInterface::class), masters: $this->createMock(MasterRecomputeInterface::class))
),
            INotificationManager::class      => $this->notifications(),
            IGroupManager::class             => $this->groupManager($case),
        ];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            function (string $id) use ($services): object {
                $this->record('get', [substr($id, (int) strrpos($id, '\\') + 1)]);
                return $services[$id];
            }
        );
        return $container;
    }//end container()

    private function logger(): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        foreach (['error', 'warning', 'info', 'debug'] as $level) {
            $logger->method($level)->willReturnCallback(
                function (string $message, array $context=[]) use ($level): void {
                    if (isset($context['exception']) === true) {
                        $context['exception'] = $context['exception']->getMessage();
                    }

                    $this->record($level, [$message, $context]);
                }
            );
        }

        return $logger;
    }//end logger()

    private function retention(): RetentionServiceInterface
    {
        $service = $this->createMock(RetentionServiceInterface::class);
        $service->method('hasActiveLegalHold')->willReturnCallback(
            function (ObjectEntity $object): bool {
                $this->record('hasActiveLegalHold', [$object->getUuid()]);
                return $object->getUuid() === 'held';
            }
        );
        $service->method('certify')->willReturnCallback(
            function (ExecutedDestruction $execution): array {
                $this->record('generateDestructionCertificate', [self::mask($execution->destructionList), $execution->destroyedCount, $execution->executedAt === '' ? '' : 'T']);
                return ['certificate' => $execution->destroyedCount];
            }
        );
        return $service;
    }//end retention()

    private function settings(array $case): ObjectRetentionHandler
    {
        $handler = $this->createMock(ObjectRetentionHandler::class);
        $settings = ($case['settings'] ?? []);
        $handler->method('getArchivalSettingsOnly')->willReturnCallback(
            static function () use ($settings): array {
                if ($settings === 'throw') {
                    throw new RuntimeException('settings down');
                }

                return $settings;
            }
        );
        return $handler;
    }//end settings()

    private function mapper(array $case): ObjectReaderInterface
    {
        $list = new ObjectEntity();
        $list->setUuid('list-1');
        $listData = ($case['list'] ?? []);
        if (is_array($listData) === true) {
            $listData += [
                'status'    => 'approved',
                'objects'   => ($case['entries'] ?? [['uuid' => 'one']]),
                'approvals' => [['userId' => 'u1'], ['userId' => 'u2'], ['other' => 'x']],
            ];
            $list->setObject($listData);
        }

        $mapper = $this->createMock(ObjectReaderInterface::class);
        $mapper->method('find')->willReturnCallback(
            function ($uuid, ...$rest) use ($case, $list): ObjectEntity {
                $this->record('find', [$uuid, ...array_slice($rest, 0, 5)]);
                return $this->found($uuid, $case, $list);
            }
        );
        return $mapper;
    }//end mapper()

    private function updater(): MagicObjectWriterInterface
    {
        $mapper = $this->createMock(MagicObjectWriterInterface::class);
        $mapper->method('update')->willReturnCallback(
            function (ObjectEntity $entity): ObjectEntity {
                $this->record('update', [$entity->getUuid(), self::mask($entity->getObject())]);
                return $entity;
            }
        );
        return $mapper;
    }//end updater()

    private function found(string $uuid, array $case, ObjectEntity $list): ObjectEntity
    {
        if ($uuid === 'list-1') {
            if (($case['list'] ?? null) === 'throw') {
                throw new RuntimeException('mapper down');
            }

            if (($case['list'] ?? null) === 'none') {
                throw new DoesNotExistException('no list');
            }

            return $list;
        }

        if ($uuid === 'unreadable') {
            throw new RuntimeException('cannot read');
        }

        $object = new ObjectEntity();
        $object->setUuid($uuid);
        $object->setRegister('5');
        $object->setSchema('9');
        $object->setRetention(['archiefnominatie' => 'vernietigen']);
        return $object;
    }//end found()

    private function audit(): ObjectAuditRecorderInterface
    {
        $recorder = $this->createMock(ObjectAuditRecorderInterface::class);
        $recorder->method('writeObjectEvent')->willReturnCallback(
            function (ObjectAuditEntry $entry): void {
                $this->record('audit', [$entry->object->getUuid(), $entry->object->getRetention(), $entry->action, $entry->context]);
            }
        );
        return $recorder;
    }//end audit()

    private function deleter(): DeleteObject
    {
        $deleter = $this->createMock(DeleteObject::class);
        $deleter->method('deleteObject')->willReturnCallback(
            function (DeletionRequest $request, bool $_rbac = true, bool $_multitenancy = true): bool {
                $args = [$request->register, $request->schema, $request->uuid, $request->options->originalObjectId, $_rbac, $_multitenancy];
                $this->record('deleteObject', $args);
                $this->assertTrue((new RetentionDestruction())->isRunning(), 'a destruction is not stopped by a lock or the archive');
                if ($args[2] === 'undeletable') {
                    throw new RuntimeException('delete refused');
                }

                return true;
            }
        );
        return $deleter;
    }//end deleter()

    private function saver(array $case): SaveObject
    {
        $saver = $this->createMock(SaveObject::class);
        $saver->method('saveObject')->willReturnCallback(
            SaveObjectArgs::callback(callback: function (...$args) use ($case): ObjectEntity {
                $this->record('saveObject', array_slice($args, 0, 8));
                if (($case['cert'] ?? null) === 'throw') {
                    throw new RuntimeException('cert refused');
                }

                $cert = new ObjectEntity();
                $cert->setUuid('cert-1');
                return $cert;
            })
        );
        return $saver;
    }//end saver()

    private function notifications(): INotificationManager
    {
        $manager = $this->createMock(INotificationManager::class);
        $manager->method('createNotification')->willReturnCallback(fn (): INotification => $this->notification());
        $manager->method('notify')->willReturnCallback(
            function (): void {
                $this->record('notify', []);
            }
        );
        return $manager;
    }//end notifications()

    private function notification(): INotification
    {
        $notification = $this->createMock(INotification::class);
        foreach (['setApp', 'setUser', 'setObject', 'setSubject'] as $method) {
            $notification->method($method)->willReturnCallback(
                function (...$args) use ($method, $notification): INotification {
                    $this->record($method, $args);
                    return $notification;
                }
            );
        }

        $notification->method('setDateTime')->willReturnSelf();
        return $notification;
    }//end notification()

    private function groupManager(array $case): IGroupManager
    {
        $users = ($case['users'] ?? ['ann']);
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('get')->willReturnCallback(
            function (string $gid) use ($users): ?IGroup {
                $this->record('groupGet', [$gid]);
                if ($users === 'throw') {
                    throw new RuntimeException('groups down');
                }

                if ($users === null) {
                    return null;
                }

                $members = [];
                foreach ($users as $uid) {
                    $user = $this->createMock(IUser::class);
                    $user->method('getUID')->willReturn($uid);
                    $members[] = $user;
                }

                $group = $this->createMock(IGroup::class);
                $group->method('getUsers')->willReturn($members);
                return $group;
            }
        );
        return $groups;
    }//end groupManager()
}//end class
