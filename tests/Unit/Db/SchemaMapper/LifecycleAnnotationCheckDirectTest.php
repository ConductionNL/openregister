<?php

/**
 * Direct tests for LifecycleAnnotationCheck::check.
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

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The lifecycle annotation check: no block passes silently, a blocking fault refuses the save, any other fault is
 * stored as written with a warning and recorded as discarded.
 */
class LifecycleAnnotationCheckDirectTest extends TestCase
{
    private const STATUS = ['status' => ['type' => 'string', 'enum' => ['open', 'besloten']]];

    /**
     * A schema without a lifecycle block, with a value that is not a block, or with a valid block passes without a word.
     *
     * @return void
     */
    public function testNoBlockOrAValidBlockPassesSilently(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');
        $discarded = new DiscardedAnnotations();
        $check     = new LifecycleAnnotationCheck(logger: $logger, discarded: $discarded);

        $check->check(new Schema());
        $text = new Schema();
        $text->setConfiguration(['x-openregister-lifecycle' => 'status']);
        $check->check($text);
        $check->check($this->schema(self::STATUS, $this->lifecycle([])));

        self::assertSame([], $discarded->all());
    }//end testNoBlockOrAValidBlockPassesSilently()

    /**
     * A non-blocking fault is stored as written, logged once, and recorded as discarded.
     *
     * @return void
     */
    public function testANonBlockingFaultWarnsAndIsRecorded(): void
    {
        $warned = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(static function (string $message) use (&$warned): void {
            $warned[] = $message;
        });
        $discarded = new DiscardedAnnotations();

        // The status field declares no enum: a fault that does not refuse the save.
        (new LifecycleAnnotationCheck(logger: $logger, discarded: $discarded))->check($this->schema(['status' => ['type' => 'string']], $this->lifecycle([])));

        self::assertCount(1, $warned);
        self::assertStringContainsString('is invalid; it was stored as written and the lifecycle listener still acts on it: ', $warned[0]);
        self::assertStringContainsString('must declare an `enum`', $warned[0]);
        self::assertSame('lifecycle', $discarded->all()[0]['family']);
        self::assertSame('zaak', $discarded->all()[0]['schema']);
        self::assertCount(1, $discarded->all());
    }//end testANonBlockingFaultWarnsAndIsRecorded()

    /**
     * A blocking fault refuses the save and nothing is recorded.
     *
     * @return void
     */
    public function testABlockingFaultRefusesTheSave(): void
    {
        $discarded = new DiscardedAnnotations();
        $check     = new LifecycleAnnotationCheck(logger: $this->createMock(LoggerInterface::class), discarded: $discarded);

        $refusal = null;
        try {
            $check->check($this->schema(self::STATUS, $this->lifecycle(['condition' => "@self.x == 'ja'"])));
        } catch (Exception $e) {
            $refusal = $e->getMessage();
        }

        self::assertNotNull($refusal, 'A scalar condition must refuse the save.');
        self::assertStringStartsWith('Invalid x-openregister-lifecycle declaration: [lifecycle-condition-malformed]', $refusal);

        self::assertSame([], $discarded->all());
    }//end testABlockingFaultRefusesTheSave()

    /**
     * A schema with the given properties and lifecycle.
     *
     * @param array<string, mixed> $properties Properties.
     * @param array<string, mixed> $lifecycle  Lifecycle block.
     *
     * @return Schema
     */
    private function schema(array $properties, array $lifecycle): Schema
    {
        $schema = new Schema();
        $schema->setSlug('zaak');
        $schema->setProperties($properties);
        $schema->setConfiguration(['x-openregister-lifecycle' => $lifecycle]);

        return $schema;
    }//end schema()

    /**
     * A one-transition lifecycle whose transition carries the given extras.
     *
     * @param array<string, mixed> $extra Extras.
     *
     * @return array<string, mixed>
     */
    private function lifecycle(array $extra): array
    {
        return ['field' => 'status', 'initial' => 'open', 'transitions' => ['beslissen' => ['from' => ['open'], 'to' => 'besloten'] + $extra]];
    }//end lifecycle()
}//end class
