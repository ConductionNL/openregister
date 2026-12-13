<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for four value carriers added without a test of their own:
 * the aggregation report's parsed request, a referenced field and a
 * referenced-row join of the query layer, and a NocoDB session. Each keeps
 * exactly what it is given, and the session's token is never echoed in a
 * stack trace argument list.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationReportSpec;
use OCA\OpenRegister\Service\Import\NocoDbSession;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\ReferencedRowJoin;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SensitiveParameter;

#[CoversClass(AggregationReportSpec::class)]
#[CoversClass(ReferencedField::class)]
#[CoversClass(ReferencedRowJoin::class)]
#[CoversClass(NocoDbSession::class)]
#[UsesClass(Schema::class)]
#[UsesClass(RelatedRowFilter::class)]
class QueryAndReportCarriersTest extends TestCase
{
    public function testAnAggregationReportSpecKeepsItsParsedParts(): void
    {
        $metrics = [['metric' => 'sum', 'field' => 'amount']];
        $having  = ['sum_amount' => ['gt' => 10.0]];

        $spec = new AggregationReportSpec(['status'], $metrics, $metrics, $having);

        self::assertSame(['status'], $spec->groupFields);
        self::assertSame($metrics, $spec->metrics);
        self::assertSame($metrics, $spec->entries);
        self::assertSame($having, $spec->having);

        $single = new AggregationReportSpec(['status'], null, [['metric' => 'count', 'field' => null]], []);
        self::assertNull($single->metrics);
        self::assertSame([], $single->having);
    }

    public function testAReferencedFieldNamesItsSchemaPropertyAndField(): void
    {
        $schema = new Schema();

        $field = new ReferencedField($schema, 'customer', 'name');

        self::assertSame($schema, $field->schema);
        self::assertSame(['customer', 'name'], [$field->property, $field->field]);
    }

    public function testAReferencedRowJoinKeepsItsFilterSchemaAliasAndJoinType(): void
    {
        $filter = new RelatedRowFilter('orders', 'customer', ['status' => 'open']);
        $schema = new Schema();

        $join = new ReferencedRowJoin($filter, $schema, 'r1', 'LEFT');

        self::assertSame($filter, $join->filter);
        self::assertSame($schema, $join->referenced);
        self::assertSame(['r1', 'LEFT'], [$join->alias, $join->joinType]);
    }

    public function testANocoDbSessionKeepsItsAddressBaseAndToken(): void
    {
        $session = new NocoDbSession('https://noco.example', 'p_base', 'secret-token');

        self::assertSame(['https://noco.example', 'p_base', 'secret-token'], [$session->address, $session->baseId, $session->token]);

        // The token is redacted from stack traces.
        $token = (new ReflectionMethod(NocoDbSession::class, '__construct'))->getParameters()[2];
        self::assertCount(1, $token->getAttributes(SensitiveParameter::class));
    }
}
