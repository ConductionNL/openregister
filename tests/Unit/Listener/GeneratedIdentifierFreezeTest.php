<?php

/**
 * GeneratedIdentifierFreezeTest
 *
 * The update guard that refuses a change to an issued generated identifier, tested on its own:
 * which updates it lets through, which it refuses, and what the refusal says.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations;
use OCA\OpenRegister\Listener\GeneratedIdentifierFreeze;
use OCA\OpenRegister\Listener\GeneratedIdentifierListener;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration;
use OCA\OpenRegister\Service\Schemas\IdentityRewriteScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Listener\GeneratedIdentifierFreeze::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Listener\GeneratedIdentifierDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\IdentityRewriteScope::class)]
class GeneratedIdentifierFreezeTest extends TestCase
{
    private function freezeFor(array $properties): GeneratedIdentifierFreeze
    {
        $schema = new Schema();
        $schema->setProperties($properties);
        $mapper = $this->createMock(SchemaMapperInterface::class);
        $mapper->method('find')->willReturn($schema);

        return new GeneratedIdentifierFreeze(
            new GeneratedIdentifierDeclarations(schemaMapper: $mapper, logger: new NullLogger())
        );
    }

    private function declared(string $sequence = 'case'): array
    {
        return [
            'type' => 'string',
            GeneratedIdentifierDeclaration::ANNOTATION => [
                'sequence' => $sequence,
                'format'   => 'Z-{year}-{seq:5}',
                'resetOn'  => 'year',
            ],
        ];
    }

    private function objectWith(array $body): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setSchema('777');
        $object->setObject($body);
        return $object;
    }

    private function update(array $after, ?array $before): ObjectUpdatingEvent
    {
        $old = null;
        if ($before !== null) {
            $old = $this->objectWith(body: $before);
        }

        return new ObjectUpdatingEvent($this->objectWith(body: $after), $old);
    }

    public function testTheRefusalNamesTheFieldAndTheIssuedValue(): void
    {
        $event = $this->update(after: ['identifier' => 'Z-2026-00009'], before: ['identifier' => 'Z-2026-00001']);

        $this->freezeFor(['identifier' => $this->declared()])->apply($event);

        $this->assertTrue($event->isPropagationStopped());
        $this->assertSame(
            [
                'code'     => GeneratedIdentifierListener::ERROR_CODE,
                'message'  => '"identifier" is a generated identifier and cannot be changed. It was issued as "Z-2026-00001".',
                'property' => 'identifier',
                'issued'   => 'Z-2026-00001',
            ],
            $event->getErrors()
        );
    }

    public function testAnEventWithoutAnOldObjectIsLeftAlone(): void
    {
        $event = $this->update(after: ['identifier' => 'Z-2026-00009'], before: null);

        $this->freezeFor(['identifier' => $this->declared()])->apply($event);

        $this->assertFalse($event->isPropagationStopped());
        $this->assertSame([], $event->getErrors());
    }

    public function testAnIdentifierThatWasNeverIssuedMayBeSet(): void
    {
        $event = $this->update(after: ['identifier' => 'Z-2026-00009'], before: ['identifier' => '']);

        $this->freezeFor(['identifier' => $this->declared()])->apply($event);

        $this->assertFalse($event->isPropagationStopped());
    }

    public function testTheSameValueOfAnotherTypeIsNotARenumbering(): void
    {
        $event = $this->update(after: ['identifier' => 42], before: ['identifier' => '42']);

        $this->freezeFor(['identifier' => $this->declared()])->apply($event);

        $this->assertFalse($event->isPropagationStopped());
    }

    public function testAChangedPropertyThatIsNotDeclaredIsAllowed(): void
    {
        $event = $this->update(
            after: ['identifier' => 'Z-2026-00001', 'reference' => 'new'],
            before: ['identifier' => 'Z-2026-00001', 'reference' => 'old']
        );

        $this->freezeFor(['identifier' => $this->declared(), 'reference' => ['type' => 'string']])->apply($event);

        $this->assertFalse($event->isPropagationStopped());
    }

    public function testTheSecondOfTwoIdentifiersIsGuardedToo(): void
    {
        $event = $this->update(
            after: ['identifier' => 'Z-2026-00001', 'archiveNumber' => 'A-2026-00002'],
            before: ['identifier' => 'Z-2026-00001', 'archiveNumber' => 'A-2026-00001']
        );

        $this->freezeFor(['identifier' => $this->declared(), 'archiveNumber' => $this->declared(sequence: 'archive')])
            ->apply($event);

        $this->assertTrue($event->isPropagationStopped());
        $this->assertSame('archiveNumber', $event->getErrors()['property'] ?? null);
        $this->assertSame('A-2026-00001', $event->getErrors()['issued'] ?? null);
    }

    public function testInsideTheRewriteScopeAChangeIsAllowed(): void
    {
        $event  = $this->update(after: ['identifier' => '2026-0001'], before: ['identifier' => 'Z-2026-00001']);
        $freeze = $this->freezeFor(['identifier' => $this->declared()]);

        (new IdentityRewriteScope())->run(fn () => $freeze->apply($event));

        $this->assertFalse($event->isPropagationStopped());
        $this->assertSame([], $event->getErrors());
    }

    public function testASchemaWithoutDeclarationsAllowsEveryChange(): void
    {
        $event = $this->update(after: ['identifier' => 'b'], before: ['identifier' => 'a']);

        $this->freezeFor(['identifier' => ['type' => 'string']])->apply($event);

        $this->assertFalse($event->isPropagationStopped());
    }
}
