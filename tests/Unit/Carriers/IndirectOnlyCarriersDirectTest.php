<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct construction of six carriers that tests only reached through their
 * callers (cache/or-indirect-only-remaining-2026-12-06T1040): McpToolTitle is a
 * method-only attribute that reads back from a method, AggregationRun starts
 * with an empty filter that stays writable, and RetentionDependantPlace,
 * RelatedRowBoundCondition, FragmentDeclarations and ScheduledReportExportQuery
 * hand back what they were given, read-only.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Carriers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Attribute;
use Error;
use OCA\OpenRegister\BackgroundJob\Support\RetentionDependantPlace;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\Attribute\McpToolTitle;
use OCA\OpenRegister\Search\Controller\Support\AggregationRun;
use OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations;
use OCA\OpenRegister\Service\Query\RelatedRowBoundCondition;
use OCA\OpenRegister\Service\Query\RelatedRowComparison;
use OCA\OpenRegister\Service\ScheduledReportExportQuery;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class IndirectOnlyCarriersDirectTest extends TestCase
{
    #[McpToolTitle('List the objects of a schema')]
    public function annotatedTool(): void
    {
    }

    public function testMcpToolTitleIsAMethodAttributeThatReadsBack(): void
    {
        $method = (new ReflectionClass($this))->getMethod('annotatedTool');
        $found  = $method->getAttributes(McpToolTitle::class);

        $this->assertCount(1, $found);
        $this->assertSame('List the objects of a schema', $found[0]->newInstance()->title);

        $declared = (new ReflectionClass(McpToolTitle::class))->getAttributes(Attribute::class)[0]->newInstance();
        $this->assertSame(Attribute::TARGET_METHOD, $declared->flags);
    }

    public function testAggregationRunStartsWithAnEmptyWritableFilter(): void
    {
        $run = new AggregationRun('zaken', 'zaak');
        $this->assertSame('zaken', $run->register);
        $this->assertSame('zaak', $run->schema);
        $this->assertNull($run->schemaEntity);
        $this->assertSame([], $run->filter);

        $run->filter = ['status' => 'open'];
        $this->assertSame(['status' => 'open'], $run->filter);

        $schema = new Schema();
        $this->assertSame($schema, (new AggregationRun('5', '9', $schema))->schemaEntity);

        $this->expectException(Error::class);
        $run->register = 'other';
    }

    public function testRetentionDependantPlaceHandsBackItsPlace(): void
    {
        $register = new Register();
        $schema   = new Schema();
        $place    = new RetentionDependantPlace('uuid-1', 'parentCase', $register, $schema);

        $this->assertSame('uuid-1', $place->sourceUuid);
        $this->assertSame('parentCase', $place->relation);
        $this->assertSame($register, $place->register);
        $this->assertSame($schema, $place->schema);
    }

    public function testRelatedRowBoundConditionKeepsAnyValueAndIsReadOnly(): void
    {
        $condition = new RelatedRowBoundCondition('r.status', ':status0', new RelatedRowComparison('IN', ['open', 'new']));
        $this->assertSame('r.status', $condition->left);
        $this->assertSame(':status0', $condition->placeholder);
        $this->assertSame('IN', $condition->operator);
        $this->assertSame(['open', 'new'], $condition->value);
        $this->assertNull((new RelatedRowBoundCondition('r.x', ':x', new RelatedRowComparison('IS', null)))->value);

        $this->expectException(Error::class);
        $condition->operator = '=';
    }

    public function testFragmentDeclarationsKeepPrefixAndKeysInOrder(): void
    {
        $fragment = new FragmentDeclarations('kvk-', ['b' => 1, 'a' => 2]);
        $this->assertSame('kvk-', $fragment->prefix);
        $this->assertSame(['b' => 1, 'a' => 2], $fragment->keys);

        $this->expectException(Error::class);
        $fragment->prefix = 'other-';
    }

    public function testScheduledReportExportQueryCarriesAnOptionalSchema(): void
    {
        $register = new Register();
        $owner    = $this->createMock(IUser::class);

        $query = new ScheduledReportExportQuery($register, null, ['status' => 'open'], $owner);
        $this->assertSame($register, $query->register);
        $this->assertNull($query->schema);
        $this->assertSame(['status' => 'open'], $query->filters);
        $this->assertSame($owner, $query->owner);

        $schema = new Schema();
        $this->assertSame($schema, (new ScheduledReportExportQuery($register, $schema, [], $owner))->schema);
    }
}
