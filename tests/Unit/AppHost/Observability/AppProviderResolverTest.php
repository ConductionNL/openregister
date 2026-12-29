<?php

/**
 * AppProviderResolver looks up `<interface>::<appId>` in the calling app's own
 * container (OpenRegister's as the fallback) and returns the provider only when
 * it really implements the interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\AppHost\Observability
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-3.5
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use Countable;
use OCA\OpenRegister\AppHost\AppContainerLocator;
use OCA\OpenRegister\AppHost\Observability\AppProviderResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

/**
 * Tests for the per-app provider lookup.
 */
#[CoversClass(AppProviderResolver::class)]
class AppProviderResolverTest extends TestCase {

	/**
	 * A container that holds exactly the given entries.
	 *
	 * @param array<string, object> $entries Alias to service.
	 *
	 * @return ContainerInterface
	 */
	private function containerWith(array $entries): ContainerInterface {
		return new class ($entries) implements ContainerInterface {
			/**
			 * Constructor.
			 *
			 * @param array<string, object> $entries Alias to service.
			 */
			public function __construct(private array $entries) {
			}//end __construct()

			/**
			 * The entry for an id.
			 *
			 * @param string $id The id.
			 *
			 * @return mixed
			 */
			public function get(string $id): mixed {
				return $this->entries[$id];
			}//end get()

			/**
			 * Whether the id is held.
			 *
			 * @param string $id The id.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return array_key_exists($id, $this->entries);
			}//end has()
		};
	}//end containerWith()

	/**
	 * A resolver whose locator hands back the given container for app `leaf`.
	 *
	 * @param ContainerInterface $own  OpenRegister's container.
	 * @param ContainerInterface $leaf The container the locator returns.
	 *
	 * @return AppProviderResolver
	 */
	private function resolver(ContainerInterface $own, ContainerInterface $leaf): AppProviderResolver {
		$locator = $this->createMock(originalClassName: AppContainerLocator::class);
		$locator->expects($this->once())
			->method(constraint: 'findOr')
			->with('leaf', $own)
			->willReturn(value: $leaf);

		return new AppProviderResolver(container: $own, locator: $locator);
	}//end resolver()

	/**
	 * The provider registered under `<interface>::<appId>` in the app's container is returned.
	 *
	 * @return void
	 */
	public function testReturnsTheProviderFromTheAppsOwnContainer(): void {
		$provider = new \ArrayObject();
		$own = $this->containerWith(entries: [Countable::class . '::leaf' => new \ArrayObject()]);
		$leaf = $this->containerWith(entries: [Countable::class . '::leaf' => $provider]);

		$result = $this->resolver(own: $own, leaf: $leaf)->resolve(appId: 'leaf', interface: Countable::class);

		self::assertSame(expected: $provider, actual: $result);
	}//end testReturnsTheProviderFromTheAppsOwnContainer()

	/**
	 * An app that registered nothing under the alias gets null.
	 *
	 * @return void
	 */
	public function testNothingRegisteredGivesNull(): void {
		$own = $this->containerWith(entries: []);
		$leaf = $this->containerWith(entries: [Countable::class . '::other' => new \ArrayObject()]);

		self::assertNull(actual: $this->resolver(own: $own, leaf: $leaf)->resolve(appId: 'leaf', interface: Countable::class));
	}//end testNothingRegisteredGivesNull()

	/**
	 * A registration that does not implement the interface is refused with null.
	 *
	 * @return void
	 */
	public function testWrongTypeGivesNull(): void {
		$own = $this->containerWith(entries: []);
		$leaf = $this->containerWith(entries: [Countable::class . '::leaf' => new stdClass()]);

		self::assertNull(actual: $this->resolver(own: $own, leaf: $leaf)->resolve(appId: 'leaf', interface: Countable::class));
	}//end testWrongTypeGivesNull()

	/**
	 * own() hands back OpenRegister's container itself.
	 *
	 * @return void
	 */
	public function testOwnIsOpenRegistersContainer(): void {
		$own = $this->containerWith(entries: []);
		$resolver = new AppProviderResolver(container: $own, locator: $this->createStub(originalClassName: AppContainerLocator::class));

		self::assertSame(expected: $own, actual: $resolver->own());
	}//end testOwnIsOpenRegistersContainer()
}//end class
