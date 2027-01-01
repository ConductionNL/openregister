<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A grouped section whose groupBy is a relation path counts the rows per value
 * of the related object's field: keys sorted, `unknown` last, a count only.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(ReportRelationGroups::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportRelationGroupsTest extends TestCase
{
    /** @var array<string, mixed> What the reader and the paths were asked. */
    private array $asked = [];

    /**
     * The class over a reader that holds `$rows` and paths that return `$filled`.
     *
     * @param array<int, array<string, mixed>> $rows    The source objects.
     * @param array<int, array<string, mixed>> $filled The same objects with the path filled in.
     *
     * @return ReportRelationGroups
     */
    private function subject(array $rows, array $filled): ReportRelationGroups
    {
        $register = new Register();
        $schema   = new Schema();

        $reader = $this->createMock(ReportRowReader::class);
        $reader->method('pair')->willReturnCallback(
            function (string $registerRef, string $schemaRef) use ($register, $schema): array {
                $this->asked['pair'] = [$registerRef, $schemaRef];
                return [$register, $schema];
            }
        );
        $reader->method('rows')->willReturnCallback(
            function (Register $register, Schema $schema, array $filter, array $fields) use ($rows): \Generator {
                $this->asked['filter'] = $filter;
                $this->asked['fields'] = $fields;
                yield from $rows;
            }
        );

        $paths = $this->createMock(ReportRelationPaths::class);
        $paths->method('sourceFields')->willReturnCallback(
            function (array $fields): array {
                $this->asked['sourceFields'] = $fields;
                return ['owner'];
            }
        );
        $paths->method('fill')->willReturnCallback(
            function (ReportRelationSource $source, array $rows) use ($filled): array {
                $this->asked['relationPaths'] = $source->paths();
                $this->asked['rowsFilled'] = $rows;
                return $filled;
            }
        );

        return new ReportRelationGroups($reader, $paths);
    }

    private function call(array $section = []): array
    {
        return [
            'section' => array_merge(['groupBy' => 'owner.name'], $section),
            'filter'  => ['status' => 'open'],
        ];
    }

    private function source(): ReportSectionSource
    {
        return new ReportSectionSource(
            template: ['dataSource' => ['register' => 'hr', 'schema' => 'employees']],
            section: []
        );
    }

    public function testOnlyARelationPathIsGroupedHere(): void
    {
        $schema = new Schema();
        $schema->setProperties(['owner' => ['type' => 'object', '$ref' => '#/components/schemas/person'], 'status' => ['type' => 'string']]);

        $this->assertTrue(ReportRelationGroups::groupsBy('owner.name', $schema));
        $this->assertTrue(ReportRelationGroups::groupsBy('owner.address.city', $schema));
        $this->assertFalse(ReportRelationGroups::groupsBy('status', $schema));
        $this->assertFalse(ReportRelationGroups::groupsBy('@self.owner', $schema));
        $this->assertFalse(ReportRelationGroups::groupsBy('_created.at', $schema));
        $this->assertFalse(ReportRelationGroups::groupsBy('.name', $schema));
        $this->assertFalse(ReportRelationGroups::groupsBy('owner.', $schema));
    }

    public function testRowsAreCountedPerRelatedValueWithKeysSorted(): void
    {
        $filled = [
            ['owner.name' => 'Zoe'],
            ['owner.name' => 'Anna'],
            ['owner.name' => 'Zoe'],
            ['owner.name' => 'Zoe'],
        ];

        $data = $this->subject(rows: [['id' => 1]], filled: $filled)->groups($this->source(), $this->call());

        $this->assertSame([['key' => 'Anna', 'value' => 1], ['key' => 'Zoe', 'value' => 3]], $data);
    }

    public function testRowsWithoutAReadableValueCountUnderUnknownLast(): void
    {
        $filled = [
            ['owner.name' => null],
            ['owner.name' => 'Anna'],
            ['id' => 3],
            ['owner.name' => ''],
            ['owner.name' => ['a', 'b']],
            ['owner.name' => 'Bob'],
        ];

        $data = $this->subject(rows: [], filled: $filled)->groups($this->source(), $this->call());

        $this->assertSame(
            [['key' => 'Anna', 'value' => 1], ['key' => 'Bob', 'value' => 1], ['key' => 'unknown', 'value' => 4]],
            $data
        );
    }

    public function testBooleanAndNumericValuesAreGroupsOfTheirOwn(): void
    {
        $filled = [
            ['owner.name' => true],
            ['owner.name' => false],
            ['owner.name' => false],
            ['owner.name' => 7],
            ['owner.name' => 0],
        ];

        $data = $this->subject(rows: [], filled: $filled)->groups($this->source(), $this->call());

        $this->assertSame(
            [
                ['key' => '0', 'value' => 1],
                ['key' => '7', 'value' => 1],
                ['key' => 'false', 'value' => 2],
                ['key' => 'true', 'value' => 1],
            ],
            $data
        );
    }

    public function testNoRowsGiveNoGroups(): void
    {
        $this->assertSame([], $this->subject(rows: [], filled: [])->groups($this->source(), $this->call()));
    }

    public function testTheRowsAreReadWithTheSectionsFilterAndTheRelationOfThePath(): void
    {
        $rows = [['id' => 1, 'owner' => 'o-1']];
        $this->subject(rows: $rows, filled: [])->groups($this->source(), $this->call());

        $this->assertSame(['hr', 'employees'], $this->asked['pair']);
        $this->assertSame(['status' => 'open'], $this->asked['filter']);
        $this->assertSame(['owner.name'], $this->asked['sourceFields']);
        $this->assertSame(['owner'], $this->asked['fields']);
        $this->assertSame($rows, $this->asked['rowsFilled']);
        $this->assertSame(['owner' => ['owner.name' => 'name']], $this->asked['relationPaths']);
    }

    public function testACountMetricIsAccepted(): void
    {
        $data = $this->subject(rows: [], filled: [['owner.name' => 'Anna']])
            ->groups($this->source(), $this->call(['metric' => 'count']));

        $this->assertSame([['key' => 'Anna', 'value' => 1]], $data);
    }

    public function testAFieldMetricWithoutAFieldIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('needs a plain "field" of its own objects');

        $this->subject(rows: [], filled: [])->groups($this->source(), $this->call(['metric' => 'sum']));
    }

    public function testAnUnknownMetricIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('supports the metrics count, sum, avg, min and max');

        $this->subject(rows: [], filled: [])->groups($this->source(), $this->call(['metric' => 'median']));
    }
}
