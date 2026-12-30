<?php

/**
 * IntegrationsMapperRegistrar registers the hand-built WebhookMapper.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\IntegrationsMapperRegistrar;
use OCA\OpenRegister\Db\MapperRegistrar;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Tests\Unit\AppHost\FactoryWiringAssertions;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\IntegrationsMapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapperRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapperWiring::class)]
#[UsesClass(\OCA\OpenRegister\Db\Support\SecretAtRest::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\WebhookMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ServiceAliases::class)]
#[UsesClass(\OCA\OpenRegister\Db\Support\OpenedSecretMemo::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class IntegrationsMapperRegistrarWebhookTest extends TestCase {
	use FactoryWiringAssertions;

	/**
	 * The Integrations registrar registers the WebhookMapper factory, and the Core one no longer does.
	 *
	 * @return void
	 */
	public function testTheWebhookMapperIsRegisteredByItsOwnArea(): void {
		$integrations = new RecordingRegistrationContext();
		IntegrationsMapperRegistrar::register(context: $integrations);
		$core = new RecordingRegistrationContext();
		MapperRegistrar::register(context: $core);

		$this->assertSame([WebhookMapper::class], $integrations->services);
		$this->assertNotContains(WebhookMapper::class, $core->services);
	}//end testTheWebhookMapperIsRegisteredByItsOwnArea()

	/**
	 * The factory builds a WebhookMapper and asks for the same services, in the same order, as before the move.
	 *
	 * @return void
	 */
	public function testTheFactoryBuildsTheMapperFromTheSameServices(): void {
		$context = new RecordingRegistrationContext();
		IntegrationsMapperRegistrar::register(context: $context);

		$asked = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked) {
				$asked[] = $id;
				return $this->createMock($id);
			}
		);

		$mapper = $context->factories[WebhookMapper::class]($container);
		$this->assertInstanceOf(WebhookMapper::class, $mapper);
		// Without the interception cache, webhook CRUD never invalidates the flag WebhookService caches.
		// The secret is held by the mapper's WebhookSecretSeal; the check descends into it and finds it there.
		$this->assertFactorySuppliedEveryOptionalDependency(
			service: $mapper,
			properties: ['OCA\\OpenRegister\\Db\\WebhookMapper::$secrets' => 'secretSeal']
		);
		$this->assertSame(
			[
				'OCP\IDBConnection',
				'OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface',
				'OCP\IAppConfig',
				'OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface',
				'OCP\Security\ICrypto',
				'Psr\Log\LoggerInterface',
				'OCP\IConfig',
			],
			$asked
		);
	}//end testTheFactoryBuildsTheMapperFromTheSameServices()
}//end class
