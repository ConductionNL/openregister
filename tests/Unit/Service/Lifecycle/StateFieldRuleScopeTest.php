<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * StateFieldRuleScope::path directly: the schema path a refusal names, with
 * the state and the rule kind quoted so a dotted state name stays one segment.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleScope;
use PHPUnit\Framework\TestCase;

class StateFieldRuleScopeTest extends TestCase
{
    public function testPathQuotesStateAndKind(): void
    {
        $scope = new StateFieldRuleScope(state: 'in behandeling', kind: 'readOnly', properties: ['title' => ['readOnly' => true]]);

        $this->assertSame('x-openregister-lifecycle.states."in behandeling".fields."readOnly"', $scope->path());
        $this->assertSame(['title' => ['readOnly' => true]], $scope->properties);
    }

    public function testDottedStateStaysOneQuotedSegment(): void
    {
        $scope = new StateFieldRuleScope(state: 'fase.2', kind: 'required', properties: []);

        $this->assertSame('x-openregister-lifecycle.states."fase.2".fields."required"', $scope->path());
    }
}
