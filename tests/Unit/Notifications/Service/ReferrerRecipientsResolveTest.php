<?php

/**
 * Direct tests for ReferrerRecipients::resolve.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ReferringObjectsInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ReadableRecipients;
use OCA\OpenRegister\Notifications\Service\Notification\ReadTarget;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;
use OCA\OpenRegister\Notifications\Service\Notification\ReferrerRecipients;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Resolving a referrers recipient block: the objects that point at the triggering object, their nested recipients,
 * and only the users who may read the triggering object.
 */
class ReferrerRecipientsResolveTest extends TestCase
{
    /** @var array<int, array{list<string>, int, int, string}> */
    private array $asked = [];

    /** @var array<string, mixed>|null */
    private ?array $filtered = null;

    /**
     * Referrers of the object itself resolve through the nested resolver, deduplicated and read-filtered.
     *
     * @return void
     */
    public function testResolvesReferrersOfTheObject(): void
    {
        $a = $this->object('r-a', ['melding' => 'u-1', 'behandelaar' => 'jan']);
        $b = $this->object('r-b', ['melding' => ['u-9', 'u-1'], 'behandelaar' => 'piet']);
        $c = $this->object('r-c', ['melding' => 'u-other']);
        $service = $this->service(['u-1' => [$a, $b, $c, 'not-an-object']]);

        $nestedSeen = [];
        $nested = static function (array $recipients, RecipientSource $source) use (&$nestedSeen): array {
            $nestedSeen[] = [$recipients, $source->object?->getUuid(), $source->context, $source->data];
            return ['uids' => [(string)$source->data['behandelaar'], 'admin'], 'unresolved' => [['id' => 'n-'.$source->object?->getUuid()]]];
        };

        $result = $service->resolve(
            ['register' => 'zaken', 'schema' => 'zaak', 'property' => 'melding', 'recipients' => [['kind' => 'field']]],
            new RecipientSource(data: [], object: $this->object('u-1', [], '7'), context: ['event' => 'x'], roleGroups: ['g']),
            $nested
        );

        self::assertSame([[['u-1'], 2, 1, 'melding']], $this->asked);
        self::assertSame(['jan', 'admin', 'piet'], $this->filtered['uids']);
        self::assertSame('u-1', $this->filtered['object']->getUuid());
        self::assertSame(['jan', 'admin', 'piet'], $result['uids']);
        self::assertSame([['id' => 'n-r-a'], ['id' => 'n-r-b']], $result['unresolved']);
        self::assertSame(
            [
                [[['kind' => 'field']], 'r-a', ['event' => 'x'], ['id' => 'r-a', 'melding' => 'u-1', 'behandelaar' => 'jan']],
                [[['kind' => 'field']], 'r-b', ['event' => 'x'], ['id' => 'r-b', 'melding' => ['u-9', 'u-1'], 'behandelaar' => 'piet']],
            ],
            $nestedSeen
        );
    }//end testResolvesReferrersOfTheObject()

    /**
     * With 'of', the referred uuids come from that property, unique, at most ten; a failing read is skipped.
     *
     * @return void
     */
    public function testOfReadsUuidsFromTheProperty(): void
    {
        $uuids   = ['m-1', 'm-1', '', 5, 'm-2', 'm-3', 'm-4', 'm-5', 'm-6', 'm-7', 'm-8', 'm-9', 'm-10', 'm-11'];
        $service = $this->service(['m-2' => 'throw', 'm-3' => [$this->object('r-3', ['melding' => 'm-3'])]]);

        $result = $service->resolve(
            ['register' => 'zaken', 'schema' => 'zaak', 'property' => 'melding', 'of' => 'meldingen', 'recipients' => []],
            new RecipientSource(data: ['meldingen' => $uuids], object: $this->object('u-1', []), context: [], roleGroups: []),
            static fn (array $r, RecipientSource $s): array => ['uids' => ['jan'], 'unresolved' => []]
        );

        $asked = array_merge(...array_column($this->asked, 0));
        self::assertSame(['m-1', 'm-2', 'm-3', 'm-4', 'm-5', 'm-6', 'm-7', 'm-8', 'm-9', 'm-10'], $asked);
        self::assertSame(['jan'], $result['uids']);
    }//end testOfReadsUuidsFromTheProperty()

    /**
     * No triggering object, or an incomplete location, resolves nobody.
     *
     * @return void
     */
    public function testNoObjectOrNoLocationResolvesNobody(): void
    {
        $never = static fn (): array => self::fail('nested resolver must not run');

        self::assertSame(
            ['uids' => [], 'unresolved' => []],
            $this->service([])->resolve(['register' => 'zaken'], new RecipientSource(data: [], object: null, context: [], roleGroups: []), $never)
        );

        $result = $this->service([])->resolve(
            ['register' => 'zaken', 'schema' => 'zaak'],
            new RecipientSource(data: [], object: $this->object('u-1', []), context: [], roleGroups: []),
            $never
        );
        self::assertSame(
            ['uids' => [], 'unresolved' => [['kind' => 'referrers', 'id' => 'zaken/zaak', 'reason' => 'register or schema not found']]],
            $result
        );
        self::assertSame([], $this->asked);
    }//end testNoObjectOrNoLocationResolvesNobody()

