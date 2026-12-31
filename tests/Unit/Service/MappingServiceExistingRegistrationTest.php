<?php

/**
 * Scenario "Existing registrations keep working" of the flow-mapping spec.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

require_once __DIR__.'/fixtures/IntegriqLegacyMappingFunction.php';

use OCA\Integriq\Twig\IntegriqLegacyMappingFunction;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\RegisterMappingFunctionsEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Twig\TwigFunction;

/**
 * An app that registers a mapping function the old way, without naming an owner, keeps its function under its own name.
 *
 * @spec openspec/specs/flow-mapping/spec.md
 */
#[CoversClass(RegisterMappingFunctionsEvent::class)]
#[CoversClass(MappingService::class)]
final class MappingServiceExistingRegistrationTest extends TestCase {

	/**
	 * Scenario "Existing registrations keep working": an owner-less registration of an Integriq callable is
	 * owned by integriq, and a mapping calls it by its name.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md#scenario-existing-registrations-keep-working
	 *
	 * @return void
	 */
	public function testAnOwnerlessRegistrationIsOwnedByItsAppAndCalledByItsName(): void {
		$owners = [];
		$events = $this->createMock(originalClassName: IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			static function (RegisterMappingFunctionsEvent $event) use (&$owners): void {
				$event->registerFunction(new TwigFunction('legacyShout', [IntegriqLegacyMappingFunction::class, 'shout']));
				$owners = $event->getOwners();
			}
		);

		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->createMock(originalClassName: ICache::class));

		$service = new MappingService(
			mappingMapper: $this->createMock(originalClassName: MappingMapperInterface::class),
			cacheFactory: $factory,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			events: $events
		);

		$mapping = new Mapping();
		$mapping->setMapping(['out' => '{{ legacyShout(name) }}']);
		$mapping->setUnset([]);
		$mapping->setCast([]);
		$mapping->setPassThrough(false);

		$result = $service->executeMapping($mapping, ['name' => 'kapvergunning']);

		$this->assertSame(expected: 'KAPVERGUNNING', actual: $result['out'] ?? null);
		$this->assertSame(expected: 'integriq', actual: $owners['legacyShout'] ?? null);
	}//end testAnOwnerlessRegistrationIsOwnedByItsAppAndCalledByItsName()
}//end class
