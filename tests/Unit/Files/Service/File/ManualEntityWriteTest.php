<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A manual-entity call writes its catalogue entry, relation rows and audit rows
 * in one transaction: it commits when every write succeeds, and rolls back on
 * any failure, passing a ManualEntityException through and wrapping anything
 * else as an internal error whose log line never carries the operator's value.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\FileChunkMatches;
use OCA\OpenRegister\Files\Service\File\ManualEntityAuditRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogueEntry;
use OCA\OpenRegister\Files\Service\File\ManualEntityRelationRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityRows;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityWrite;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ManualEntityWriteTest extends TestCase
{
    /** @var IDBConnection&MockObject */
    private IDBConnection $db;

    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    /** @var AuditRowInsertInterface&MockObject */
    private AuditRowInsertInterface $audit;

    /** @var list<string> */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->db = $this->createMock(IDBConnection::class);
        $this->db->method('beginTransaction')->willReturnCallback(function (): void {
            $this->calls[] = 'begin';
        });
        $this->db->method('commit')->willReturnCallback(function (): void {
            $this->calls[] = 'commit';
        });
        $this->db->method('rollBack')->willReturnCallback(function (): void {
            $this->calls[] = 'rollBack';
        });
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->audit  = $this->createMock(AuditRowInsertInterface::class);
    }

    private function request(): ManualEntityRequest
    {
        $actor = $this->createMock(IUser::class);
        $actor->method('getUID')->willReturn('ines');

        return new ManualEntityRequest(fileId: 42, value: 'Maria Bakker', type: 'PERSON', actor: $actor);
    }

    private function write(GdprEntityMapperInterface $entities): ManualEntityWrite
    {
        return new ManualEntityWrite(
            db: $this->db,
            logger: $this->logger,
            catalogueEntry: new ManualEntityCatalogueEntry(gdprEntityMapper: $entities),
            rows: new ManualEntityRows(
                relations: new ManualEntityRelationRows(
                    entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
                    personCapacity: null
                ),
                audit: new ManualEntityAuditRows(auditTrailMapper: $this->audit),
            ),
        );
    }

    private function existingEntity(): GdprEntityMapperInterface
    {
        $entities = $this->createMock(GdprEntityMapperInterface::class);
        $entities->method('findOneInOrganisation')->willReturn(new GdprEntity());
        return $entities;
    }

    public function testEveryWriteSucceedsAndTheTransactionCommits(): void
    {
        $audited = [];
        $this->audit->method('insert')->willReturnCallback(static function (AuditTrail $row) use (&$audited): AuditTrail {
            $audited[] = $row->getAction();
            return $row;
        });

        $result = $this->write($this->existingEntity())
            ->persistMatches($this->request(), new FileChunkMatches(matches: [], organisation: 'org-1'));

        $this->assertSame(['begin', 'commit'], $this->calls);
        $this->assertFalse($result->entityWasNew);
        $this->assertSame(0, $result->matchesSkipped);
        $this->assertSame(['entity_relations_batch_create'], $audited);
    }

    public function testAManualEntityExceptionRollsBackAndPassesThrough(): void
    {
        $refusal = new ManualEntityException(ManualEntityException::REASON_FORBIDDEN, 'no');
        $this->audit->method('insert')->willThrowException($refusal);
        $this->logger->expects($this->never())->method('error');

        try {
            $this->write($this->existingEntity())
                ->persistMatches($this->request(), new FileChunkMatches(matches: [], organisation: 'org-1'));
            $this->fail('The refusal must pass through.');
        } catch (ManualEntityException $e) {
            $this->assertSame($refusal, $e);
        }

        $this->assertSame(['begin', 'rollBack'], $this->calls);
    }

    public function testAnyOtherFailureRollsBackAndIsWrappedWithoutTheValueInTheLog(): void
    {
        $cause    = new RuntimeException('insert of Maria Bakker failed', 5);
        $entities = $this->createMock(GdprEntityMapperInterface::class);
        $entities->method('findOneInOrganisation')->willThrowException($cause);

        $logged = [];
        $this->logger->expects($this->once())
            ->method('error')
            ->willReturnCallback(static function (string $message, array $context) use (&$logged): void {
                $logged = $context;
            });

        try {
            $this->write($entities)->persistMatches($this->request(), new FileChunkMatches(matches: [], organisation: 'org-1'));
            $this->fail('The failure must be wrapped.');
        } catch (ManualEntityException $e) {
            $this->assertSame(ManualEntityException::REASON_INTERNAL_ERROR, $e->getReason());
            $this->assertSame($cause, $e->getPrevious());
        }

        $this->assertSame(['begin', 'rollBack'], $this->calls);
        $this->assertSame(42, $logged['fileId']);
        $this->assertSame('ines', $logged['actor']);
        $this->assertSame(RuntimeException::class, $logged['errorClass']);
        $this->assertSame(5, $logged['errorCode']);
        $this->assertStringNotContainsString('Maria Bakker', json_encode($logged));
    }
}
