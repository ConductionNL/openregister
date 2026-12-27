<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * NlGovResponseProbe::targets (first parameterless GET path as collection,
 * first one-parameter GET path as item with the nil uuid) with
 * ::lastResult and ::isFullVersion, PromotionIntegrationRows::rows (only
 * the organisation's entities, instance fields stripped) and the
 * AuditTrailCollaborators factories and AuditTrailSharedServices container lookups.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use JsonSerializable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ElevationAttributionInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface;
use OCA\OpenRegister\Service\Audit\AuditAggregationService;
use OCA\OpenRegister\Service\Audit\AuditTrailCollaborators;
use OCA\OpenRegister\Service\Audit\AuditTrailSharedServices;
use OCA\OpenRegister\Service\Audit\OrganisationContextAttribution;
use OCA\OpenRegister\Service\Audit\PurposeAttribution;
use OCA\OpenRegister\Service\Audit\TokenAttribution;
use OCA\OpenRegister\Service\AuditRetentionResolver;
use OCA\OpenRegister\Service\Integration\PromotionIntegrationRows;
use OCA\OpenRegister\Service\Oas\NlGovResponseProbe;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

class ProbeTargetsAndCollaboratorsDirectTest extends TestCase
{
    public function testTargetsPickTheFirstCollectionAndItemPaths(): void
    {
        $oas = [
            'paths' => [
                '/zaken/{id}/documenten/{doc}' => ['get' => []],
                '/zaken'                       => ['post' => []],
                '/zaken/{id}'                  => ['get' => []],
                '/documenten'                  => ['get' => []],
                '/taken'                       => ['get' => []],
                '/taken/{id}'                  => ['get' => []],
                '/kapot'                       => 'geen-array',
            ],
        ];

        $this->assertSame(
            ['collection' => '/documenten', 'item' => '/zaken/'.NlGovResponseProbe::NIL_UUID],
            NlGovResponseProbe::targets($oas)
        );
        $this->assertSame(['collection' => null, 'item' => null], NlGovResponseProbe::targets([]));
    }

    public function testLastResultAndFullVersion(): void
    {
        $config = $this->createMock(IAppConfig::class);
        $config->method('getValueString')->willReturnCallback(
            static fn (string $app, string $key): string => [
                NlGovResponseProbe::CONFIG_PREFIX.'1' => '',
                NlGovResponseProbe::CONFIG_PREFIX.'2' => '{kapot',
                NlGovResponseProbe::CONFIG_PREFIX.'3' => '{"requests":2}',
            ][$key]
        );
        $probe = new NlGovResponseProbe($this->createMock(IClientService::class), $config, $this->createMock(ITimeFactory::class));

        $this->assertNull($probe->lastResult('1'));
        $this->assertNull($probe->lastResult('2'));
        $this->assertSame(['requests' => 2], $probe->lastResult('3'));

        $this->assertTrue(NlGovResponseProbe::isFullVersion(' 1.2.3 '));
        $this->assertTrue(NlGovResponseProbe::isFullVersion('2.0.0-rc.1+build.5'));
        $this->assertFalse(NlGovResponseProbe::isFullVersion('1.2'));
        $this->assertFalse(NlGovResponseProbe::isFullVersion('v1.2.3'));
    }

    private function entity(array $row): JsonSerializable
    {
        return new class($row) implements JsonSerializable {
            public function __construct(private readonly array $row)
            {
            }

            public function jsonSerialize(): array
            {
                return $this->row;
            }
        };
    }

    public function testRowsKeepTheOrganisationsDefinitionsWithoutInstanceFields(): void
    {
        $rows = PromotionIntegrationRows::rows(
            'webhook',
            'org-1',
            [
                $this->entity(
                    [
                        'id'           => 4,
                        'uuid'         => 'w-1',
                        'organisation' => 'org-1',
                        'owner'        => 'anna',
                        'created'      => 'x',
                        'updated'      => 'y',
                        'url'          => 'https://a',
                    ]
                ),
                $this->entity(['id' => 5, 'uuid' => 'w-2', 'organisation' => 'org-2', 'url' => 'https://b']),
                $this->entity(['id' => 6, 'uuid' => 7, 'organisation' => 'org-1', 'url' => 'https://c']),
            ]
        );

        $this->assertSame(
            [
                ['type' => 'webhook', 'uuid' => 'w-1', 'definition' => ['url' => 'https://a']],
                ['type' => 'webhook', 'uuid' => null, 'definition' => ['url' => 'https://c']],
            ],
            $rows
        );
    }

    public function testCollaborators(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $resolver  = new \stdClass();
        $inFlight  = $this->createMock(TransitionInFlightInterface::class);
        $marks     = $this->createMock(LifecycleOffEdgeMarksInterface::class);
        $container->method('get')->willReturnCallback(
            static fn (string $id): object => match ($id) {
                AuditRetentionResolver::class         => $resolver,
                TransitionInFlightInterface::class    => $inFlight,
                LifecycleOffEdgeMarksInterface::class => $marks,
                default                               => throw new RuntimeException('not wired'),
            }
        );

        $this->assertInstanceOf(AuditAggregationService::class, AuditTrailSharedServices::aggregation($this->createMock(IAppConfig::class)));
        $this->assertInstanceOf(PurposeAttribution::class, AuditTrailCollaborators::purposeAttribution($container));
        $this->assertInstanceOf(TokenAttribution::class, AuditTrailCollaborators::tokenAttribution($container));
        $this->assertInstanceOf(OrganisationContextAttribution::class, AuditTrailCollaborators::organisationContextAttribution());
        $this->assertSame($resolver, AuditTrailSharedServices::retentionResolverFrom($container));
        $this->assertSame($inFlight, AuditTrailSharedServices::lifecycleActionContextFrom($container));
        $this->assertSame($marks, AuditTrailSharedServices::offEdgeMarksFrom($container));
        $this->assertNull(AuditTrailCollaborators::elevationAttribution($container, new AuditTrail()));

        $elevation = $this->createMock(ElevationAttributionInterface::class);
        $elevation->method('attributionFor')->willReturn(['by' => 'chef']);
        $wired = $this->createMock(ContainerInterface::class);
        $wired->method('get')->with(ElevationAttributionInterface::class)->willReturn($elevation);
        $this->assertSame(['by' => 'chef'], AuditTrailCollaborators::elevationAttribution($wired, new AuditTrail()));
    }
}
