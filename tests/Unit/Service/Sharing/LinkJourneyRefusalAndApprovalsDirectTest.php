<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * LinkJourneyGuard::refusal (journey missing, not an update journey,
 * writing nothing, writing another schema, fitting) and ::journeyFor,
 * DeclaredProviderApprovals::forget (decisions cached per identifier until
 * forgotten, other identifiers' records and unreadable searches answer
 * nothing), RetentionEvaluatorFactory::create, ActingHumanContext::record,
 * PortalCompletion::outcome and LinkedObject::fields.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Archival\RetentionEvaluator;
use OCA\OpenRegister\Service\Archival\RetentionEvaluatorFactory;
use OCA\OpenRegister\Service\Authorization\ActingHumanContext;
use OCA\OpenRegister\Service\Credential\DeclaredProviderApprovals;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Portal\PortalCompletion;
use OCA\OpenRegister\Service\Portal\PortalTaskServiceInterface;
use OCA\OpenRegister\Service\Sharing\LinkJourneyGuard;
use OCA\OpenRegister\Service\TalkLink\LinkedObject;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class LinkJourneyRefusalAndApprovalsDirectTest extends TestCase
{
    private function entity(array $data): ObjectEntity
    {
        $entity = new ObjectEntity();
        $entity->setObject($data);
        return $entity;
    }

    private function guard(array $journeys): LinkJourneyGuard
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->method('find')->willReturnCallback(
            function (string $id) use ($journeys): ObjectEntity {
                if (isset($journeys[$id]) === false) {
                    throw new DoesNotExistException('gone');
                }
                return $this->entity($journeys[$id]);
            }
        );

        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('find')->willReturnCallback(
            static function (string|int $id): Schema {
                $byRef = ['zaak' => 7, '7' => 7, 'taak' => 8];
                if (isset($byRef[(string) $id]) === false) {
                    throw new DoesNotExistException('gone');
                }
                $schema = new Schema();
                $schema->setId($byRef[(string) $id]);
                return $schema;
            }
        );

        return new LinkJourneyGuard($objects, $schemas, $this->createMock(PermissionHandlerInterface::class));
    }

    private function zaak(): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setSchema('7');
        return $object;
    }

    public function testRefusalNamesWhyAJourneyDoesNotFit(): void
    {
        $steps = static fn (array $writes): array => ['steps' => [['id' => 's1', 'writes' => $writes], ['id' => 's2']]];
        $guard = $this->guard(
            [
                'nieuw'  => ['mode' => 'create'] + $steps([['schema' => 'zaak']]),
                'leeg'   => ['mode' => 'update'] + $steps([]),
                'anders' => ['mode' => 'update'] + $steps([['schema' => 'zaak'], ['schema' => 'taak']]),
                'kwijt'  => ['mode' => 'update'] + $steps([['schema' => 'weg']]),
                'past'   => ['mode' => 'update'] + $steps([['schema' => 'zaak'], ['schema' => 7]]),
            ]
        );

        $this->assertSame('The journey this link names cannot be found.', $guard->refusal($this->zaak(), '  '));
        $this->assertSame('The journey this link names cannot be found.', $guard->refusal($this->zaak(), 'onbekend'));
        $this->assertStringContainsString('its mode is not update', $guard->refusal($this->zaak(), 'nieuw'));
        $this->assertSame('The journey this link names writes nothing.', $guard->refusal($this->zaak(), 'leeg'));
        $this->assertStringContainsString('another schema', $guard->refusal($this->zaak(), 'anders'));
        $this->assertStringContainsString('another schema', $guard->refusal($this->zaak(), 'kwijt'));
        $this->assertNull($guard->refusal($this->zaak(), ' past '));

        $this->assertNull($guard->journeyFor($this->zaak(), 'anders'));
        $this->assertSame('past', $guard->journeyFor($this->zaak(), 'past')?->id);
    }

    public function testApprovalsAreCachedUntilForgotten(): void
    {
        $calls   = 0;
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->method('searchObjectsBySlug')->willReturnCallback(
            function ($target, array $filters) use (&$calls): array|int {
                $calls++;
                if ($filters['providerIdentifier'] === 'kapot') {
                    throw new RuntimeException('down');
                }
                return [
                    $this->entity(['providerIdentifier' => 'kvk', 'decision' => 'approved']),
                    $this->entity(['providerIdentifier' => 'brp', 'decision' => 'denied']),
                ];
            }
        );
        $approvals = new DeclaredProviderApprovals($objects, new NullLogger());

        $this->assertSame(['approved'], array_column($approvals->decisionsFor('kvk'), 'decision'));
        $approvals->decisionsFor('kvk');
        $this->assertSame(1, $calls);

        $approvals->forget('kvk');
        $approvals->decisionsFor('kvk');
        $this->assertSame(2, $calls);

        $this->assertSame([], $approvals->decisionsFor('kapot'));
        $this->assertSame([], $approvals->decisionsFor('onbekend'));
    }

    public function testSmallCarriers(): void
    {
        $this->assertInstanceOf(RetentionEvaluator::class, (new RetentionEvaluatorFactory())->create(new NullLogger()));

        $context = new ActingHumanContext();
        $this->assertNull($context->toArray());
        $context->record('anna', 'mcp');
        $this->assertSame(['actingUser' => 'anna', 'actorVia' => 'mcp'], $context->toArray());

        $this->assertSame(PortalTaskServiceInterface::DEFAULT_OUTCOME, (new PortalCompletion())->outcome());
        $this->assertSame(PortalTaskServiceInterface::DEFAULT_OUTCOME, (new PortalCompletion([], null, [], '  '))->outcome());
        $this->assertSame('afgewezen', (new PortalCompletion([], null, [], ' afgewezen '))->outcome());

        $this->assertSame(['objectUuid' => 'obj-1', 'registerId' => 3, 'schemaId' => 7], (new LinkedObject('obj-1', 3, 7))->fields());
    }
}
