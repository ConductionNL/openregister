<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for RBAC methods no test called before:
 * PartyRelationshipGrantResolver::declaresAny (whether any schema declares
 * relationship grants, read once; unreadable declarations are none, with a
 * warning) and the guards of ::grantFor (no user, no object uuid or a refused
 * verb is decided without reading anything; unreadable declarations grant
 * nothing), and PersonalTokenGrantStore::actorId.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipSources;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class RelationshipGrantGuardsDirectTest extends TestCase
{
    private function resolver(SchemaMapperInterface&MockObject $schemas, ?LoggerInterface $logger = null): PartyRelationshipGrantResolver
    {
        return new PartyRelationshipGrantResolver(
            new PartyRelationshipSources(
                $schemas,
                $this->createMock(PartyRelationshipRecordsInterface::class),
                $this->createMock(PartyRoleSlotResolver::class)
            ),
            $this->createMock(ITimeFactory::class),
            $logger ?? $this->createMock(LoggerInterface::class)
        );
    }

    private static function declaring(): Schema
    {
        $schema = new Schema();
        $schema->setId(42);
        $schema->setConfiguration(['x-openregister-relationship-grants' => ['types' => ['gemachtigde' => ['read']], 'actsAs' => ['self']]]);
        return $schema;
    }

    private static function record(?string $uuid): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setUuid($uuid);
        return $object;
    }

    public function testADeclaringSchemaIsFoundAndReadOnce(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->expects(self::once())->method('findAllWithConfigurationKey')
            ->with('x-openregister-relationship-grants', false)
            ->willReturn([new Schema(), self::declaring()]);
        $resolver = $this->resolver($schemas);

        self::assertTrue($resolver->declaresAny());
        self::assertTrue($resolver->declaresAny());
    }

    public function testNoDeclaringSchemaIsNone(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('findAllWithConfigurationKey')->willReturn([new Schema()]);

        self::assertFalse($this->resolver($schemas)->declaresAny());
    }

    public function testUnreadableDeclarationsAreNoneWithAWarning(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('findAllWithConfigurationKey')->willThrowException(new RuntimeException('table gone'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(2))->method('warning')->with(
            self::stringContains('no relationship grants access'),
            self::callback(static fn (array $context): bool => $context['error'] === 'table gone')
        );
        $resolver = $this->resolver($schemas, $logger);

        self::assertFalse($resolver->declaresAny());
        self::assertNull($resolver->grantFor('ines', self::record('u-1'), 'read'), 'fail closed');
    }

    public function testAnIncompleteAskIsDecidedWithoutReadingAnything(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->expects(self::never())->method('findAllWithConfigurationKey');
        $resolver = $this->resolver($schemas);

        self::assertNull($resolver->grantFor(null, self::record('u-1'), 'read'));
        self::assertNull($resolver->grantFor('', self::record('u-1'), 'read'));
        self::assertNull($resolver->grantFor('ines', self::record(null), 'read'));
        self::assertNull($resolver->grantFor('ines', self::record(''), 'read'));
        self::assertNull($resolver->grantFor('ines', self::record('u-1'), 'manage'), 'manage is never granted by a relationship');
    }

    public function testAPersonalTokenActsUnderItsOwnPrefixedId(): void
    {
        self::assertSame('app-password:abc', PersonalTokenGrantStore::actorId('abc'));
    }
}
