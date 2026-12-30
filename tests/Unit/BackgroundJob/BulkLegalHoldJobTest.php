<?php

/**
 * Unit tests for BulkLegalHoldJob.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use Exception;
use OCA\OpenRegister\BackgroundJob\BulkLegalHoldJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\HoldOrder;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * BulkLegalHoldJob places a legal hold on every object of a schema.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
#[CoversClass(BulkLegalHoldJob::class)]
#[UsesClass(HoldOrder::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ObjectEntity::class)]
final class BulkLegalHoldJobTest extends TestCase
{

    /**
     * The logger double.
     *
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface&MockObject $logger;

    /**
     * The retention service double.
     *
     * @var RetentionServiceInterface&MockObject
     */
    private RetentionServiceInterface&MockObject $retention;

    /**
     * The object reader double.
     *
     * @var ObjectReaderInterface&MockObject
     */
    private ObjectReaderInterface&MockObject $reader;

    /**
     * The object writer double.
     *
     * @var ObjectWriterInterface&MockObject
     */
    private ObjectWriterInterface&MockObject $writer;

    /**
     * Set up the doubles.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->logger    = $this->createMock(LoggerInterface::class);
        $this->retention = $this->createMock(RetentionServiceInterface::class);
        $this->reader    = $this->createMock(ObjectReaderInterface::class);
        $this->writer    = $this->createMock(ObjectWriterInterface::class);
    }//end setUp()

    /**
     * Run the job with an argument.
     *
     * @param mixed $argument The job argument.
     *
     * @return void
     */
    private function runJob(mixed $argument): void
    {
        $services  = [
            LoggerInterface::class           => $this->logger,
            RetentionServiceInterface::class => $this->retention,
            ObjectReaderInterface::class     => $this->reader,
            ObjectWriterInterface::class     => $this->writer,
        ];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

        $job = new BulkLegalHoldJob(time: $this->createMock(ITimeFactory::class), container: $container);
        (new ReflectionMethod($job, 'run'))->invoke($job, $argument);
    }//end runJob()

    /**
     * Without a schema id nothing is read and an error is logged.
     *
     * @return void
     */
    public function testWithoutASchemaIdNothingHappens(): void
    {
        $this->logger->expects($this->once())->method('error')->with('[BulkLegalHoldJob] No schemaId provided');
        $this->reader->expects($this->never())->method('findBySchemaListed');

        $this->runJob(argument: ['reason' => 'audit']);
    }//end testWithoutASchemaIdNothingHappens()

    /**
     * Every object of the schema gets a hold with the reason and is saved, and the count is logged.
     *
     * @return void
     */
    public function testEveryObjectOfTheSchemaIsHeldAndSaved(): void
    {
        $first  = new ObjectEntity();
        $second = new ObjectEntity();
        $this->reader->expects($this->once())
            ->method('findBySchemaListed')
            ->with(12, $this->callback(static fn (ListQuery $listing): bool => $listing->isUnbounded() === true))
            ->willReturn([$first, $second]);

        $held = [];
        $this->retention->expects($this->exactly(2))
            ->method('placeHold')
            ->willReturnCallback(
                static function (ObjectEntity $object, HoldOrder $order) use (&$held): ObjectEntity {
                    $held[] = [$object, $order->reason];
                    return $object;
                }
            );
        $saved = [];
        $this->writer->expects($this->exactly(2))
            ->method('update')
            ->willReturnCallback(
                static function (ObjectEntity $object) use (&$saved): ObjectEntity {
                    $saved[] = $object;
                    return $object;
                }
            );
        $infos = [];
        $this->logger->method('info')->willReturnCallback(
            static function (string $message) use (&$infos): void {
                $infos[] = $message;
            }
        );
        $this->logger->expects($this->never())->method('error');

        $this->runJob(argument: ['schemaId' => '12', 'reason' => 'litigation']);

        $this->assertSame([[$first, 'litigation'], [$second, 'litigation']], $held);
        $this->assertSame([$first, $second], $saved);
        $this->assertSame(
            ['[BulkLegalHoldJob] Placing legal holds on schema: 12', '[BulkLegalHoldJob] Placed legal holds on 2 objects'],
            $infos
        );
    }//end testEveryObjectOfTheSchemaIsHeldAndSaved()

    /**
     * A schema without objects logs only the start, and a missing reason becomes an empty one.
     *
     * @return void
     */
    public function testAnEmptySchemaLogsNoCount(): void
    {
        $this->reader->method('findBySchemaListed')->willReturn([]);
        $this->retention->expects($this->never())->method('placeHold');
        $this->logger->expects($this->once())->method('info')->with('[BulkLegalHoldJob] Placing legal holds on schema: 3');

        $this->runJob(argument: ['schemaId' => 3]);
    }//end testAnEmptySchemaLogsNoCount()

    /**
     * A failing hold is logged as an error and does not escape the job.
     *
     * @return void
     */
    public function testAFailureIsLoggedAndContained(): void
    {
        $failure = new Exception('hold refused');
        $this->reader->method('findBySchemaListed')->willReturn([new ObjectEntity()]);
        $this->retention->method('placeHold')->willThrowException($failure);
        $this->writer->expects($this->never())->method('update');
        $this->logger->expects($this->once())
            ->method('error')
            ->with('[BulkLegalHoldJob] Error: hold refused', ['exception' => $failure]);

        $this->runJob(argument: ['schemaId' => 4, 'reason' => 'x']);
    }//end testAFailureIsLoggedAndContained()
}//end class
