<?php

/**
 * Unit tests for the flow run's dry-run flag.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowRunMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * FlowRunMode reads the one dry-run flag of a run context.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-node-reads-one-dry-run-flag-req-fesr-004
 */
#[CoversClass(FlowRunMode::class)]
final class FlowRunModeTest extends TestCase
{

    /**
     * Contexts and the mode each declares.
     *
     * @return array<string, array{0: array<string, mixed>|null, 1: string}> The cases.
     */
    public static function contexts(): array
    {
        return [
            'no context'                 => [null, 'run'],
            'empty context'              => [[], 'run'],
            'mode run'                   => [['mode' => 'run'], 'run'],
            'mode dry-run'               => [['mode' => 'dry-run'], 'dry-run'],
            'mode in another spelling'   => [['mode' => 'dryrun'], 'run'],
            'mode in capitals'           => [['mode' => 'DRY-RUN'], 'run'],
            'legacy dryRun true'         => [['dryRun' => true], 'dry-run'],
            'legacy dryRun truthy text'  => [['dryRun' => 'true'], 'run'],
            'legacy dryRun one'          => [['dryRun' => 1], 'run'],
            'legacy dryRun false'        => [['dryRun' => false], 'run'],
            'legacy flag over mode run'  => [['mode' => 'run', 'dryRun' => true], 'dry-run'],
            'mode dry-run, legacy false' => [['mode' => 'dry-run', 'dryRun' => false], 'dry-run'],
        ];

    }//end contexts()

    /**
     * The context's declared mode, and the boolean that follows from it.
     *
     * @param array<string, mixed>|null $context  The run context.
     * @param string                    $expected The mode it declares.
     *
     * @return void
     */
    #[DataProvider('contexts')]
    public function testModeAndDryRunFlag(?array $context, string $expected): void
    {
        $mode = new FlowRunMode();

        $this->assertSame(expected: $expected, actual: $mode->of(context: $context));
        $this->assertSame(expected: ($expected === 'dry-run'), actual: $mode->isDryRun(context: $context));

    }//end testModeAndDryRunFlag()

    /**
     * The keys and values other code writes into a context.
     *
     * @return void
     */
    public function testContextVocabulary(): void
    {
        $this->assertSame(expected: 'mode', actual: FlowRunMode::CONTEXT_KEY);
        $this->assertSame(expected: 'run', actual: FlowRunMode::RUN);
        $this->assertSame(expected: 'dry-run', actual: FlowRunMode::DRY_RUN);
        $this->assertSame(expected: 'dryRun', actual: FlowRunMode::LEGACY_KEY);

    }//end testContextVocabulary()
}//end class
