<?php

/**
 * Unit tests for ShippedAuditTrail: the rows the shipped-configuration guard writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\RowStoreInterface;
use OCA\OpenRegister\Service\ShippedBaseline\PartReset;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgrade;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeOptions;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeRun;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditTrail;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/schema-import/spec.md
 */
class ShippedAuditTrailTest extends TestCase
{
    /** @var array<int, AuditTrail> The rows written, in order. */
    private array $rows = [];

    private RowStoreInterface&MockObject $audit;

    private IUserSession&MockObject $session;

    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->rows  = [];
        $this->audit = $this->createMock(RowStoreInterface::class);
        $this->audit->method('insertAuditTrails')->willReturnCallback(
            function (array $entries): array {
                array_push($this->rows, ...$entries);
                return [];
            }
        );
        $this->session = $this->createMock(IUserSession::class);
        $this->logger  = $this->createMock(LoggerInterface::class);
    }

    private function trail(): ShippedAuditTrail
    {
        return new ShippedAuditTrail(audit: $this->audit, session: $this->session, logger: $this->logger);
    }

    private function upgrade(): SchemaUpgrade
    {
        return new SchemaUpgrade(
            slug: 'case',
            live: [],
            incoming: new ShippedDefinition(definition: [], app: 'procest', appVersion: '1.2.0')
        );
    }

    public function testHasActorOnlyWhenSomeoneIsSignedIn(): void
    {
        $this->session->method('getUser')->willReturnOnConsecutiveCalls(null, $this->createMock(IUser::class));

        $this->assertFalse($this->trail()->hasActor());
        $this->assertTrue($this->trail()->hasActor());
    }

    public function testAResetIsOneRowWithSchemaPathFromAndTo(): void
    {
        $this->trail()->recordPartReset(slug: 'case', reset: new PartReset(path: 'title', from: 'Local', to: 'Shipped'));

        $this->assertCount(1, $this->rows);
        $this->assertSame(ShippedAuditTrail::ACTION_RESET, $this->rows[0]->getAction());
        $this->assertSame(['schema' => 'case', 'path' => 'title', 'from' => 'Local', 'to' => 'Shipped'], $this->rows[0]->getChanged());
    }

    public function testAnAcceptedConflictIsADecidedRow(): void
    {
        $this->trail()->recordAcceptedConflict(slug: 'case', accepted: new PartReset(path: 'title', from: 'Local', to: 'Shipped'));

        $this->assertSame(ShippedAuditTrail::ACTION_DECIDED, $this->rows[0]->getAction());
        $this->assertSame(
            ['schema' => 'case', 'path' => 'title', 'decision' => 'accepted-shipped', 'from' => 'Local', 'to' => 'Shipped'],
            $this->rows[0]->getChanged()
        );
    }

    public function testUpstreamPathsAreOneRowEachAndCarryViaOnlyWhenGiven(): void
    {
        $trail = $this->trail();
        $trail->recordUpstream(upgrade: $this->upgrade(), paths: ['title', 7]);
        $trail->recordUpstream(upgrade: $this->upgrade(), paths: ['authorization'], via: 'reimport');

        $this->assertCount(3, $this->rows);
        $this->assertSame(
            ['schema' => 'case', 'path' => 'title', 'app' => 'procest', 'decision' => 'accept-shipped'],
            $this->rows[0]->getChanged()
        );
        $this->assertSame('7', $this->rows[1]->getChanged()['path']);
        $this->assertSame(
            ['schema' => 'case', 'path' => 'authorization', 'app' => 'procest', 'decision' => 'accept-shipped', 'via' => 'reimport'],
            $this->rows[2]->getChanged()
        );
    }

    public function testAppliedAuthorizationRecordsEachNewRootOnce(): void
    {
        $run    = new SchemaUpgradeRun(upgrade: $this->upgrade(), options: new SchemaUpgradeOptions(decisions: ['properties.b.authorization']));
        $result = [
            'applied' => [
                'authorization.read',
                'authorization.update',
                'properties.a.authorization.read',
                'properties.b.authorization',
                'properties.c.authorization.read',
                'title',
                'properties.d.authorizationNote',
            ],
            'replacedLocal' => ['properties.c.authorization'],
        ];

        $this->trail()->recordAppliedAuthorization(run: $run, result: $result);

        $paths = array_map(static fn (AuditTrail $row): string => $row->getChanged()['path'], $this->rows);
        $this->assertSame(['authorization', 'properties.a.authorization'], $paths);
        $this->assertSame('applied-shipped', $this->rows[0]->getChanged()['decision']);
    }

    public function testAStoreThatFailsIsLoggedAndNeverThrows(): void
    {
        $audit = $this->createMock(RowStoreInterface::class);
        $audit->method('insertAuditTrails')->willThrowException(new RuntimeException('disk full'));
        $this->logger->expects($this->once())->method('error')->with($this->stringContains('disk full'));

        $trail = new ShippedAuditTrail(audit: $audit, session: $this->session, logger: $this->logger);
        $trail->recordPartReset(slug: 'case', reset: new PartReset(path: 'title', from: 'a', to: 'b'));
    }
}
