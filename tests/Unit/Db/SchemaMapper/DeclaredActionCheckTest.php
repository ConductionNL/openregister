<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The schema-save check of declared object actions, directly: a wired
 * validator (or a closure that builds one lazily) decides; its refusals
 * stop the save in one message; without a validator the shape-only check
 * runs.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionValidatorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DeclaredActionCheckTest extends TestCase
{
    private function validator(Schema $schema, array $refusals): ObjectActionValidatorInterface
    {
        $validator = $this->createMock(ObjectActionValidatorInterface::class);
        $validator->expects(self::once())->method('refusals')->with($schema)->willReturn($refusals);

        return $validator;
    }

    public function testAValidatorWithoutRefusalsLetsTheSaveThrough(): void
    {
        $schema = new Schema();

        (new DeclaredActionCheck($this->validator($schema, []), $this->createMock(LoggerInterface::class)))->check($schema);

        $this->addToAssertionCount(1);
    }

    public function testRefusalsStopTheSaveInOneMessage(): void
    {
        $schema = new Schema();
        $check  = new DeclaredActionCheck(
            $this->validator($schema, ['Action "close" names an unknown flow.', 'Action "open" has no label.']),
            $this->createMock(LoggerInterface::class)
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Action "close" names an unknown flow. Action "open" has no label.');
        $check->check($schema);
    }

    public function testAClosureIsResolvedToTheValidatorOnCheck(): void
    {
        $schema    = new Schema();
        $validator = $this->validator($schema, ['refused']);
        $built     = 0;
        $check     = new DeclaredActionCheck(
            static function () use ($validator, &$built): ObjectActionValidatorInterface {
                $built++;

                return $validator;
            },
            $this->createMock(LoggerInterface::class)
        );
        self::assertSame(0, $built);

        try {
            $check->check($schema);
            self::fail('the refusal did not stop the save');
        } catch (InvalidArgumentException $refusal) {
            self::assertSame('refused', $refusal->getMessage());
        }

        self::assertSame(1, $built);
    }

    public function testWithoutAValidatorASchemaWithoutActionsPassesSilently(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');
        $schema = new Schema();
        $schema->setConfiguration([]);

        (new DeclaredActionCheck(null, $logger))->check($schema);
    }

    public function testAClosureThatBuildsNothingFallsBackToTheShapeCheck(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        (new DeclaredActionCheck(static fn () => null, $logger))->check(new Schema());
    }

    public function testWithoutAValidatorARunnableActionIsSavedWithAWarningThatItsFlowWasNotChecked(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')
            ->with('[SchemaMapper] Declared actions saved without verifying their flows: no validator is wired');
        $schema = new Schema();
        $schema->setConfiguration(
            [
                'x-openregister-lifecycle' => ['field' => 'status', 'transitions' => ['finish' => ['from' => ['open'], 'to' => 'done']]],
                'x-openregister-action'    => ['finish-it' => ['name' => 'Finish', 'description' => 'Close the case.', 'transition' => 'finish']],
            ]
        );

        (new DeclaredActionCheck(null, $logger))->check($schema);
    }
}
