<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LifecycleAnnotationCheck directly, on a real Schema and the real lifecycle
 * validator: no block or a valid block passes silently, a block with only
 * non-blocking faults is stored with a warning, and a blocking fault refuses
 * the save naming only the blocking codes.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class LifecycleAnnotationCheckTest extends TestCase
{
    /**
     * @param mixed $lifecycle The x-openregister-lifecycle value, or null for none.
     *
     * @return Schema
     */
    private function schema(mixed $lifecycle): Schema
    {
        $schema = new Schema();
        $schema->setSlug('zaak');
        $schema->setProperties(['status' => ['type' => 'string', 'enum' => ['open', 'closed']]]);
        $configuration = [];
        if ($lifecycle !== null) {
            $configuration['x-openregister-lifecycle'] = $lifecycle;
        }

        $schema->setConfiguration($configuration);

        return $schema;
    }

    public function testNoBlockOrANonArrayValuePassesSilently(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');
        $check = new LifecycleAnnotationCheck($logger);

        $check->check($this->schema(null));
        $check->check($this->schema('status'));
    }

    public function testValidBlockPassesSilently(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        (new LifecycleAnnotationCheck($logger))->check(
            $this->schema(['field' => 'status', 'initial' => 'open', 'transitions' => ['close' => ['from' => ['open'], 'to' => 'closed']]])
        );
    }

    public function testNonBlockingFaultsAreStoredWithAWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            $this->logicalAnd(
                $this->stringContains('x-openregister-lifecycle annotation on schema "zaak" is invalid'),
                $this->stringContains('missing required key "initial"'),
                $this->stringContains('missing required key "transitions"')
            )
        );

        (new LifecycleAnnotationCheck($logger))->check($this->schema(['field' => 'status']));
    }

    public function testBlockingFaultRefusesNamingOnlyBlockingCodes(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        try {
            (new LifecycleAnnotationCheck($logger))->check($this->schema(['provider' => '']));
            $this->fail('An empty provider was accepted.');
        } catch (Exception $refusal) {
            $this->assertStringStartsWith('Invalid x-openregister-lifecycle declaration: [lifecycle-provider-invalid]', $refusal->getMessage());
            $this->assertStringNotContainsString('lifecycle-missing-key', $refusal->getMessage());
        }
    }

    /**
     * @spec openspec/specs/object-lifecycle/spec.md#an-unknown-field-is-refused-at-schema-save
     */
    public function testAStateFieldRuleNamingAnUndeclaredFieldRefusesTheSave(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $check  = new LifecycleAnnotationCheck($logger);

        try {
            $check->check(
                $this->schema(
                    [
                        'field'       => 'status',
                        'initial'     => 'open',
                        'transitions' => ['close' => ['from' => ['open'], 'to' => 'closed']],
                        'states'      => ['open' => ['fields' => ['required' => [['fields' => ['outcome']]]]]],
                    ]
                )
            );
            $this->fail('A required field the schema does not declare was accepted.');
        } catch (Exception $refusal) {
            $this->assertStringContainsString('lifecycle-state-field-missing', $refusal->getMessage());
            $this->assertStringContainsString('outcome', $refusal->getMessage());
            $this->assertStringContainsString('open', $refusal->getMessage());
        }
    }
}
