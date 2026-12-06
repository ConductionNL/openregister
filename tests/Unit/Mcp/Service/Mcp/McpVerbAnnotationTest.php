<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One verb of the x-openregister-mcp annotation, checked directly (before
 * only through McpAnnotationValidator).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Mcp;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Mcp\Service\Mcp\McpVerbAnnotation;
use OCA\OpenRegister\Service\Capability\ToolReachLevels;
use PHPUnit\Framework\TestCase;

class McpVerbAnnotationTest extends TestCase
{
    private const PROPERTIES = ['title' => ['type' => 'string'], 'status' => ['type' => 'string']];

    /**
     * @param array<int, array{code: string, message: string}> $errors The errors a check returned.
     *
     * @return list<string>
     */
    private static function codes(array $errors): array
    {
        return array_column($errors, 'code');
    }

    public function testAWellFormedSearchVerbHasNoErrors(): void
    {
        $config = [
            'description'           => 'Zoek zaken.',
            'scope'                 => 'read',
            ToolReachLevels::REACH_KEY => ToolReachLevels::ORDER[0],
            'readOnlyHint'          => true,
            'filters'               => ['title', 'status'],
        ];

        self::assertSame([], (new McpVerbAnnotation('search', $config, self::PROPERTIES))->errors());
        self::assertSame([], (new McpVerbAnnotation('delete', [], self::PROPERTIES))->errors());
    }

    public function testAnUnknownVerbStopsBeforeTheConfigIsRead(): void
    {
        $errors = (new McpVerbAnnotation('purge', 'not-an-object', []))->errors();

        self::assertSame(['mcp-unknown-verb'], self::codes($errors));
        self::assertStringContainsString('"purge"', $errors[0]['message']);
        self::assertStringContainsString('search, get, create, update, delete', $errors[0]['message']);
    }

    public function testAVerbConfigMustBeAnObject(): void
    {
        self::assertSame(['mcp-bad-verb-config'], self::codes((new McpVerbAnnotation('get', true, []))->errors()));
    }

    public function testEveryBadKeyIsReportedInOrder(): void
    {
        $config = [
            'colour'                   => 'red',
            'description'              => 5,
            'scope'                    => 'admin',
            ToolReachLevels::REACH_KEY => 'galaxy',
            'destructiveHint'          => 'yes',
            'idempotentHint'           => 1,
        ];

        $errors = (new McpVerbAnnotation('update', $config, []))->errors();

        self::assertSame(
            ['mcp-unknown-key', 'mcp-bad-description', 'mcp-bad-scope', 'mcp-bad-reach', 'mcp-bad-hint', 'mcp-bad-hint'],
            self::codes($errors)
        );
        self::assertStringContainsString('"colour"', $errors[0]['message']);
        self::assertStringContainsString('`destructiveHint`', $errors[4]['message']);
        self::assertStringContainsString('`idempotentHint`', $errors[5]['message']);
    }

    public function testFiltersBelongToTheSearchVerbOnly(): void
    {
        $errors = (new McpVerbAnnotation('get', ['filters' => ['title']], self::PROPERTIES))->errors();

        self::assertSame(['mcp-filters-not-search'], self::codes($errors));
        self::assertStringContainsString('"get"', $errors[0]['message']);
    }

    public function testSearchFiltersMustBeAListOfKnownPropertyNames(): void
    {
        self::assertSame(
            ['mcp-bad-filters'],
            self::codes((new McpVerbAnnotation('search', ['filters' => 'title'], self::PROPERTIES))->errors())
        );

        $errors = (new McpVerbAnnotation('search', ['filters' => ['title', 3, 'owner']], self::PROPERTIES))->errors();

        self::assertSame(['mcp-bad-filters', 'mcp-unknown-filter-property'], self::codes($errors));
        self::assertStringContainsString('"owner"', $errors[1]['message']);
    }
}
