<?php

/**
 * Direct tests for CalculationAnnotationCheck::check.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclarationRefusalInterface;
use OCA\OpenRegister\Service\Calculation\CalculationDeclarationException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The calculation check: nothing declared or a valid annotation passes silently; a broken annotation is ignored with
 * a warning and recorded; a broken property calculation or a calculation declared twice refuses the save.
 */
class CalculationAnnotationCheckDirectTest extends TestCase
{
    /** @var list<string> */
    private array $warned = [];

    /**
     * No calculations, or a valid annotation, pass without a warning or a record.
     *
     * @return void
     */
    public function testNothingOrValidPassesSilently(): void
    {
        $discarded = new DiscardedAnnotations();
        $check     = new CalculationAnnotationCheck(logger: $this->logger(), discarded: $discarded);

        $check->check($this->schema(['a' => ['type' => 'number']], []));
        $check->check(
            $this->schema(
                ['total' => ['type' => 'number']],
                ['x-openregister-calculations' => ['total' => ['type' => 'number', 'expression' => ['+' => [1, 2]]]]]
            )
        );

        self::assertSame([], $this->warned);
        self::assertSame([], $discarded->all());
    }//end testNothingOrValidPassesSilently()

    /**
     * A broken annotation is ignored with one warning and recorded as discarded.
     *
     * @return void
     */
    public function testABrokenAnnotationWarnsAndIsRecorded(): void
    {
        $discarded = new DiscardedAnnotations();
        (new CalculationAnnotationCheck(logger: $this->logger(), discarded: $discarded))->check(
            $this->schema(['a' => ['type' => 'number']], ['x-openregister-calculations' => ['total' => ['nope' => 1]]])
        );

        self::assertCount(1, $this->warned);
        self::assertStringContainsString('is invalid and was ignored (calculation not evaluated): ', $this->warned[0]);
        self::assertStringContainsString('Calculation "total" requires an expression.', $this->warned[0]);
        self::assertSame('calculations', $discarded->all()[0]['family']);
        self::assertSame('zaak', $discarded->all()[0]['schema']);
        self::assertContains('Calculation "total" requires an expression.', $discarded->all()[0]['messages']);
    }//end testABrokenAnnotationWarnsAndIsRecorded()

    /**
     * A broken calculation on a property refuses the save, and nothing is recorded.
     *
     * @return void
     */
    public function testABrokenPropertyCalculationRefuses(): void
    {
        $discarded = new DiscardedAnnotations();
        $check     = new CalculationAnnotationCheck(logger: $this->logger(), discarded: $discarded);

        $refusal = null;
        try {
            $check->check($this->schema(['b' => ['type' => 'number', 'calculation' => ['nope' => 1]]], []));
        } catch (CalculationDeclarationException $e) {
            $refusal = $e->getMessage();
        }

        self::assertNotNull($refusal);
        self::assertStringStartsWith('Invalid calculation declaration: ', $refusal);
        self::assertSame([], $discarded->all());
        self::assertSame([], $this->warned);
    }//end testABrokenPropertyCalculationRefuses()

    /**
     * A calculation naming an operator the catalogue does not hold refuses the save,
     * the refusal names the operator, and it carries the marker the controller answers 422 for.
     *
     * @spec openspec/specs/computed-fields/spec.md#scenario-an-invalid-operator-is-refused-at-schema-save
     *
     * @return void
     */
    public function testAnUnknownOperatorRefusesTheSaveNamingIt(): void
    {
        $check = new CalculationAnnotationCheck(logger: $this->logger(), discarded: new DiscardedAnnotations());

        $refusal = null;
        try {
            $check->check(schema: $this->schema(properties: ['b' => ['type' => 'number', 'calculation' => ['type' => 'number', 'expression' => ['frobnicate' => [1]]]]], configuration: []));
        } catch (CalculationDeclarationException $e) {
            $refusal = $e;
        }

        self::assertNotNull(actual: $refusal, message: 'an unknown operator must refuse the save');
        self::assertStringContainsString(needle: 'unknown operator "frobnicate"', haystack: $refusal->getMessage());
        self::assertSame(expected: 'calculation-unknown-op', actual: $refusal->getErrors()[0]['code']);
        self::assertInstanceOf(expected: DeclarationRefusalInterface::class, actual: $refusal);
    }//end testAnUnknownOperatorRefusesTheSaveNamingIt()

    /**
     * Two property calculations that read each other, with no declared
     * dependency lists, refuse the save naming both as a cycle.
     *
     * @spec openspec/specs/computed-fields/spec.md#scenario-a-cycle-is-caught-on-the-derived-list
     *
     * @return void
     */
    public function testTwoCalculationsReadingEachOtherRefuseTheSaveAsACycle(): void
    {
        $check = new CalculationAnnotationCheck(logger: $this->logger(), discarded: new DiscardedAnnotations());

        $refusal = null;
        try {
            $check->check($this->schema(
                [
                    'a' => ['type' => 'integer', 'calculation' => ['expression' => ['+' => [['prop' => 'b'], 1]]]],
                    'b' => ['type' => 'integer', 'calculation' => ['expression' => ['+' => [['prop' => 'a'], 1]]]],
                ],
                []
            ));
        } catch (CalculationDeclarationException $e) {
            $refusal = $e->getMessage();
        }

        self::assertNotNull($refusal, 'a cycle must refuse the save');
        self::assertStringContainsString('Calculation cycle detected: a -> b -> a.', $refusal);
    }//end testTwoCalculationsReadingEachOtherRefuseTheSaveAsACycle()

    /**
     * A calculation declared on the property and in the annotation refuses the save as a duplicate.
     *
     * @return void
     */
    public function testADuplicateDeclarationRefuses(): void
    {
        $this->expectException(CalculationDeclarationException::class);
        $this->expectExceptionMessage('Calculation "total" is declared both on the property and in x-openregister-calculations.');

        (new CalculationAnnotationCheck(logger: $this->logger()))->check(
            $this->schema(
                ['total' => ['type' => 'number', 'calculation' => ['+' => [1, 2]]]],
                ['x-openregister-calculations' => ['total' => ['type' => 'number', 'expression' => ['+' => [1, 2]]]]]
            )
        );
    }//end testADuplicateDeclarationRefuses()

    /**
     * A schema with the given properties and configuration.
     *
     * @param array<string, mixed> $properties    Properties.
     * @param array<string, mixed> $configuration Configuration.
     *
     * @return Schema
     */
    private function schema(array $properties, array $configuration): Schema
    {
        $schema = new Schema();
        $schema->setSlug('zaak');
        $schema->setProperties($properties);
        $schema->setConfiguration($configuration);

        return $schema;
    }//end schema()

    /**
     * A logger that records warnings.
     *
     * @return LoggerInterface
     */
    private function logger(): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function (string $message): void {
            $this->warned[] = $message;
        });

        return $logger;
    }//end logger()
}//end class
