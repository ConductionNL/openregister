<?php

/**
 * Direct tests for small lib/Db carriers whose public methods no test called.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowDefinition;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Db\OriginalCustody;
use OCA\OpenRegister\Db\ProcessingLog\ProcessingLogSubject;
use OCA\OpenRegister\Db\RedactionReviewMark;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\TypedFieldsJson;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * FlowDefinition, OriginalCustody and RedactionReviewMark serialisers, SchemaRun::isActive, IdCursor::after,
 * ProcessingLogSubject::isOpen and TypedFieldsJson::pick.
 */
class DbSmallCarriersDirectTest extends TestCase
{
    /**
     * A flow definition decodes its JSON; blank or non-object JSON decodes to nothing.
     *
     * @return void
     */
    public function testFlowDefinitionDecodedAndSerialised(): void
    {
        $definition = new FlowDefinition();
        self::assertSame([], $definition->decoded());
        $definition->setDefinition('  ');
        self::assertSame([], $definition->decoded());
        $definition->setDefinition('"text"');
        self::assertSame([], $definition->decoded());

        $definition->setId(4);
        $definition->setHash('abc');
        $definition->setFlowUuid('f-1');
        $definition->setDefinition('{"nodes":[{"id":"n1"}]}');
        $definition->setCreated(new DateTime('2026-12-06T10:00:00+00:00'));

        self::assertSame(
            [
                'id' => 4,
                'hash' => 'abc',
                'flowUuid' => 'f-1',
                'definition' => ['nodes' => [['id' => 'n1']]],
                'created' => '2026-12-06T10:00:00+00:00',
            ],
            $definition->jsonSerialize()
        );
        self::assertNull((new FlowDefinition())->jsonSerialize()['created']);
    }//end testFlowDefinitionDecodedAndSerialised()

    /**
     * Original custody serialises every column, dates as ATOM.
     *
     * @return void
     */
    public function testOriginalCustodySerialises(): void
    {
        $custody = new OriginalCustody();
        $custody->setId(1);
        $custody->setOriginalFileId(10);
        $custody->setCopyFileId(11);
        $custody->setObjectUuid('u-1');
        $custody->setRetention('P7Y');
        $custody->setPublishedAt(new DateTime('2026-12-01T00:00:00+00:00'));
        $custody->setDeleteAfter(new DateTime('2033-12-01T00:00:00+00:00'));
        $custody->setOutcomeReason('kept');

        self::assertSame(
            [
                'id' => 1,
                'originalFileId' => 10,
                'copyFileId' => 11,
                'objectUuid' => 'u-1',
                'retention' => 'P7Y',
                'publishedAt' => '2026-12-01T00:00:00+00:00',
                'deleteAfter' => '2033-12-01T00:00:00+00:00',
                'status' => 'scheduled',
                'outcomeAt' => null,
                'outcomeReason' => 'kept',
            ],
            $custody->jsonSerialize()
        );
    }//end testOriginalCustodySerialises()

    /**
     * A redaction review mark serialises who checked which run, and when.
     *
     * @return void
     */
    public function testRedactionReviewMarkSerialises(): void
    {
        $mark = new RedactionReviewMark();
        $mark->setId(2);
        $mark->setFileId(20);
        $mark->setRunFingerprint('fp');
        $mark->setCheckedBy('sanne');
        $mark->setCheckedAt(new DateTime('2026-12-06T08:00:00+00:00'));

        self::assertSame(
            ['id' => 2, 'fileId' => 20, 'runFingerprint' => 'fp', 'checkedBy' => 'sanne', 'checkedAt' => '2026-12-06T08:00:00+00:00'],
            $mark->jsonSerialize()
        );
        self::assertNull((new RedactionReviewMark())->jsonSerialize()['checkedAt']);
    }//end testRedactionReviewMarkSerialises()

    /**
     * Draft, previewed and running runs are active; finished ones are not.
     *
     * @return void
     */
    public function testSchemaRunIsActive(): void
    {
        $run = new SchemaRun();
        foreach (['draft' => true, 'previewed' => true, 'running' => true, 'completed' => false, 'failed' => false, 'rolled-back' => false] as $state => $active) {
            $run->setState($state);
            self::assertSame($active, $run->isActive(), $state);
        }
    }//end testSchemaRunIsActive()

    /**
     * The cursor's condition is id greater than the last id, bound as an integer.
     *
     * @return void
     */
    public function testIdCursorAfter(): void
    {
        $expr = $this->createMock(IExpressionBuilder::class);
        $expr->expects(self::once())->method('gt')->with('id', ':after')->willReturn('id > :after');
        $qb = $this->createMock(IQueryBuilder::class);
        $qb->method('expr')->willReturn($expr);
        $qb->expects(self::once())->method('createNamedParameter')->with(17, IQueryBuilder::PARAM_INT)->willReturn(':after');

        self::assertSame('id > :after', (new IdCursor(afterId: 17, limit: 50))->after($qb));
    }//end testIdCursorAfter()

    /**
     * A subject is open only when neither type nor value narrows it.
     *
     * @return void
     */
    public function testProcessingLogSubjectIsOpen(): void
    {
        self::assertTrue((new ProcessingLogSubject())->isOpen());
        self::assertFalse((new ProcessingLogSubject(type: 'bsn'))->isOpen());
        self::assertFalse((new ProcessingLogSubject(value: '123'))->isOpen());
        self::assertFalse((new ProcessingLogSubject(type: 'bsn', value: '123'))->isOpen());
    }//end testProcessingLogSubjectIsOpen()

    /**
     * pick keeps the named fields in order, dates as ISO 8601, missing ones as null.
     *
     * @return void
     */
    public function testTypedFieldsJsonPick(): void
    {
        $json = (new \ReflectionClass(TypedFieldsJson::class))->newInstanceWithoutConstructor();

        self::assertSame(
            ['b' => '2026-12-06T10:00:00+00:00', 'a' => 1, 'missing' => null],
            $json->pick(['a' => 1, 'b' => new DateTimeImmutable('2026-12-06T10:00:00+00:00'), 'c' => 3], ['b', 'a', 'missing'])
        );
    }//end testTypedFieldsJsonPick()
}//end class