    /**
     * An unknown register or schema is reported as unresolved.
     *
     * @return void
     */
    public function testUnknownRegisterIsUnresolved(): void
    {
        $result = $this->service([], registerFails: true)->resolve(
            ['register' => 'nope', 'schema' => 'zaak', 'property' => 'melding', 'recipients' => []],
            new RecipientSource(data: [], object: $this->object('u-1', []), context: [], roleGroups: []),
            static fn (): array => ['uids' => [], 'unresolved' => []]
        );

        self::assertSame([['kind' => 'referrers', 'id' => 'nope/zaak', 'reason' => 'register or schema not found']], $result['unresolved']);
        self::assertSame([], $result['uids']);
    }//end testUnknownRegisterIsUnresolved()

    /**
     * More than 200 referrers are truncated and reported.
     *
     * @return void
     */
    public function testTooManyReferrersAreTruncated(): void
    {
        $rows = [];
        for ($i = 0; $i < 205; $i++) {
            $rows[] = $this->object('r-'.$i, ['melding' => 'u-1']);
        }

        $calls  = 0;
        $result = $this->service(['u-1' => $rows])->resolve(
            ['register' => 'zaken', 'schema' => 'zaak', 'property' => 'melding', 'recipients' => []],
            new RecipientSource(data: [], object: $this->object('u-1', []), context: [], roleGroups: []),
            static function () use (&$calls): array {
                $calls++;
                return ['uids' => [], 'unresolved' => []];
            }
        );

        self::assertSame(200, $calls);
        self::assertSame(
            [['kind' => 'referrers', 'id' => 'referrers-truncated', 'reason' => 'stopped at 200 of 205 referring objects']],
            $result['unresolved']
        );
        self::assertNull($this->filtered);
    }//end testTooManyReferrersAreTruncated()

    /**
     * When the triggering object's schema cannot be read, no user is returned.
     *
     * @return void
     */
    public function testUnreadableSchemaReturnsNoUsers(): void
    {
        $result = $this->service(['u-1' => [$this->object('r-a', ['melding' => 'u-1'])]], objectSchemaFails: true)->resolve(
            ['register' => 'zaken', 'schema' => 'zaak', 'property' => 'melding', 'recipients' => []],
            new RecipientSource(data: [], object: $this->object('u-1', [], '99'), context: [], roleGroups: []),
            static fn (): array => ['uids' => ['jan'], 'unresolved' => []]
        );

        self::assertSame([], $result['uids']);
        self::assertNull($this->filtered);
    }//end testUnreadableSchemaReturnsNoUsers()

    /**
     * The service with mapped register 1 and schema 2, and referrers per referred uuid.
     *
     * @param array<string, list<mixed>|string> $referrers         Rows per uuid, or 'throw'.
     * @param bool                              $registerFails     Whether the register lookup throws.
     * @param bool                              $objectSchemaFails Whether the triggering object's schema lookup throws.
     *
     * @return ReferrerRecipients
     */
    private function service(array $referrers, bool $registerFails = false, bool $objectSchemaFails = false): ReferrerRecipients
    {
        $this->asked    = [];
        $this->filtered = null;

        $register = new Register();
        $register->setId(1);
        $registers = $this->createMock(RegisterMapperInterface::class);
        if ($registerFails === true) {
            $registers->method('find')->willThrowException(new RuntimeException('no register'));
        } else {
            $registers->method('find')->willReturn($register);
        }

        $schema = new Schema();
        $schema->setId(2);
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('find')->willReturnCallback(static function (string|int $id) use ($schema, $objectSchemaFails): Schema {
            if ($objectSchemaFails === true && (string)$id === '99') {
                throw new RuntimeException('no schema');
            }

            return $schema;
        });

        $relations = $this->createMock(ReferringObjectsInterface::class);
        $relations->method('referringTo')->willReturnCallback(
            function (array $uuids, int $schemaId, int $registerId, string $fieldName) use ($referrers): array {
                $this->asked[] = [$uuids, $schemaId, $registerId, $fieldName];
                $rows          = ($referrers[$uuids[0]] ?? []);
                if ($rows === 'throw') {
                    throw new RuntimeException('read failed');
                }

                return $rows;
            }
        );

        /** @var ReadableRecipients&MockObject $readable */
        $readable = $this->createMock(ReadableRecipients::class);
        $readable->method('filter')->willReturnCallback(function (array $uids, ReadTarget $target): array {
            $this->filtered = ['uids' => $uids, 'object' => $target->object];
            return $uids;
        });

        return new ReferrerRecipients($this->catalog(registers: $registers, schemas: $schemas), $relations, $readable, $this->createMock(LoggerInterface::class));
    }//end service()

    /**
     * An object with a uuid and data.
     *
     * @param string               $uuid   Uuid.
     * @param array<string, mixed> $data   Data.
     * @param string               $schema Schema id.
     *
     * @return ObjectEntity
     */
    private function object(string $uuid, array $data, string $schema = '2'): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setUuid($uuid);
        $object->setObject($data);
        $object->setSchema($schema);

        return $object;
    }//end object()

    /**
     * A catalog handing out the given register and schema mappers.
     *
     * @param RegisterMapperInterface $registers The register mapper.
     * @param SchemaMapperInterface   $schemas   The schema mapper.
     *
     * @return RegisterSchemaCatalogInterface
     */
    private function catalog(RegisterMapperInterface $registers, SchemaMapperInterface $schemas): RegisterSchemaCatalogInterface {
        $catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
        $catalog->method('registers')->willReturn($registers);
        $catalog->method('schemas')->willReturn($schemas);
        return $catalog;
    }
}//end class
