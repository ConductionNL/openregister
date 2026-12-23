<?php

declare(strict_types=1);

/**
 * ScopedObjectOperations: every scoped call reaches the object contract with the flags of its scope.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Contract\AccessScope;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\ScopedObjectOperations;
use OCA\OpenRegister\Service\Object\ScopedObjectReads;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for ScopedObjectOperations and ObjectService::withScope().
 */
#[CoversClass(ScopedObjectOperations::class)]
#[CoversClass(ScopedObjectReads::class)]
#[UsesClass(ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\RegisterSchemaSlugs::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
class ScopedObjectOperationsTest extends TestCase
{

    /**
     * Each scope and the [rbac, multitenancy] flags it must pass on.
     *
     * @return array<string, array{0: AccessScope, 1: bool, 2: bool}>
     */
    public static function scopes(): array
    {
        return [
            'caller'       => [AccessScope::Caller, true, true],
            'skip rbac'    => [AccessScope::SkipRbac, false, true],
            'skip tenancy' => [AccessScope::SkipTenancy, true, false],
            'system'       => [AccessScope::System, false, false],
        ];
    }//end scopes()

    /**
     * Every scoped method, with its arguments, the arguments the flagged method
     * gets before the flags, where the flags go, and what it returns.
     *
     * @return array<string, array{0: string, 1: array<int, mixed>, 2: array<int, mixed>, 3: string, 4: mixed}>
     */
    private static function calls(): array
    {
        $entity    = new ObjectEntity();
        $find      = new ObjectFindOptions();
        $search    = new SearchOptions();
        $selection = new ObjectSelection();
        $slugs     = new RegisterSchemaSlugs(register: 'r', schema: 's');
        $render    = new RenderSelection(extend: [], filter: [], fields: [], unset: []);
        $patch     = new ObjectPatch(objectId: 'id-1', data: ['a' => 1]);
        $deletion  = new ObjectDeletion(uuid: 'id-1');
        $save      = new ObjectSaveOptions();
        $bulk      = new BulkSaveOptions();

        // Flags 'after' the given arguments, or 'between' the first argument and the last.
        return [
            'find'                   => ['find', ['id-1', $find], ['id-1', $find], 'after', $entity],
            'findSilent'             => ['findSilent', ['id-1', $find], ['id-1', $find], 'after', $entity],
            'findAll'                => ['findAll', [['limit' => 1]], [['limit' => 1]], 'after', [$entity]],
            'listObjects'            => ['listObjects', [['_count' => true]], [['_count' => true]], 'after', 3],
            'getLogs'                => ['getLogs', ['id-1', ['x' => 1]], ['id-1', ['x' => 1]], 'after', [['log']]],
            'searchObjects'          => ['searchObjects', [['q' => 1], $search], [['q' => 1], $search], 'between', [$entity]],
            'searchObjectsPaginated' => ['searchObjectsPaginated', [['q' => 1], $search], [['q' => 1], $search], 'between', ['results' => []]],
            'countSearchObjects'     => ['countSearchObjects', [['q' => 1], $selection], [['q' => 1], $selection], 'between', 7],
            'searchObjectsBySlug'    => ['searchObjectsBySlug', [$slugs, ['f' => 1]], [$slugs, ['f' => 1]], 'after', [$entity]],
            'getObjectUses'          => ['getObjectUses', ['id-1', ['q' => 1]], ['id-1', ['q' => 1]], 'after', ['results' => []]],
            'getObjectUsedBy'        => ['getObjectUsedBy', ['id-1', ['q' => 1]], ['id-1', ['q' => 1]], 'after', ['results' => []]],
            'renderEntity'           => ['renderEntity', [$entity, $render], [$entity, $render], 'after', ['id' => 'id-1']],
            'createObject'           => ['createObject', [['a' => 1]], [['a' => 1]], 'after', $entity],
            'updateObject'           => ['updateObject', ['id-1', ['a' => 1]], ['id-1', ['a' => 1]], 'after', $entity],
            'patchObject'            => ['patchObject', [$patch], [$patch], 'after', $entity],
            'deleteObject'           => ['deleteObject', [$deletion], [$deletion], 'after', true],
            'deleteObjects'          => ['deleteObjects', [['id-1', 'id-2']], [['id-1', 'id-2']], 'after', ['id-1']],
            'saveObject'             => ['saveObject', [['a' => 1], $save], [['a' => 1], $save], 'after', $entity],
            'saveObjects'            => ['saveObjects', [[['a' => 1]], $bulk], [[['a' => 1]], $bulk], 'after', ['saved' => []]],
        ];
    }//end calls()

