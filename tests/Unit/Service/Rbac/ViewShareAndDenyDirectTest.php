<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for RBAC methods no test called before:
 * ViewShareResolver::changedFields (an update names only the fields whose
 * value really changes: text and flags compared loosely, shares compared as
 * a set of readable shares, other values with their keys sorted) and
 * DenyResolver::entriesFor and ::denyBlock.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\ViewShareResolver;
use PHPUnit\Framework\TestCase;

class ViewShareAndDenyDirectTest extends TestCase
{
    private const VIEW = [
        'name'        => 'Open zaken',
        'description' => null,
        'owner'       => 'ines',
        'isPublic'    => false,
        'isDefault'   => 0,
        'sharedWith'  => [['group' => 'team-a', 'mode' => 'read'], ['user' => 'anneli', 'mode' => 'write']],
        'query'       => ['filters' => ['status' => 'open'], 'order' => ['created' => 'desc']],
    ];

    public function testAnUpdateThatChangesNothingNamesNoField(): void
    {
        $update = [
            'name'        => 'Open zaken',
            'description' => '',
            'isPublic'    => 0,
            'isDefault'   => false,
            'sharedWith'  => json_encode([['user' => ' anneli ', 'mode' => 'write'], ['group' => 'team-a', 'mode' => 'read']]),
            'query'       => ['order' => ['created' => 'desc'], 'filters' => ['status' => 'open']],
        ];

        self::assertSame([], (new ViewShareResolver())->changedFields($update, self::VIEW));
    }

    public function testOnlyTheFieldsThatChangeAreNamedWithTheirNewValue(): void
    {
        $update = [
            'name'       => 'Alle zaken',
            'owner'      => 'ines',
            'isPublic'   => true,
            'sharedWith' => [['group' => 'team-a', 'mode' => 'write'], ['user' => 'anneli', 'mode' => 'write']],
            'query'      => ['filters' => ['status' => 'closed'], 'order' => ['created' => 'desc']],
            'columns'    => ['naam'],
        ];

        self::assertSame(
            [
                'name'       => 'Alle zaken',
                'isPublic'   => true,
                'sharedWith' => $update['sharedWith'],
                'query'      => $update['query'],
                'columns'    => ['naam'],
            ],
            (new ViewShareResolver())->changedFields($update, self::VIEW)
        );
    }

    public function testUnreadableSharesCountAsNoShare(): void
    {
        $view = ['sharedWith' => [['group' => 'team-a', 'mode' => 'read']]];
        $same = [
            'sharedWith' => [
                ['group' => 'team-a', 'mode' => 'read'],
                ['group' => 'g', 'user' => 'u', 'mode' => 'read'],
                ['group' => 'x', 'mode' => 'admin'],
                'junk',
            ],
        ];
        $gone = ['sharedWith' => 'not json'];

        self::assertSame([], (new ViewShareResolver())->changedFields($same, $view));
        self::assertSame($gone, (new ViewShareResolver())->changedFields($gone, $view));
        self::assertSame([], (new ViewShareResolver())->changedFields($gone, []));
    }

    public function testTheListOrderOfOtherValuesStillCounts(): void
    {
        self::assertSame(
            ['columns' => ['b', 'a']],
            (new ViewShareResolver())->changedFields(['columns' => ['b', 'a']], ['columns' => ['a', 'b']])
        );
    }

    public function testTheDenyEntriesOfOneAction(): void
    {
        $resolver = new DenyResolver();
        $block    = [
            'read' => ['group-x'],
            'deny' => ['read' => ['a' => ['group' => 'interns'], 'b' => ['user' => 'piet']], 'update' => 'not a list'],
        ];

        self::assertSame([['group' => 'interns'], ['user' => 'piet']], $resolver->entriesFor($block, 'read'));
        self::assertSame([], $resolver->entriesFor($block, 'update'));
        self::assertSame([], $resolver->entriesFor($block, 'delete'));
        self::assertSame([], $resolver->entriesFor(null, 'read'));
        self::assertSame([], $resolver->entriesFor(['deny' => 'all'], 'read'));
        self::assertSame($block['deny'], $resolver->denyBlock($block));
        self::assertSame([], $resolver->denyBlock(['read' => []]));
    }
}
