<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Db methods no test called that shape a row:
 * MagicRowMetadata::columns (every write field as a prefixed column, JSON
 * fields encoded and empty ones null, only known linked types added),
 * RbacAccessCall::columns (rule columns under the call's prefix) and
 * RegisterJson::serialise (schema list ids only, dates as ISO 8601, link
 * columns underscored, usage counts the groups).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicRowMetadata;
use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\Register\RegisterJson;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class DbRowShapesDirectTest extends TestCase
{
    public function testColumnsEncodeJsonFieldsAndAddKnownLinkedTypes(): void
    {
        $schema = new Schema();
        $schema->setConfiguration(['linkedTypes' => ['mail', 'unknown']]);
        $metadata = new MagicRowMetadata($this->createStub(ContainerInterface::class));

        $columns = $metadata->columns(
            [
                'uuid' => 'u-1',
                'files' => [],
                'relations' => ['eigenaar' => 'u-2'],
                'locked' => '{"user":"jan"}',
                'mail' => [12],
                'authorization' => ['read' => ['x']],
            ],
            $schema
        );

        $this->assertSame('u-1', $columns['_uuid']);
        $this->assertNull($columns['_files']);
        $this->assertSame('{"eigenaar":"u-2"}', $columns['_relations']);
        $this->assertSame('{"user":"jan"}', $columns['_locked']);
        $this->assertSame('[12]', $columns['_mail']);
        $this->assertNull($columns['_created']);
        $this->assertArrayNotHasKey('_unknown', $columns);
        $this->assertArrayNotHasKey('_authorization', $columns);
        $this->assertCount(34, $columns);
    }

    public function testRbacCallColumnsCarryThePrefix(): void
    {
        $schema = new Schema();
        $call   = new RbacAccessCall($schema, 't.');

        $this->assertSame('t.', $call->columns()->prefix);
        $this->assertSame('t._authorization', $call->authorizationColumn());
        $this->assertFalse($call->callerIsAdmin());
        $call->userGroups = ['admin'];
        $this->assertTrue($call->callerIsAdmin());
        $call->administrator = false;
        $this->assertFalse($call->callerIsAdmin());
    }

    public function testRegisterJsonSerialise(): void
    {
        $fields = [
            'id' => 3, 'uuid' => 'r-3', 'slug' => 'zaken', 'title' => 'Zaken', 'version' => '1.0.0', 'description' => null,
            'schemas' => [4, 'zaak', ['id' => 5], null], 'source' => null, 'tablePrefix' => null, 'folder' => null,
            'updated' => new DateTimeImmutable('2026-12-06T10:00:00+00:00'), 'created' => null,
            'owner' => 'jan', 'application' => null, 'organisation' => 'o-1', 'authorization' => null,
            'groups' => ['a', 'b'], 'type' => null, 'languages' => null, 'configuration' => null, 'deleted' => null,
            'mail' => true, 'contacts' => false, 'notes' => null, 'todos' => null, 'calendar' => null, 'talk' => null, 'deck' => null,
        ];

        $json = (new RegisterJson())->serialise($fields);

        $this->assertSame([0 => 4, 1 => 'zaak'], $json['schemas']);
        $this->assertSame('2026-12-06T10:00:00+00:00', $json['updated']);
        $this->assertNull($json['created']);
        $this->assertSame([], $json['sharedWith']);
        $this->assertSame(2, $json['usage']['groups']);
        $this->assertNull($json['quota']['storage']);
        $this->assertTrue($json['_mail']);
        $this->assertFalse($json['_contacts']);
        $this->assertArrayHasKey('_deck', $json);
        $this->assertSame('zaken', $json['slug']);
    }
}