    /**
     * Every scoped method crossed with every scope.
     *
     * @return array<string, array{0: AccessScope, 1: bool, 2: bool, 3: string, 4: array<int, mixed>, 5: array<int, mixed>, 6: string, 7: mixed}>
     */
    public static function scopedCalls(): array
    {
        $cases = [];
        foreach (self::scopes() as $scopeLabel => [$scope, $rbac, $tenancy]) {
            foreach (self::calls() as $callLabel => [$method, $args, $expected, $where, $result]) {
                $cases[$callLabel.' as '.$scopeLabel] = [$scope, $rbac, $tenancy, $method, $args, $expected, $where, $result];
            }
        }

        return $cases;
    }//end scopedCalls()

    /**
     * A scoped call passes its arguments on, adds the scope's two flags, and returns what it got.
     *
     * @param AccessScope       $scope    The scope.
     * @param bool              $rbac     The RBAC flag the scope stands for.
     * @param bool              $tenancy  The multitenancy flag the scope stands for.
     * @param string            $method   The method.
     * @param array<int, mixed> $args     The scoped call's arguments.
     * @param array<int, mixed> $expected The flagged call's arguments without the flags.
     * @param string            $where    Where the flags go: 'after' the arguments or 'between' first and last.
     * @param mixed             $result   What the flagged call returns.
     *
     * @return void
     */
    #[DataProvider('scopedCalls')]
    public function testAScopedCallPassesTheFlagsOfItsScope(
        AccessScope $scope,
        bool $rbac,
        bool $tenancy,
        string $method,
        array $args,
        array $expected,
        string $where,
        mixed $result
    ): void {
        $flagged = [...$expected, $rbac, $tenancy];
        if ($where === 'between') {
            $flagged = [$expected[0], $rbac, $tenancy, $expected[1]];
        }

        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->once())
            ->method($method)
            ->with(...array_map(fn ($value) => $this->identicalTo($value), $flagged))
            ->willReturn($result);

        $scoped = new ScopedObjectOperations(objects: $objects, scope: $scope);

        $this->assertSame($result, $scoped->{$method}(...$args));
    }//end testAScopedCallPassesTheFlagsOfItsScope()

    /**
     * A system-scoped find skips both checks and a caller-scoped find applies both.
     *
     * @return void
     */
    public function testSystemSkipsBothChecksAndCallerAppliesBoth(): void
    {
        $seen    = [];
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->method('find')->willReturnCallback(
            function (int|string $id, ?ObjectFindOptions $options, bool $rbac, bool $tenancy) use (&$seen): ?ObjectEntity {
                $seen[] = [$id, $rbac, $tenancy];
                return null;
            }
        );

        (new ScopedObjectOperations(objects: $objects, scope: AccessScope::System))->find('a');
        (new ScopedObjectOperations(objects: $objects, scope: AccessScope::Caller))->find('b');

        $this->assertSame([['a', false, false], ['b', true, true]], $seen);
    }//end testSystemSkipsBothChecksAndCallerAppliesBoth()

    /**
     * ObjectService::withScope() returns the scoped operations bound to itself and that scope.
     *
     * @return void
     */
    public function testObjectServiceWithScopeBindsItselfAndTheScope(): void
    {
        $service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();

        $scoped = $service->withScope(AccessScope::System);

        $this->assertInstanceOf(ScopedObjectOperations::class, $scoped);
        $reads = new ReflectionClass(ScopedObjectReads::class);
        $this->assertSame($service, $reads->getProperty('objects')->getValue($scoped));
        $this->assertSame(AccessScope::System, $reads->getProperty('scope')->getValue($scoped));
    }//end testObjectServiceWithScopeBindsItselfAndTheScope()
}//end class
