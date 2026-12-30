<?php

/**
 * SubjectObjectLoaderTest
 *
 * Scoped object loads for data-subject requests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectObjectLoader;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Gdpr\Subject\SubjectObjectLoader
 */
class SubjectObjectLoaderTest extends TestCase
{
    /**
     * The object reader.
     *
     * @var ObjectReaderInterface&MockObject
     */
    private ObjectReaderInterface&MockObject $reader;

    /**
     * The logger.
     *
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface&MockObject $logger;

    /**
     * The loader under test.
     *
     * @var SubjectObjectLoader
     */
    private SubjectObjectLoader $loader;

    protected function setUp(): void
    {
        $this->reader = $this->createMock(ObjectReaderInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->loader = new SubjectObjectLoader($this->reader, $this->logger);
    }

    public function testAnEntryIsLoadedByItsUuidWithTheGivenScoping(): void
    {
        $object = new ObjectEntity();
        $this->reader->expects($this->once())
            ->method('find')
            ->with('uuid-1', null, null, false, false, true)
            ->willReturn($object);

        $loaded = $this->loader->loadEntry(['object_id' => 5, 'object_uuid' => 'uuid-1'], false, true);

        $this->assertSame($object, $loaded);
    }

    public function testAnEntryWithoutAUuidFallsBackToItsNumericId(): void
    {
        $object = new ObjectEntity();
        $this->reader->expects($this->once())
            ->method('find')
            ->with(5, null, null, false, true, false)
            ->willReturn($object);

        $loaded = $this->loader->loadEntry(['object_id' => 5, 'object_uuid' => ''], true, false);

        $this->assertSame($object, $loaded);
    }

    public function testAnEntryNamingNoObjectLoadsNothing(): void
    {
        $this->reader->expects($this->never())->method('find');

        $this->assertNull($this->loader->loadEntry(['object_id' => 0, 'object_uuid' => ''], true, true));
    }

    public function testAMissingObjectIsNullWithoutALogLine(): void
    {
        $this->reader->method('find')->willThrowException(new DoesNotExistException('gone'));
        $this->logger->expects($this->never())->method('debug');

        $this->assertNull($this->loader->loadEntry(['object_id' => 5, 'object_uuid' => 'u'], true, true));
    }

    public function testAnUnauthorisedLoadIsNullAndLoggedAtDebug(): void
    {
        $this->reader->method('find')->willThrowException(new \RuntimeException('no access'));
        $this->logger->expects($this->once())
            ->method('debug')
            ->with(
                '[DSR] Object load skipped (not found or not authorised)',
                ['identifier' => 'u', 'error' => 'no access']
            );

        $this->assertNull($this->loader->loadEntry(['object_id' => 5, 'object_uuid' => 'u'], true, true));
    }

    public function testLoadByIdentifierScopesByRbacAndTenant(): void
    {
        $object = new ObjectEntity();
        $this->reader->expects($this->once())
            ->method('find')
            ->with('abc', null, null, false, true, true)
            ->willReturn($object);

        $this->assertSame($object, $this->loader->loadByIdentifier('abc'));
    }

    public function testLoadByIdentifierIsNullOnAnyFailure(): void
    {
        $this->reader->method('find')->willThrowException(new \RuntimeException('boom'));

        $this->assertNull($this->loader->loadByIdentifier('abc'));
    }
}
