<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Expanding the compact tool rows into function definitions, directly
 * (before only through the tool definition goldens).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Tool;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Mcp\Tool\AbstractTool;
use OCA\OpenRegister\Mcp\Tool\ObjectsTool;
use OCA\OpenRegister\Mcp\Tool\RegisterTool;
use OCA\OpenRegister\Mcp\Tool\ToolFunctionTable;
use OCA\OpenRegister\Tests\Unit\Tool\Fixtures\SchemaTool as OutsideSchemaTool;
use PHPUnit\Framework\TestCase;

class ToolFunctionTableTest extends TestCase
{
    private const ROW = [
        'list_objects',
        'objects',
        'list',
        'List the objects of a schema.',
        ['register' => ['string', 'Register id or slug'], 'limit' => ['integer', 'Page size']],
        ['register'],
    ];

    public function testARowBecomesAFunctionDefinition(): void
    {
        self::assertSame(
            [
                'name'        => 'list_objects',
                'subject'     => 'objects',
                'action'      => 'list',
                'description' => 'List the objects of a schema.',
                'parameters'  => [
                    'type'       => 'object',
                    'properties' => [
                        'register' => ['type' => 'string', 'description' => 'Register id or slug'],
                        'limit'    => ['type' => 'integer', 'description' => 'Page size'],
                    ],
                    'required'   => ['register'],
                ],
            ],
            ToolFunctionTable::definition(self::ROW)
        );
    }

    public function testARowWithoutParametersHasAnEmptyObjectSchema(): void
    {
        $definition = ToolFunctionTable::definition(['whoami', 'session', 'read', 'Who am I.', [], []]);

        self::assertSame(['type' => 'object', 'properties' => [], 'required' => []], $definition['parameters']);
    }

    public function testExpandKeepsOrderAndCount(): void
    {
        $definitions = ToolFunctionTable::expand([self::ROW, ['whoami', 'session', 'read', 'Who am I.', [], []]]);

        self::assertSame(['list_objects', 'whoami'], array_column($definitions, 'name'));
        self::assertSame([], ToolFunctionTable::expand([]));
    }
    public function testABuiltInToolReadsItsRowsFromTheFile(): void
    {
        $rows = ToolFunctionTable::rowsOf(RegisterTool::class, AbstractTool::class);

        self::assertCount(5, $rows);
        self::assertSame(['list_registers', 'register', 'list'], array_slice($rows[0], 0, 3));
    }

    public function testASubclassOfABuiltInToolGetsItsParentsRows(): void
    {
        $subclass = get_class(new class extends ObjectsTool {
            public function __construct()
            {
            }
        });

        self::assertSame(
            ToolFunctionTable::rowsOf(ObjectsTool::class, AbstractTool::class),
            ToolFunctionTable::rowsOf($subclass, AbstractTool::class)
        );
    }

    public function testAToolOutsideTheFileAnswersItsOwnConstant(): void
    {
        $rows = ToolFunctionTable::rowsOf(OutsideSchemaTool::class, AbstractTool::class);

        self::assertSame(['describe_thing'], array_column($rows, 0));
    }

    public function testTheBaseClassConstantIsNoDeclaration(): void
    {
        self::assertSame([], ToolFunctionTable::rowsOf(AbstractTool::class, AbstractTool::class));
    }
}
