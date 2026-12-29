<?php

/**
 * Tests for the state of one allOf flattening.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

use Error;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\FlattenState;
use PHPUnit\Framework\TestCase;

/**
 * A fresh state starts at depth 0 with no notices, keeps its scope fixed, and carries depth and notices across calls.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class FlattenStateTest extends TestCase
{

    /**
     * A new state holds the document it was given, at depth 0, with no notices.
     *
     * @return void
     */
    public function testStartsAtDepthZeroWithoutNotices(): void
    {
        $scope = ['$defs' => ['Address' => ['type' => 'object']], 'allOf' => [['$ref' => '#/$defs/Address']]];
        $state = new FlattenState(scope: $scope);

        self::assertSame(expected: $scope, actual: $state->scope);
        self::assertSame(expected: 0, actual: $state->depth);
        self::assertSame(expected: [], actual: $state->warnings);
    }//end testStartsAtDepthZeroWithoutNotices()

    /**
     * Depth and notices change in place, so a nested flatten sees what an outer one collected.
     *
     * @return void
     */
    public function testDepthAndNoticesAreSharedAcrossCalls(): void
    {
        $state = new FlattenState(scope: []);
        $nest  = static function (FlattenState $state): void {
            $state->depth++;
            $state->warnings[] = ['path' => '', 'message' => 'inner'];
        };

        $state->warnings[] = ['path' => '', 'message' => 'outer'];
        $nest($state);

        self::assertSame(expected: 1, actual: $state->depth);
        self::assertSame(expected: ['outer', 'inner'], actual: array_column(array: $state->warnings, column_key: 'message'));
    }//end testDepthAndNoticesAreSharedAcrossCalls()

    /**
     * The scope is read-only: a nested flatten cannot swap the document its local refs resolve against.
     *
     * @return void
     */
    public function testScopeCannotBeReplaced(): void
    {
        $state = new FlattenState(scope: ['a' => 1]);

        $this->expectException(exception: Error::class);
        $state->scope = ['b' => 2];
    }//end testScopeCannotBeReplaced()
}//end class
