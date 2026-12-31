<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * ObjectSlugBackfillLedger::record (one audit entry for the table, the
 * table's cache evicted; a run larger than one audit entry holds is also
 * logged in parts; a failing audit write or eviction is logged, never
 * thrown) and CompanySearchFactory::search.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\SlugBackfill;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearch;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactory;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\ObjectCacheInvalidationInterface;
use OCA\OpenRegister\Service\Object\ObjectSlugBackfillLedger;
use OCA\OpenRegister\Service\Object\ObjectSlugChangeSet;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;

class ObjectSlugBackfillLedgerDirectTest extends TestCase
{
    /** @var list<array{string, string}> Logged level and message. */
    private array $logged = [];

    /** @var list<SlugBackfill> Audit entries written. */
    private array $backfills = [];

    /** @var list<array{string, ?int, ?int}> Cache evictions. */
    private array $evicted = [];

    private function ledger(bool $failing = false): ObjectSlugBackfillLedger
    {
        $trail = $this->createMock(AuditTrailMapperInterface::class);
        $trail->method('recordSlugBackfill')->willReturnCallback(
            function (SlugBackfill $backfill) use ($failing): AuditTrail {
                if ($failing === true) {
                    throw new RuntimeException('audit down');
                }
                $this->backfills[] = $backfill;
                return new AuditTrail();
            }
        );
        $cache = $this->createMock(ObjectCacheInvalidationInterface::class);
        $cache->method('invalidateForObjectChange')->willReturnCallback(
            function ($object, string $operation, ?int $registerId, ?int $schemaId) use ($failing): void {
                if ($failing === true) {
                    throw new RuntimeException('cache down');
                }
                $this->evicted[] = [$operation, $registerId, $schemaId];
            }
        );
        $logged = &$this->logged;
        $logger = new class($logged) extends AbstractLogger {
            public function __construct(private array &$logged)
            {
            }

            public function log($level, string|\Stringable $message, array $context=[]): void
            {
                $this->logged[] = [(string) $level, (string) $message];
            }
        };

        return new ObjectSlugBackfillLedger($cache, new AuditRecording($trail, $logger));
    }

    private function changes(int $count): ObjectSlugChangeSet
    {
        $register = new Register();
        $register->setId(3);
        $schema = new Schema();
        $schema->setId(7);
        $changes = [];
        for ($i = 0; $i < $count; $i++) {
            $changes[] = ['uuid' => 'obj-'.$i, 'from' => null, 'to' => 'zaak-'.$i];
        }
        return new ObjectSlugChangeSet($register, $schema, $changes, ['changed' => $count]);
    }

    public function testRecordAuditsTheTableAndEvictsItsCache(): void
    {
        $this->ledger()->record($this->changes(2));

        $this->assertCount(1, $this->backfills);
        $this->assertSame([3, 7], [$this->backfills[0]->target->register, $this->backfills[0]->target->schema]);
        $this->assertSame(['changed' => 2], $this->backfills[0]->summary);
        $this->assertCount(2, $this->backfills[0]->changes);
        $this->assertSame([['bulk_update', 3, 7]], $this->evicted);
        $this->assertSame([], $this->logged);
    }

    public function testALargeRunIsAlsoLoggedInParts(): void
    {
        $this->ledger()->record($this->changes(AuditTrailMapperInterface::SLUG_BACKFILL_MAX_CHANGES + 1));

        $this->assertCount(2, $this->logged);
        $this->assertSame('warning', $this->logged[0][0]);
        $this->assertStringContainsString('part 1 of 2', $this->logged[0][1]);
        $this->assertStringContainsString('part 2 of 2', $this->logged[1][1]);
        $this->assertStringContainsString('"zaak-1000"', $this->logged[1][1]);
        $this->assertCount(1, $this->backfills);
    }

    public function testFailuresAreLoggedNotThrown(): void
    {
        $this->ledger(true)->record($this->changes(1));

        $this->assertSame(['error', 'error'], array_column($this->logged, 0));
        $this->assertStringContainsString('Could not write the audit entry', $this->logged[0][1]);
        $this->assertStringContainsString('"zaak-0"', $this->logged[0][1]);
        $this->assertStringContainsString('Could not evict the cache', $this->logged[1][1]);
    }

    public function testCompanySearchFactory(): void
    {
        $search = (new CompanySearchFactory())->search('Conduction', 10, 2);

        $this->assertInstanceOf(CompanySearch::class, $search);
        $this->assertSame('Conduction', $search->text());
    }

    public function testAChangeListThatCannotBeEncodedIsNamedUnencodableInTheFailureLog(): void
    {
        $register = new Register();
        $register->setId(3);
        $schema = new Schema();
        $schema->setId(7);
        $changes = [['uuid' => 'obj-0', 'from' => null, 'to' => NAN]];

        $this->ledger(true)->record(new ObjectSlugChangeSet($register, $schema, $changes, ['changed' => 1]));

        $messages = array_column($this->logged, 1);
        $this->assertNotEmpty($messages);
        $this->assertStringEndsWith('audit down; changes: [unencodable]', $messages[0]);
    }
}
