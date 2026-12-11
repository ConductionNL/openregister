<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for GrantHolderCeiling::sharerFor, no test called before: a
 * share is made in the folder owner's account, and only when the holder may
 * read the object and asks for no permission beyond their ceiling; a folder
 * without an owner, a holder who cannot read, a record without a schema and
 * any permission above the ceiling are refused.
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
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantHolderCeiling;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Throwable;

class GrantHolderSharerDirectTest extends TestCase
{
    /**
     * A ceiling whose schema rules give the listed actions.
     *
     * @param array<int, string> $give The actions given.
     *
     * @return GrantHolderCeiling The ceiling.
     */
    private function ceiling(array $give): GrantHolderCeiling
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('find')->willReturn(new Schema());
        $rules = $this->createMock(PermissionHandlerInterface::class);
        $rules->method('hasPermission')->willReturnCallback(
            static fn (PermissionAsk $ask): bool => in_array($ask->action, $give, true)
        );

        return new GrantHolderCeiling(schemas: $schemas, permissions: $rules);
    }

    private function folder(?string $owner): Folder
    {
        $user = null;
        if ($owner !== null) {
            $user = $this->createMock(IUser::class);
            $user->method('getUID')->willReturn($owner);
        }

        $folder = $this->createMock(Folder::class);
        $folder->method('getOwner')->willReturn($user);
        return $folder;
    }

    private static function record(?string $schema = '12'): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setUuid('record-1');
        $object->setSchema($schema);
        return $object;
    }

    private static function refused(callable $share): string
    {
        try {
            $share();
        } catch (Throwable $e) {
            return $e::class.': '.$e->getMessage();
        }

        return 'not refused';
    }

    public function testAShareWithinTheCeilingIsMadeInTheFolderOwnersAccount(): void
    {
        $readUpdate = (Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE);

        self::assertSame('ines', $this->ceiling(['read'])->sharerFor(self::record(), $this->folder('ines'), 'service', Constants::PERMISSION_READ));
        self::assertSame('ines', $this->ceiling(['read', 'update'])->sharerFor(self::record(), $this->folder('ines'), 'service', $readUpdate));
        self::assertSame('ines', $this->ceiling(['read'])->sharerFor(self::record(), $this->folder('ines'), 'service', 0));
    }

    public function testEveryShareOutsideTheCeilingIsRefused(): void
    {
        $refusal = 'A share cannot carry more than you may do with this object';
        $cases   = [
            'no folder owner'      => fn () => $this->ceiling(['read'])->sharerFor(
                self::record(),
                $this->folder(null),
                'service',
                Constants::PERMISSION_READ
            ),
            'holder cannot read'   => fn () => $this->ceiling(['update'])->sharerFor(self::record(), $this->folder('ines'), 'service', 0),
            'no schema'            => fn () => $this->ceiling(['read'])->sharerFor(self::record(null), $this->folder('ines'), 'service', 0),
            'update above reading' => fn () => $this->ceiling(['read'])->sharerFor(
                self::record(),
                $this->folder('ines'),
                'service',
                (Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE)
            ),
            'delete above update'  => fn () => $this->ceiling(['read', 'update'])->sharerFor(
                self::record(),
                $this->folder('ines'),
                'service',
                Constants::PERMISSION_DELETE
            ),
            'share right'          => fn () => $this->ceiling(['read', 'update', 'delete'])->sharerFor(
                self::record(),
                $this->folder('ines'),
                'service',
                (Constants::PERMISSION_READ | Constants::PERMISSION_SHARE)
            ),
        ];

        foreach ($cases as $name => $share) {
            self::assertSame(NotAuthorizedException::class.': '.$refusal, self::refused($share), $name);
        }
    }

    public function testARecordWithoutASchemaIsNotLookedUp(): void
    {
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->expects(self::never())->method('find');
        $rules = $this->createMock(PermissionHandlerInterface::class);
        $rules->method('hasPermission')->willReturn(true);

        self::assertSame(0, (new GrantHolderCeiling(schemas: $schemas, permissions: $rules))->held(self::record(''), 'service'));
    }
}
