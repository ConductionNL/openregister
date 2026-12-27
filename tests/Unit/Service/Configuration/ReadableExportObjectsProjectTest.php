<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of ReadableExportObjects::project, which no test called by
 * name: no session user and an admin get the serialised object as it is;
 * anyone else gets only `@self` when the schema is unknown, and otherwise the
 * properties the property-RBAC handler leaves readable, with `@self` kept.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ReadableExportObjects;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ReadableExportObjectsProjectTest extends TestCase
{
    private const SERIALISED = ['@self' => ['id' => 'u-1'], 'naam' => 'Jan', 'bsn' => '123'];

    private function projector(?string $uid, bool $admin, ?PropertyAccessInterface $properties=null): ReadableExportObjects
    {
        $session = $this->createStub(IUserSession::class);
        $user    = null;
        if ($uid !== null) {
            $user = $this->createStub(IUser::class);
            $user->method('getUID')->willReturn($uid);
        }

        $session->method('getUser')->willReturn($user);
        $groups = $this->createStub(IGroupManager::class);
        $groups->method('isAdmin')->willReturn($admin);

        return new ReadableExportObjects($properties ?? $this->createStub(PropertyAccessInterface::class), $session, $groups, self::maskingReveal());
    }

    public function testNoUserAndAdminSeeEverything(): void
    {
        $this->assertSame(self::SERIALISED, $this->projector(null, false)->project(new ObjectEntity(), new Schema(), self::SERIALISED));
        $this->assertSame(self::SERIALISED, $this->projector('beheer', true)->project(new ObjectEntity(), new Schema(), self::SERIALISED));
    }

    public function testUnknownSchemaLeavesOnlySelf(): void
    {
        $this->assertSame(['@self' => ['id' => 'u-1']], $this->projector('jan', false)->project(new ObjectEntity(), null, self::SERIALISED));
    }

    public function testOthersGetTheReadablePropertiesWithSelfKept(): void
    {
        $properties = $this->createMock(PropertyAccessInterface::class);
        $properties->expects($this->once())->method('filterReadableProperties')->willReturnCallback(
            static function (Schema $schema, array $object): array {
                unset($object['bsn']);
                return $object;
            }
        );

        $projected = $this->projector('jan', false, $properties)->project(new ObjectEntity(), new Schema(), self::SERIALISED);

        $this->assertSame('Jan', $projected['naam']);
        $this->assertArrayNotHasKey('bsn', $projected);
        $this->assertSame(['id' => 'u-1'], $projected['@self']);
    }

    public function testAnExplicitRevealValueIsMaskedThroughTheRevealPort(): void
    {
        $schema = new Schema();
        $schema->setProperties(['naam' => ['type' => 'string'], 'bsn' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']]]);
        $properties = $this->createStub(PropertyAccessInterface::class);
        $properties->method('filterReadableProperties')->willReturnCallback(static fn (Schema $schema, array $object): array => $object);

        $projected = $this->projector('jan', false, $properties)->project(new ObjectEntity(), $schema, self::SERIALISED);

        $this->assertSame('Jan', $projected['naam']);
        $this->assertSame(ExplicitRevealRules::maskAll($schema, ['naam' => 'Jan', 'bsn' => '123'])['bsn'], $projected['bsn']);
        $this->assertNotSame('123', $projected['bsn']);
        $this->assertSame(['id' => 'u-1'], $projected['@self']);
    }

    /**
     * A RevealInterface that masks with the explicit-reveal rules ExplicitReveal applies and grants nothing.
     *
     * @return RevealInterface
     */
    private static function maskingReveal(): RevealInterface {
        return new class implements RevealInterface {
            public static function maskAll(?Schema $schema, array $object): array {
                return ExplicitRevealRules::maskAll(schema: $schema, object: $object);
            }

            public static function explicitProperties(?Schema $schema): array {
                return ExplicitRevealRules::explicitProperties(schema: $schema);
            }

            public static function maskChanges(?Schema $schema, array $changed): array {
                return ExplicitRevealRules::maskChanges(schema: $schema, changed: $changed);
            }

            public static function mask(mixed $value): string {
                return ExplicitRevealRules::mask(value: $value);
            }

            public function isGranted(array $objectIds, string $property): bool {
                return false;
            }

            public function trustedDuring(callable $operation): mixed {
                return $operation();
            }
        };
    }//end maskingReveal()
}
