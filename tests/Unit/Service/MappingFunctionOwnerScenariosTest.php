<?php

/**
 * An app that registers a mapping function without an owner is owned by its callable's namespace.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\Integriq\Twig {
	/**
	 * Stand-in for a function class another app ships in its own namespace.
	 */
	class OwnerScenarioFixture {

		/**
		 * The function the stand-in app contributes.
		 *
		 * @return string A fixed marker.
		 */
		public static function make(): string {
			return 'made-by-integriq';
		}//end make()
	}//end class
}

namespace OCA\OpenRegister\Tests\Unit\Service {
	use OCA\OpenRegister\Db\Mapping;
	use OCA\OpenRegister\Db\MappingMapperInterface;
	use OCA\OpenRegister\Service\MappingService;
	use OCA\OpenRegister\Service\RegisterMappingFunctionsEvent;
	use OCP\EventDispatcher\IEventDispatcher;
	use OCP\ICache;
	use OCP\ICacheFactory;
	use PHPUnit\Framework\TestCase;
	use Psr\Log\LoggerInterface;
	use Twig\TwigFunction;

	/**
	 * The owner a registration gets when the app names none, and the name mappings call it by.
	 *
	 * @spec openspec/changes/mapping-structured-results/specs/flow-mapping/spec.md
	 */
	class MappingFunctionOwnerScenariosTest extends TestCase {

		/**
		 * Existing registrations keep working: no owner given, callable in `OCA\Integriq\`.
		 *
		 * @return void
		 */
		public function testAnUnownedRegistrationIsOwnedByItsNamespaceAndStillCallable(): void {
			$captured = null;
			$events   = $this->createMock(IEventDispatcher::class);
			$events->method('dispatchTyped')->willReturnCallback(
				static function (RegisterMappingFunctionsEvent $event) use (&$captured): void {
					$captured = $event;
					$event->registerFunction(
						new TwigFunction('integriqMark', 'OCA\\Integriq\\Twig\\OwnerScenarioFixture::make')
					);
				}
			);

			$factory = $this->createMock(ICacheFactory::class);
			$factory->method('createDistributed')->willReturn($this->createMock(ICache::class));
			$logger = $this->createMock(LoggerInterface::class);
			$logger->expects($this->never())->method('warning');

			$service = new MappingService($this->createMock(MappingMapperInterface::class), $factory, $logger, $events);

			$mapping = new Mapping();
			$mapping->setName('owner');
			$mapping->setMapping(['out' => '{{ integriqMark() }}']);
			$mapping->setUnset([]);
			$mapping->setCast([]);
			$mapping->setPassThrough(false);

			$output = $service->executeMapping($mapping, []);

			$this->assertSame('made-by-integriq', $output['out']);
			$this->assertSame('integriq', $captured->getOwners()['integriqMark']);
			$this->assertSame([], $captured->getClashes());
		}//end testAnUnownedRegistrationIsOwnedByItsNamespaceAndStillCallable()
	}//end class
}
