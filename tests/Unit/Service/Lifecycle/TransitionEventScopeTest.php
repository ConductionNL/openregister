<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * TransitionEventScope::of directly: the register and schema a transition
 * event advertises, as slugs under the slug contract and as ids without it,
 * falling back to the id when a slug is missing or its lookup fails.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionEventScope;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEventScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class TransitionEventScopeTest extends TestCase
{
    /**
     * Reads the register slug.
     *
     * @var RegisterMapperInterface&MockObject
     */
    private RegisterMapperInterface&MockObject $registers;

    /**
     * Reads the schema slug.
     *
     * @var SchemaMapperInterface&MockObject
     */
    private SchemaMapperInterface&MockObject $schemas;

    /**
     * Holds the slug-contract flag.
     *
     * @var IAppConfig&MockObject
     */
    private IAppConfig&MockObject $config;

    /**
     * Takes the debug line of a missed slug.
     *
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->registers = $this->createMock(RegisterMapperInterface::class);
        $this->schemas   = $this->createMock(SchemaMapperInterface::class);
        $this->config    = $this->createMock(IAppConfig::class);
        $this->logger    = $this->createMock(LoggerInterface::class);
    }

    public function testSlugContractAdvertisesBothSlugs(): void
    {
        $this->contract('yes');
        $this->registers->expects($this->once())->method('find')->with('7')->willReturn($this->register('cases'));
        $this->schemas->expects($this->once())->method('find')->with('12', [], true, false)->willReturn($this->schema('case'));

        $ref = $this->scope()->of($this->object());

        $this->assertSame('cases', $ref->register);
        $this->assertSame('case', $ref->schema);
    }

    public function testOptedOutInstanceKeepsTheIdsWithoutLookups(): void
    {
        $this->contract('no');
        $this->registers->expects($this->never())->method('find');
        $this->schemas->expects($this->never())->method('find');

        $ref = $this->scope()->of($this->object());

        $this->assertSame('7', $ref->register);
        $this->assertSame('12', $ref->schema);
    }

    public function testFailedLookupKeepsTheIdAndLogsItsKind(): void
    {
        $this->contract('yes');
        $this->registers->method('find')->willReturn($this->register('cases'));
        $this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
        $this->logger->expects($this->once())->method('debug')->with(
            '[TransitionEngine] Schema slug not resolved, keeping the id',
            ['schema' => '12', 'exception' => 'gone']
        );

        $ref = $this->scope()->of($this->object());

        $this->assertSame('cases', $ref->register);
        $this->assertSame('12', $ref->schema);
    }

    public function testEmptySlugKeepsTheId(): void
    {
        $this->contract('yes');
        $this->registers->method('find')->willReturn($this->register(''));
        $this->schemas->method('find')->willReturn($this->schema('case'));
        $this->logger->expects($this->never())->method('debug');

        $ref = $this->scope()->of($this->object());

        $this->assertSame('7', $ref->register);
        $this->assertSame('case', $ref->schema);
    }

    private function contract(string $value): void
    {
        $this->config->method('getValueString')
            ->with('openregister', TransitionEventScope::SLUG_CONTRACT_FLAG, TransitionEventScope::SLUG_CONTRACT_DEFAULT)
            ->willReturn($value);
    }

    private function scope(): TransitionEventScope
    {
        return new TransitionEventScope(
            registerMapper: $this->registers,
            schemaMapper: $this->schemas,
            appConfig: $this->config,
            logger: $this->logger,
        );
    }

    private function object(): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setRegister('7');
        $object->setSchema('12');
        return $object;
    }

    private function register(string $slug): Register
    {
        $register = new Register();
        $register->setSlug($slug);
        return $register;
    }

    private function schema(string $slug): Schema
    {
        $schema = new Schema();
        $schema->setSlug($slug);
        return $schema;
    }
}
