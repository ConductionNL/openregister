<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ServiceRegistrar::register: the request-scoped services and published
 * readers are registered, the published slug-resolver contract resolves to
 * the shared resolver, and the CacheHandler factory builds a handler from
 * its stores, runtime and name-scope sources.
 *
 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectFileReaderInterface;
use OCA\OpenRegister\Contract\RegisterSlugResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\RegisterSlugResolver;
use OCA\OpenRegister\Service\ServiceRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class ServiceRegistrarTest extends TestCase
{
    /**
     * Run register() and return the factories it registered, by service name.
     *
     * @return array<string, callable>
     */
    private function factories(): array
    {
        $factories = [];
        $context   = $this->createStub(IRegistrationContext::class);
        $context->method('registerService')->willReturnCallback(
            static function (string $name, callable $factory) use (&$factories): void {
                $factories[$name] = $factory;
            }
        );

        ServiceRegistrar::register($context);

        return $factories;
    }

    /**
     * A container that answers every id with a stub of that interface, and records the ids asked.
     *
     * @param array<int, string> $asked The ids asked, filled in by reference.
     */
    private function container(array &$asked): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            function (string $id) use (&$asked) {
                $asked[] = $id;
                return $this->createStub($id);
            }
        );
        return $container;
    }

    public function testRegistersTheRequestScopedServicesAndPublishedReaders(): void
    {
        $factories = $this->factories();

        foreach ([
            LanguageService::class,
            RegisterSlugResolver::class,
            RegisterSlugResolverInterface::class,
            ObjectFileReaderInterface::class,
            ObjectFilesInterface::class,
            CacheHandler::class,
        ] as $name) {
            $this->assertArrayHasKey($name, $factories, $name.' is not registered');
        }

        $this->assertInstanceOf(LanguageService::class, ($factories[LanguageService::class])());
    }

    public function testPublishedSlugResolverIsTheSharedResolver(): void
    {
        $factories = $this->factories();
        $shared    = new \stdClass();
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->once())->method('get')->with(RegisterSlugResolver::class)->willReturn($shared);

        $this->assertSame($shared, ($factories[RegisterSlugResolverInterface::class])($container));
    }

    public function testCacheHandlerFactoryBuildsAHandlerFromItsCollaborators(): void
    {
        $factories = $this->factories();
        $asked     = [];

        $handler = ($factories[CacheHandler::class])($this->container($asked));

        $this->assertInstanceOf(CacheHandler::class, $handler);
        foreach ([
            'OCP\IDBConnection',
            'Psr\Log\LoggerInterface',
            'OCP\ICacheFactory',
            'OCP\IUserSession',
            'OCP\IGroupManager',
            'OCP\IAppConfig',
            'OCA\OpenRegister\Kernel\Contracts\RequestMetricsInterface',
        ] as $id) {
            $this->assertContains($id, $asked, 'the CacheHandler factory did not read '.$id);
        }
    }
}
