<?php

/**
 * Direct tests for lib/Db query filters, the declaration-checks event and FlowVersion's serialiser.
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
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Db\RuleRunFilter;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationCheckInterface;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * OutcomeFilter/QueryPage/RuleRunFilter::applyTo, SchemaDeclarationChecksEvent::add and FlowVersion::jsonSerialize.
 */
class DbFiltersAndSerialisersDirectTest extends TestCase
{
    /** @var list<string> */
    private array $calls = [];

    /**
     * A page sets limit and offset when given, and nothing otherwise.
     *
     * @return void
     */
    public function testQueryPageApplies(): void
    {
        (new QueryPage(limit: 20, offset: 40))->applyTo($this->builder());
        (new QueryPage(limit: null, offset: null))->applyTo($this->builder());

        self::assertSame(['max 20', 'first 40'], $this->calls);
    }//end testQueryPageApplies()

    /**
     * The outcome filter narrows by outcome when given, then pages.
     *
     * @return void
     */
    public function testOutcomeFilterApplies(): void
    {
        (new OutcomeFilter(outcome: 'failed', page: new QueryPage(limit: 5, offset: null)))->applyTo($this->builder());
        self::assertSame(['param failed', 'eq outcome', 'where', 'max 5'], $this->calls);

        $this->calls = [];
        (new OutcomeFilter())->applyTo($this->builder());
        self::assertSame([], $this->calls);
    }//end testOutcomeFilterApplies()

    /**
     * The rule-run filter narrows by verdict and a created window, dates as mutable datetimes.
     *
     * @return void
     */
    public function testRuleRunFilterApplies(): void
    {
        $since = new DateTime('2026-12-01T00:00:00+00:00');
        $until = new DateTime('2026-12-06T00:00:00+00:00');

        (new RuleRunFilter(verdict: 'pass', since: $since, until: $until))->applyTo($this->builder());
        self::assertSame(
            ['param pass', 'eq verdict', 'where', 'param 2026-12-01 datetime', 'gte created', 'where', 'param 2026-12-06 datetime', 'lte created', 'where'],
            $this->calls
        );

        $this->calls = [];
        (new RuleRunFilter(verdict: ''))->applyTo($this->builder());
        (new RuleRunFilter())->applyTo($this->builder());
        self::assertSame([], $this->calls);
    }//end testRuleRunFilterApplies()

    /**
     * Checks added to the event are kept in order.
     *
     * @return void
     */
    public function testDeclarationChecksEventAdd(): void
    {
        $event = new SchemaDeclarationChecksEvent();
        $a     = $this->createMock(SchemaDeclarationCheckInterface::class);
        $b     = $this->createMock(SchemaDeclarationCheckInterface::class);
        $event->add($a);
        $event->add($b);

        self::assertSame([$a, $b], $event->checks());
    }//end testDeclarationChecksEventAdd()

    /**
     * A flow version serialises its id first, then the declared fields in their JSON order.
     *
     * @return void
     */
    public function testFlowVersionSerialises(): void
    {
        $version = new FlowVersion();
        $version->setId(3);
        $version->setFlowUuid('f-1');
        $version->setVersion(2);
        $version->setStatus('published');
        $version->setPublishedAt(new DateTime('2026-12-06T10:00:00+00:00'));

        $json = $version->jsonSerialize();

        self::assertSame(
            ['id', 'flowUuid', 'version', 'semver', 'semverSource', 'status', 'definitionHash', 'owner', 'organisation',
                'publishedAt', 'publishedBy', 'deprecatedAt', 'created'],
            array_keys($json)
        );
        self::assertSame(3, $json['id']);
        self::assertSame('f-1', $json['flowUuid']);
        self::assertSame(2, $json['version']);
        self::assertSame('published', $json['status']);
        self::assertSame('2026-12-06T10:00:00+00:00', $json['publishedAt']);
        self::assertNull($json['created']);
    }//end testFlowVersionSerialises()

    /**
     * A query builder double that records what is applied.
     *
     * @return IQueryBuilder
     */
    private function builder(): IQueryBuilder
    {
        $expr = $this->createMock(IExpressionBuilder::class);
        foreach (['eq', 'gte', 'lte'] as $op) {
            $expr->method($op)->willReturnCallback(function (string $column) use ($op): string {
                $this->calls[] = $op.' '.$column;
                return $op;
            });
        }

        $qb = $this->createMock(IQueryBuilder::class);
        $qb->method('expr')->willReturn($expr);
        $qb->method('createNamedParameter')->willReturnCallback(function (mixed $value, mixed $type = null): string {
            if ($value instanceof DateTime) {
                $this->calls[] = 'param '.$value->format('Y-m-d').($type === IQueryBuilder::PARAM_DATETIME_MUTABLE ? ' datetime' : '');
                return ':p';
            }

            $this->calls[] = 'param '.$value;
            return ':p';
        });
        $qb->method('andWhere')->willReturnCallback(function () use ($qb): IQueryBuilder {
            $this->calls[] = 'where';
            return $qb;
        });
        $qb->method('setMaxResults')->willReturnCallback(function (?int $max) use ($qb): IQueryBuilder {
            $this->calls[] = 'max '.$max;
            return $qb;
        });
        $qb->method('setFirstResult')->willReturnCallback(function (int $first) use ($qb): IQueryBuilder {
            $this->calls[] = 'first '.$first;
            return $qb;
        });

        return $qb;
    }//end builder()
}//end class
