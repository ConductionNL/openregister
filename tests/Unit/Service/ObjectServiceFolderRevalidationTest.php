<?php

/**
 * Pins the folder binding check on the save path of ObjectService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Service\Object\WriteTarget;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(WriteTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FolderAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ObjectServiceFolderRevalidationTest extends TestCase
{
    /** @var FileService&MockObject */
    private FileService $files;

    /** @var MagicMapper&MockObject */
    private MagicMapper $mapper;

    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    private ObjectService $service;

    private Register $register;

    private Schema $schema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->files    = $this->createMock(FileService::class);
        $this->mapper   = $this->createMock(MagicMapper::class);
        $this->logger   = $this->createMock(LoggerInterface::class);
        $this->register = new Register();
        $this->schema   = new Schema();

        $reflection    = new ReflectionClass(ObjectService::class);
        $this->service = $reflection->newInstanceWithoutConstructor();
        foreach ([
            'storage'         => new ObjectStorageServices(
            	fileService: $this->files,
            	cacheHandler: $this->createMock(originalClassName: CacheHandlerInterface::class),
            	objectSourceRegistry: $this->createMock(originalClassName: ObjectSourceRegistry::class)
            ),
            'objectMapper'    => $this->mapper,
            'logger'          => $this->logger,
            'currentRegister' => $this->register,
            'currentSchema'   => $this->schema,
        ] as $name => $value) {
            $reflection->getProperty($name)->setValue($this->service, $value);
        }
    }

    /**
     * Call the private save-path step.
     *
     * @param IUser|null $user The acting user.
     *
     * @return int|null What the step returns.
     */
    private function ensure(?IUser $user=null): ?int
    {
        return (new ReflectionMethod(ObjectService::class, 'ensureObjectFolder'))->invoke($this->service, new WriteTarget(uuid: 'uuid-1'), $user);
    }

    /**
     * Store one object with the given folder value.
     *
     * @param string|null $folder The folder column.
     *
     * @return ObjectEntity The stored object.
     */
    private function stored(?string $folder): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setFolder($folder);
        $this->mapper->method('find')->willReturn($object);

        return $object;
    }

    public function testANumericBindingIsCheckedForTheActingUser(): void
    {
        $object = $this->stored('42');
        $user   = $this->createMock(IUser::class);
        $this->files->expects($this->once())->method('assertObjectFolderAccessible')
            ->with($object, $user);

        $this->assertNull($this->ensure($user));
    }

    #[DataProvider('noBindingProvider')]
    public function testNoNumericBindingMeansNothingToCheck(?string $folder): void
    {
        $this->stored($folder);
        $this->files->expects($this->never())->method('assertObjectFolderAccessible');

        $this->assertNull($this->ensure());
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function noBindingProvider(): array
    {
        return ['null' => [null], 'empty' => [''], 'legacy path' => ['Open Registers/legacy']];
    }

    public function testTheLookupStaysInsideTheWriteTarget(): void
    {
        $this->mapper->expects($this->once())->method('find')
            ->with('uuid-1', $this->register, $this->schema)
            ->willReturn(new ObjectEntity());

        $this->ensure();
    }

    public function testADenialReachesTheCaller(): void
    {
        $this->stored('42');
        $this->files->method('assertObjectFolderAccessible')
            ->willThrowException(new FolderAccessDeniedException(attemptedFolderId: '42'));

        $this->expectException(FolderAccessDeniedException::class);

        $this->ensure();
    }

    public function testAMissingObjectLeavesTheSaveToCreateIt(): void
    {
        $this->mapper->method('find')->willThrowException(new DoesNotExistException('none'));
        $this->files->expects($this->never())->method('assertObjectFolderAccessible');

        $this->assertNull($this->ensure());
    }

    /**
     * A failed lookup is a refusal, never a pass.
     *
     * @return void
     */
    public function testALookupErrorRefusesTheSave(): void
    {
        $cause = new Exception('down');
        $this->mapper->method('find')->willThrowException($cause);
        $this->files->expects($this->never())->method('assertObjectFolderAccessible');
        $this->logger->expects($this->once())->method('warning');

        try {
            $this->ensure();
            $this->fail('The save went ahead without the folder binding check.');
        } catch (FolderAccessDeniedException $e) {
            $this->assertSame($cause, $e->getPrevious());
        }
    }

    /**
     * An error inside the folder check is a refusal, never a pass.
     *
     * @return void
     */
    public function testAnErrorInsideTheFolderCheckRefusesTheSave(): void
    {
        $this->stored(folder: '42');
        $this->files->method('assertObjectFolderAccessible')
            ->willThrowException(new RuntimeException('storage unavailable'));
        $this->logger->expects($this->once())->method('warning');

        $this->expectException(FolderAccessDeniedException::class);

        $this->ensure();
    }
}
