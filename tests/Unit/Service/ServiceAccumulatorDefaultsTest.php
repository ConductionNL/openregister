<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service accumulators no test named: the relation
 * graph walk, the schema persist, decision-table batch, group provisioning
 * and credential broker runs, and the quality statistics run. Each starts
 * with exactly the state its service relies on (nothing collected, one
 * level deep in Dutch for the walk, the three quality buckets at zero) and
 * carries no other field, so a renamed or added field shows up here.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Service\Authorization\GroupProvisionRun;
use OCA\OpenRegister\Service\Credential\BrokerCallRun;
use OCA\OpenRegister\Service\Dbal\SchemaPersistRun;
use OCA\OpenRegister\Service\Dmn\DecisionTableBatchRun;
use OCA\OpenRegister\Service\Quality\QualityScoreReading;
use OCA\OpenRegister\Service\Quality\QualityStatisticsRun;
use OCA\OpenRegister\Service\Relation\GraphWalk;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ServiceAccumulatorDefaultsTest extends TestCase
{
    /**
     * @return array<string, array{class-string, array<string, mixed>}>
     */
    public static function accumulators(): array
    {
        return [
            'GraphWalk'             => [
                GraphWalk::class,
                [
                    'nodes'          => [],
                    'edges'          => [],
                    'seenEdges'      => [],
                    'visited'        => [],
                    'next'           => [],
                    'root'           => '',
                    'frontier'       => [],
                    'language'       => 'nl',
                    'maxDepth'       => 1,
                    'requestedDepth' => 1,
                    'depth'          => 1,
                    'maxNodes'       => 0,
                    'level'          => 0,
                    'truncatedBy'    => null,
                ],
            ],
            'SchemaPersistRun'      => [
                SchemaPersistRun::class,
                ['existingSchemas' => [], 'created' => [], 'updated' => [], 'drift' => [], 'schemaIds' => []],
            ],
            'DecisionTableBatchRun' => [
                DecisionTableBatchRun::class,
                [
                    'defaultSchema'   => null,
                    'defaultRegister' => null,
                    'isTable'         => [],
                    'claimed'         => [],
                    'schema'          => null,
                    'register'        => null,
                    'uuid'            => '',
                ],
            ],
            'GroupProvisionRun'     => [
                GroupProvisionRun::class,
                ['declaredBy' => '', 'group' => '', 'created' => [], 'existing' => [], 'failed' => []],
            ],
            'BrokerCallRun'         => [
                BrokerCallRun::class,
                [
                    'credentialId'   => '',
                    'appId'          => '',
                    'method'         => '',
                    'path'           => '',
                    'matchPath'      => '',
                    'headers'        => [],
                    'body'           => null,
                    'actingUserId'   => null,
                    'data'           => [],
                    'scope'          => '',
                    'provider'       => [],
                    'tokenFromCache' => false,
                    'freshToken'     => false,
                    'url'            => '',
                    'kind'           => 'secret',
                ],
            ],
        ];
    }

    /**
     * @param class-string         $class    The accumulator.
     * @param array<string, mixed> $expected Its whole starting state.
     *
     * @return void
     */
    #[DataProvider('accumulators')]
    public function testAnAccumulatorStartsWithExactlyItsDocumentedState(string $class, array $expected): void
    {
        $this->assertSame($expected, get_object_vars(new $class()));
    }

    /**
     * @param class-string         $class    The accumulator.
     * @param array<string, mixed> $expected Its whole starting state.
     *
     * @return void
     */
    #[DataProvider('accumulators')]
    public function testAnAccumulatorTakesWhatItsServiceCollects(string $class, array $expected): void
    {
        $run = new $class();
        foreach (array_keys($expected) as $field) {
            if (is_array($expected[$field]) === true) {
                $run->$field[] = 'collected';
                $this->assertSame(['collected'], $run->$field, $class . '::$' . $field);
            }
        }

        $this->assertNotSame($expected, get_object_vars($run));
    }

    public function testAQualityStatisticsRunStartsWithTheThreeBucketsAtZero(): void
    {
        $reading = new QualityScoreReading(field: 'score', thresholds: ['good' => 80, 'fair' => 50]);
        $run     = new QualityStatisticsRun(reading: $reading);

        $this->assertSame(
            [
                'buckets'   => ['good' => 0, 'fair' => 0, 'poor' => 0],
                'histogram' => [],
                'sum'       => 0.0,
                'total'     => 0,
                'reading'   => $reading,
            ],
            get_object_vars($run)
        );

        $run->buckets['good']++;
        $run->sum  += 91.5;
        $run->total = 1;
        $this->assertSame(1, $run->buckets['good']);
        $this->assertSame(91.5, $run->sum);

        $this->expectException(Error::class);
        $run->reading = $reading;
    }
}
