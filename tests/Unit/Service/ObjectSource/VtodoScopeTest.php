<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which calendar tasks a task-sourced schema admits, directly: the bound
 * register and schema by default, a configured register and schema list, or
 * everything when unscoped.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding;
use OCA\OpenRegister\Service\ObjectSource\VtodoScope;
use PHPUnit\Framework\TestCase;

class VtodoScopeTest extends TestCase
{
    private function binding(): SourcedObjectBinding
    {
        $register = new Register();
        $register->setId(3);
        $schema = new Schema();
        $schema->setId(7);

        return new SourcedObjectBinding($register, $schema);
    }

    public function testByDefaultOnlyTheBoundRegisterAndSchemaAreAdmitted(): void
    {
        $scope = new VtodoScope($this->binding(), []);

        self::assertTrue($scope->admits(['registerId' => 3, 'schemaId' => 7]));
        self::assertTrue($scope->admits(['registerId' => '3', 'schemaId' => '7']));
        self::assertFalse($scope->admits(['registerId' => 3, 'schemaId' => 8]));
        self::assertFalse($scope->admits(['registerId' => 4, 'schemaId' => 7]));
        self::assertFalse($scope->admits([]));
    }

    public function testAConfiguredRegisterAndSchemaListReplaceTheBinding(): void
    {
        $scope = new VtodoScope($this->binding(), ['register' => '5', 'schemas' => ['8', 9]]);

        self::assertTrue($scope->admits(['registerId' => 5, 'schemaId' => 8]));
        self::assertTrue($scope->admits(['registerId' => 5, 'schemaId' => 9]));
        self::assertFalse($scope->admits(['registerId' => 5, 'schemaId' => 7]));
        self::assertFalse($scope->admits(['registerId' => 3, 'schemaId' => 8]));
    }

    public function testASingleConfiguredSchemaIsUsedWhenTheListIsEmpty(): void
    {
        $scope = new VtodoScope($this->binding(), ['schemas' => [], 'schema' => 11]);

        self::assertTrue($scope->admits(['registerId' => 3, 'schemaId' => 11]));
        self::assertFalse($scope->admits(['registerId' => 3, 'schemaId' => 7]));
    }

    public function testUnscopedAdmitsEveryTaskButOnlyWhenExactlyTrue(): void
    {
        self::assertTrue((new VtodoScope($this->binding(), ['unscoped' => true]))->admits([]));
        self::assertFalse((new VtodoScope($this->binding(), ['unscoped' => 'true']))->admits([]));
    }
}
