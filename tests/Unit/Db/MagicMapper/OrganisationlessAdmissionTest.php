<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OrganisationlessAdmission::admit directly: an 'in' scope also admits rows
 * without an organisation, a 'none' scope admits only those, and every other
 * mode passes through untouched.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\OrganisationlessAdmission;
use PHPUnit\Framework\TestCase;

class OrganisationlessAdmissionTest extends TestCase
{
    public function testInBecomesInOrNullKeepingTheUuids(): void
    {
        $this->assertSame(
            ['mode' => 'in-or-null', 'uuids' => ['org-a', 'org-b']],
            OrganisationlessAdmission::admit(['mode' => 'in', 'uuids' => ['org-a', 'org-b']])
        );
    }

    public function testNoneBecomesNullOnlyWithNoUuids(): void
    {
        $this->assertSame(
            ['mode' => 'null-only', 'uuids' => []],
            OrganisationlessAdmission::admit(['mode' => 'none', 'uuids' => ['stale']])
        );
    }

    public function testOtherModesPassThrough(): void
    {
        $scopes = [
            ['mode' => 'all', 'uuids' => []],
            ['mode' => 'null-only', 'uuids' => []],
            ['mode' => 'in-or-null', 'uuids' => ['x']],
            ['uuids' => []],
        ];
        foreach ($scopes as $scope) {
            $this->assertSame($scope, OrganisationlessAdmission::admit($scope));
        }
    }
}
