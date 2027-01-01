<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the run and reference carriers no test named: each keeps
 * what it is given, the mutable ones start empty and take what a step writes,
 * and the context-chat sources take their three mappers from the catalogue.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BulkAction\BulkStep;
use OCA\OpenRegister\BulkAction\WholeSetExportRun;
use OCA\OpenRegister\ContextChat\Support\ContentProviderSources;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\CalculationRun;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileUploadRun;
use OCA\OpenRegister\Service\PersonLinkPlacement;
use OCA\OpenRegister\Service\PersonLinkTarget;
use OCA\OpenRegister\Service\TableObjectRef;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class CarriersNamedInNoTestTest extends TestCase
{
    public function testAWholeSetExportStartsWithoutATableAndTakesTheResolvedOne(): void
    {
        $actor   = $this->createMock(IUser::class);
        $step    = new BulkStep(new ObjectEntity(), ['profile' => 'p-1'], true, $actor);
        $profile = new ExportProfile();

        $run = new WholeSetExportRun($step, $profile, $actor);

        self::assertSame([$step, $profile, $actor], [$run->step, $run->profile, $run->actor]);
        self::assertSame([null, null, null], [$run->registerId, $run->schemaId, $run->schema]);

        $schema          = new Schema();
        $run->registerId = 4;
        $run->schemaId   = 9;
        $run->schema     = $schema;
        self::assertSame([4, 9, $schema], [$run->registerId, $run->schemaId, $run->schema]);
    }

    public function testAFileUploadStartsWithoutObjectOrContent(): void
    {
        $upload = new FileUpload('besluit.pdf', '%PDF', false, ['woo']);

        $run = new FileUploadRun('create', $upload);

        self::assertSame('create', $run->action);
        self::assertSame($upload, $run->upload);
        self::assertNull($run->object);
        self::assertNull($run->content);

        $object      = new ObjectEntity();
        $run->object = $object;
        $run->content = 'bytes';
        self::assertSame($object, $run->object);
        self::assertSame('bytes', $run->content);

        $run->object = 'uuid-1';
        self::assertSame('uuid-1', $run->object);
    }

    public function testAnAdvisoryRuleKeepsItsKeyConsequenceAndCheck(): void
    {
        $rule = new AdvisoryAnnotationRule(
            'x-retention',
            'the object is never destroyed',
            static fn (array $schema): array => array_keys(array_diff_key(['x-retention' => true], $schema))
        );

        self::assertSame('x-retention', $rule->key);
        self::assertSame('the object is never destroyed', $rule->consequence);
        self::assertSame(['x-retention'], ($rule->errors)([]));
        self::assertSame([], ($rule->errors)(['x-retention' => 'P5Y']));
    }

    public function testACalculationRunKeepsUserDataAndCalculations(): void
    {
        $run = new CalculationRun('ines', ['born' => '1980-01-01'], ['age' => ['expr' => 'years_since']]);

        self::assertSame('ines', $run->userId);
        self::assertSame(['born' => '1980-01-01'], $run->data);
        self::assertSame(['age' => ['expr' => 'years_since']], $run->calcs);
    }

    public function testATableObjectRefNamesTheObjectAndItsTable(): void
    {
        $table = new RegisterSchema(new Register(), new Schema());

        $ref = new TableObjectRef('uuid-7', $table);

        self::assertSame('uuid-7', $ref->id);
        self::assertSame($table, $ref->table);
    }

    public function testAPersonLinkPlacementKeepsItsTargetAndOptionalRole(): void
    {
        $target = new PersonLinkTarget('uuid-3', 2, null);

        self::assertSame('aanvrager', (new PersonLinkPlacement($target, 'aanvrager'))->role);

        $placement = new PersonLinkPlacement($target, null);
        self::assertSame($target, $placement->target);
        self::assertNull($placement->role);
    }

    public function testTheReferenceCarriersAreReadOnly(): void
    {
        foreach ([TableObjectRef::class, PersonLinkPlacement::class, CalculationRun::class, AdvisoryAnnotationRule::class] as $class) {
            foreach ((new ReflectionClass($class))->getProperties() as $property) {
                self::assertTrue($property->isReadOnly(), $class.'::$'.$property->getName());
            }
        }

        self::assertFalse((new ReflectionClass(FileUploadRun::class))->getProperty('object')->isReadOnly());
    }

    public function testContextChatSourcesComeFromTheCatalogue(): void
    {
        $schemas   = $this->createMock(SchemaMapperInterface::class);
        $registers = $this->createMock(RegisterMapperInterface::class);
        $tables    = $this->createMock(MagicMapperInterface::class);
        $catalog   = $this->createMock(SchemaCatalogInterface::class);
        $catalog->expects(self::once())->method('schemas')->willReturn($schemas);
        $catalog->expects(self::once())->method('registers')->willReturn($registers);
        $catalog->expects(self::once())->method('tables')->willReturn($tables);

        $sources = new ContentProviderSources($catalog);

        self::assertSame($schemas, $sources->schemaMapper);
        self::assertSame($registers, $sources->registerMapper);
        self::assertSame($tables, $sources->magicMapper);
    }
}
