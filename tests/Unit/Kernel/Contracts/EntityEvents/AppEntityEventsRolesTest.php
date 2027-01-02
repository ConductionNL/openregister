<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The application, configuration and organisation events are three roles: each
 * role declares exactly its three events, AppEntityEventsInterface is a facade
 * that only extends them, every role is bound to the publisher, and each mapper
 * depends on its own role only.
 *
 * @spec exclude interface split, no behaviour change (ConductionNL/openregister#16978)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\EntityEvents;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ApplicationMapper;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\AppEntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\ApplicationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\ConfigurationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\OrganisationEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents;
use OCA\OpenRegister\Service\Registers\OrganisationSourceEvents;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

class AppEntityEventsRolesTest extends TestCase
{
    /**
     * The publisher each role is bound to.
     *
     * @var array<class-string, class-string>
     */
    private const PUBLISHERS = [
        ApplicationEventsInterface::class   => ApplicationConfigurationEvents::class,
        ConfigurationEventsInterface::class => ApplicationConfigurationEvents::class,
        OrganisationEventsInterface::class  => OrganisationSourceEvents::class,
    ];

    /**
     * @return array<string, array{class-string, class-string, list<string>}>
     */
    public static function roles(): array
    {
        return [
            'application'   => [
                ApplicationEventsInterface::class,
                ApplicationMapper::class,
                ['applicationCreated', 'applicationDeleted', 'applicationUpdated'],
            ],
            'configuration' => [
                ConfigurationEventsInterface::class,
                ConfigurationMapper::class,
                ['configurationCreated', 'configurationDeleted', 'configurationUpdated'],
            ],
            'organisation'  => [
                OrganisationEventsInterface::class,
                OrganisationMapper::class,
                ['organisationCreated', 'organisationDeleted', 'organisationUpdated'],
            ],
        ];
    }

    /**
     * @param class-string $interface The interface to read.
     *
     * @return list<string> The methods the interface itself declares, sorted.
     */
    private function declared(string $interface): array
    {
        $names = [];
        foreach ((new ReflectionClass($interface))->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() === $interface) {
                $names[] = $method->getName();
            }
        }

        sort($names);

        return $names;
    }

    #[DataProvider('roles')]
    public function testTheRoleDeclaresExactlyItsThreeEvents(string $role, string $mapper, array $events): void
    {
        self::assertSame($events, $this->declared($role));
    }

    public function testTheFacadeDeclaresNothingAndExtendsTheThreeRoles(): void
    {
        self::assertSame([], $this->declared(AppEntityEventsInterface::class));
        $parents = (new ReflectionClass(AppEntityEventsInterface::class))->getInterfaceNames();
        sort($parents);
        self::assertSame(
            [ApplicationEventsInterface::class, ConfigurationEventsInterface::class, OrganisationEventsInterface::class],
            $parents
        );
    }

    #[DataProvider('roles')]
    public function testThePublisherImplementsTheRoleAndTheRoleIsBoundToIt(string $role, string $mapper, array $events): void
    {
        $publisher = self::PUBLISHERS[$role];
        self::assertTrue(is_subclass_of($publisher, $role));
        self::assertTrue(is_subclass_of(EntityEventsInterface::class, $role));
        self::assertSame($publisher, CoreServiceBindings::BINDINGS[$role] ?? null);
    }

    #[DataProvider('roles')]
    public function testTheMapperDependsOnItsOwnRoleOnly(string $role, string $mapper, array $events): void
    {
        $constructor = (new ReflectionClass($mapper))->getConstructor();
        self::assertNotNull($constructor);

        // A mapper may take its role through a constructor bundle (such as ApplicationMapperServices), so look one level in.
        $parameters = $constructor->getParameters();
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && str_ends_with($type->getName(), 'MapperServices') && class_exists($type->getName())) {
                $parameters = array_merge($parameters, ((new ReflectionClass($type->getName()))->getConstructor()?->getParameters() ?? []));
            }
        }

        $eventTypes = [];
        foreach ($parameters as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && str_contains($type->getName(), '\\EntityEvents')) {
                $eventTypes[] = $type->getName();
            }
        }

        self::assertSame([$role], $eventTypes);
    }
}
