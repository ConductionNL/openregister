<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service run carriers no test named (Party, Quality,
 * Search, Aggregation, Configuration, ExampleSet, Survivorship, Integration
 * providers and five at the Service root). The read-only carriers keep
 * every constructor argument under its own name and refuse a write; the
 * walking carriers start with nothing seen; a register search starts
 * without conditions, parameters or extends; the connector sections the
 * configuration export and preview add are the six OpenConnector kinds,
 * each empty.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Service\Aggregation\MetricOperands;
use OCA\OpenRegister\Service\Configuration\ConfigurationComponentSections;
use OCA\OpenRegister\Service\Configuration\GitHubIssueDelivery;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRun;
use OCA\OpenRegister\Service\Integration\Providers\ShareWalkRun;
use OCA\OpenRegister\Service\MappingRun;
use OCA\OpenRegister\Service\Party\PartyQueryRun;
use OCA\OpenRegister\Service\PropertyDiscoveryRun;
use OCA\OpenRegister\Service\Quality\QualityScoreReading;
use OCA\OpenRegister\Service\RegisterSearch;
use OCA\OpenRegister\Service\Search\SearchDictionaryMappers;
use OCA\OpenRegister\Service\SharedSchemaPlanRun;
use OCA\OpenRegister\Service\ShareListingRun;
use OCA\OpenRegister\Service\Survivorship\ReverseFkQuery;
use OCP\Share\IManager;
use PHPUnit\Framework\TestCase;
use stdClass;

class ServiceRunCarriersTest extends TestCase
{
    /**
     * Assert every argument is kept under its name, then that every write is refused.
     *
     * @param object               $carrier The carrier.
     * @param array<string, mixed> $args    Its constructor arguments by name.
     *
     * @return void
     */
    private function assertKeptAndReadOnly(object $carrier, array $args): void
    {
        foreach ($args as $name => $value) {
            $this->assertSame($value, $carrier->$name, $carrier::class . '::$' . $name);
        }

        foreach ($args as $name => $value) {
            try {
                $carrier->$name = $value;
                $this->fail($carrier::class . '::$' . $name . ' accepted a write');
            } catch (Error $error) {
                $this->assertStringContainsString('readonly', $error->getMessage());
            }
        }
    }

    public function testTheReadOnlyRunCarriersKeepEveryArgument(): void
    {
        $cases = [
            PartyQueryRun::class         => ['term' => 'Jansen', 'schemaIds' => [9], 'cap' => 25],
            QualityScoreReading::class   => ['field' => 'score', 'thresholds' => ['good' => 80]],
            SharedSchemaPlanRun::class   => ['registers' => [2, 3], 'keep' => [2]],
            MetricOperands::class        => ['lhs' => 1.5, 'rhs' => 2.0],
            ExampleSetFragmentRun::class => ['plan' => ['a'], 'fragment' => ['b'], 'base' => ['c']],
            ReverseFkQuery::class        => [
                'masterUuid'     => 'uuid-1',
                'sourceSchema'   => 'zaak',
                'referenceField' => 'klant',
                'sourceRegister' => 'zaken',
            ],
            SearchDictionaryMappers::class => [
                'registers' => $this->createStub(RegisterMapperInterface::class),
                'schemas'   => $this->createStub(SchemaMapperInterface::class),
            ],
            GitHubIssueDelivery::class => [
                'submission'   => new GitHubIssueSubmission(owner: 'ConductionNL', repo: 'openregister', userId: 'anouk', specRef: null),
                'token'        => 'not-a-token',
                'useServerPat' => false,
            ],
            MappingRun::class => ['mapping' => new Mapping(), 'input' => ['name' => 'x']],
        ];

        foreach ($cases as $class => $args) {
            $this->assertKeptAndReadOnly(new $class(...$args), $args);
        }
    }

    public function testARegisterSearchStartsWithoutConditionsParametersOrExtends(): void
    {
        $query  = new ListQuery();
        $search = new RegisterSearch(query: $query);

        $this->assertSame($query, $search->query);
        $this->assertSame([], $search->searchConditions);
        $this->assertSame([], $search->searchParams);
        $this->assertSame([], $search->extend);

        $this->assertKeptAndReadOnly(
            new RegisterSearch(query: $query, searchConditions: ['a = ?'], searchParams: [1], extend: ['schema']),
            ['query' => $query, 'searchConditions' => ['a = ?'], 'searchParams' => [1], 'extend' => ['schema']]
        );
    }

    public function testAShareListingStartsWithNoSharerSeen(): void
    {
        $manager = $this->createStub(IManager::class);
        $run     = new ShareListingRun(manager: $manager, sharers: ['anouk']);

        $this->assertSame([], $run->seen);
        $run->seen['anouk'] = true;
        $this->assertSame(['anouk' => true], $run->seen);
        $this->assertKeptAndReadOnly($run, ['manager' => $manager, 'sharers' => ['anouk']]);
    }

    public function testAShareWalkStartsAtNoNode(): void
    {
        $shares = new stdClass();
        $run    = new ShareWalkRun(shareManager: $shares, userId: 'anouk');

        $this->assertNull($run->node);
        $run->node = 'folder';
        $this->assertSame('folder', $run->node);
        $this->assertKeptAndReadOnly($run, ['shareManager' => $shares, 'userId' => 'anouk']);
    }

    public function testAPropertyDiscoveryStartsEmpty(): void
    {
        $run = new PropertyDiscoveryRun();

        $this->assertSame([], $run->discovered);
        $this->assertSame([], $run->usageStats);
        $this->assertSame('', $run->property);

        $run->property = 3;
        $this->assertSame(3, $run->property);
    }

    public function testTheConnectorSectionsAreTheSixOpenConnectorKindsEachEmpty(): void
    {
        $this->assertSame(
            ['endpoints', 'sources', 'mappings', 'jobs', 'synchronizations', 'rules'],
            array_keys(ConfigurationComponentSections::CONNECTOR_SECTIONS)
        );
        $this->assertSame([[]], array_values(array_unique(ConfigurationComponentSections::CONNECTOR_SECTIONS, SORT_REGULAR)));
    }
}
