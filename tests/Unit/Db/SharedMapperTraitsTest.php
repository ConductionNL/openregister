<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the shared Db traits no test named, through one host
 * mapper and one host entity over the recording query builder: the
 * per-object link reads, counts and deletes (by object_uuid, newest link
 * first), the run-scoped deletes (by run, and orphans whose run is gone),
 * the object-plus-key link lookup and delete, newest-first paging with a
 * plain count, the organisation field (marked updated), and the status
 * vocabulary check (empty and unknown refused, strict match).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- host classes for the traits under test.

use OCA\OpenRegister\Db\CountLinksByObjectUuidTrait;
use OCA\OpenRegister\Db\DeleteByObjectTrait;
use OCA\OpenRegister\Db\DeleteLinksByObjectUuidTrait;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\FindAllNewestFirstTrait;
use OCA\OpenRegister\Db\FindLinksByObjectUuidTrait;
use OCA\OpenRegister\Db\LinkColumn;
use OCA\OpenRegister\Db\ObjectKeyLinkTrait;
use OCA\OpenRegister\Db\OrganisationFieldTrait;
use OCA\OpenRegister\Db\RunScopedRowsTrait;
use OCA\OpenRegister\Db\StatusVocabularyTrait;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A mapper that carries every shared link/run/paging trait.
 */
final class SharedTraitsHostMapper extends QBMapper
{
    use CountLinksByObjectUuidTrait;
    use DeleteByObjectTrait;
    use DeleteLinksByObjectUuidTrait;
    use FindAllNewestFirstTrait;
    use FindLinksByObjectUuidTrait;
    use ObjectKeyLinkTrait;
    use RunScopedRowsTrait;

    public function __construct(IDBConnection $db)
    {
        parent::__construct($db, 'host_links', EmailLink::class);
    }

    public function link(string $objectUuid, LinkColumn $key): ?Entity
    {
        return $this->findObjectLink(objectUuid: $objectUuid, key: $key);
    }

    public function unlink(string $objectUuid, LinkColumn $key): int
    {
        return $this->deleteObjectLinks(objectUuid: $objectUuid, key: $key);
    }
}

/**
 * An entity with an organisation field and a status vocabulary.
 */
final class SharedTraitsHostEntity extends Entity
{
    use OrganisationFieldTrait;
    use StatusVocabularyTrait;

    public const STATUS_VOCABULARY = ['concept', 'published'];

    /**
     * The owning organisation.
     *
     * @var string|null
     */
    protected ?string $organisation = null;
}

class SharedMapperTraitsTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function mapper(): SharedTraitsHostMapper
    {
        $this->queryLog       = [];
        $this->builderCount   = 0;
        $this->parameterCount = 0;
        $db = $this->createMock(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        return new SharedTraitsHostMapper($db);
    }

    private function log(): string
    {
        return implode("\n", $this->queryLog);
    }

    public function testLinksOfAnObjectAreReadNewestFirst(): void
    {
        $this->queuedRows = [[['id' => 2, 'object_uuid' => 'o-1'], ['id' => 1, 'object_uuid' => 'o-1']]];
        $links = $this->mapper()->findByObjectUuid('o-1');
        self::assertCount(2, $links);
        self::assertStringContainsString("#1 param :p1 = o-1, 2\n#1 expr.eq(object_uuid, :p1, NULL)", $this->log());
        self::assertStringContainsString('#1 orderBy(linked_at, DESC)', $this->log());
    }

    public function testLinksOfAnObjectAreCounted(): void
    {
        $this->queuedRows = [[['COUNT(*)' => '4']]];
        self::assertSame(4, $this->mapper()->countByObjectUuid('o-1'));
        self::assertStringContainsString('#1 select(COUNT(*))', $this->log());
        self::assertStringContainsString('expr.eq(object_uuid, :p1, NULL)', $this->log());
    }

    public function testBothObjectDeletesRemoveOnlyThatObjectsRows(): void
    {
        foreach (['deleteByObjectUuid', 'deleteByObject'] as $method) {
            $mapper = $this->mapper();
            self::assertSame(1, $mapper->$method('o-9'));
            self::assertSame(
                "#1 delete(host_links, NULL)\n#1 param :p1 = o-9, 2\n#1 expr.eq(object_uuid, :p1, NULL)\n"
                ."#1 where(eq(object_uuid, :p1, NULL))\n#1 executeStatement()",
                $this->log(),
                $method
            );
        }
    }

    public function testRunScopedRowsAreDeletedByRunAndAsOrphans(): void
    {
        $mapper = $this->mapper();
        $mapper->deleteByRun('run-1');
        self::assertStringContainsString('expr.eq(run_uuid, :p1, NULL)', $this->log());

        $mapper = $this->mapper();
        $mapper->deleteOrphans();
        $log = $this->log();
        self::assertStringContainsString("#1 select(uuid)\n#1 from(openregister_flow_runs, NULL)", $log);
        self::assertStringContainsString('#2 delete(host_links, NULL)', $log);
        self::assertStringContainsString('#2 where(run_uuid NOT IN ((subquery #1)))', $log);
    }

    public function testAnObjectLinkIsFoundByObjectAndKeyOrNull(): void
    {
        $this->queuedRows = [[['id' => 5, 'object_uuid' => 'o-1']]];
        $mapper = $this->mapper();
        self::assertInstanceOf(EmailLink::class, $mapper->link('o-1', new LinkColumn('mail_id', 42)));
        $log = $this->log();
        self::assertStringContainsString('expr.eq(object_uuid, :p1, NULL)', $log);
        self::assertStringContainsString("#1 param :p2 = 42, 1\n#1 expr.eq(mail_id, :p2, NULL)\n#1 andWhere(eq(mail_id, :p2, NULL))", $log);

        self::assertNull($this->mapper()->link('o-1', new LinkColumn('mail_id', 43)));
    }

    public function testObjectLinksAreDeletedByObjectAndKey(): void
    {
        self::assertSame(1, $this->mapper()->unlink('o-1', new LinkColumn('account', 'a-1')));
        $log = $this->log();
        self::assertStringContainsString('#1 delete(host_links, NULL)', $log);
        self::assertStringContainsString('#1 where(eq(object_uuid, :p1, NULL))', $log);
        self::assertStringContainsString('#1 andWhere(eq(account, :p2, NULL))', $log);
    }

    public function testAllRowsArePagedNewestFirstAndCounted(): void
    {
        $this->mapper()->findAll(25, 50);
        $log = $this->log();
        self::assertStringContainsString('#1 orderBy(created, DESC)', $log);
        self::assertStringContainsString('#1 setMaxResults(25)', $log);
        self::assertStringContainsString('#1 setFirstResult(50)', $log);

        $this->queuedRows = [[['COUNT(*)' => 7]]];
        self::assertSame(7, $this->mapper()->countAll());
        self::assertStringNotContainsString('where(', $this->log());
    }

    public function testTheOrganisationFieldIsKeptAndMarkedUpdated(): void
    {
        $entity = new SharedTraitsHostEntity();
        self::assertNull($entity->getOrganisation());
        $entity->setOrganisation('org-1');
        self::assertSame('org-1', $entity->getOrganisation());
        self::assertArrayHasKey('organisation', $entity->getUpdatedFields());
    }

    /**
     * @return array<string, array{?string, bool}>
     */
    public static function statuses(): array
    {
        return [
            'known'        => ['published', true],
            'other known'  => ['concept', true],
            'unknown'      => ['retired', false],
            'wrong case'   => ['Published', false],
            'empty'        => ['', false],
            'null'         => [null, false],
        ];
    }

    #[DataProvider('statuses')]
    public function testOnlyAVocabularyStatusIsValid(?string $status, bool $valid): void
    {
        self::assertSame($valid, SharedTraitsHostEntity::isValidStatus($status));
    }
}
