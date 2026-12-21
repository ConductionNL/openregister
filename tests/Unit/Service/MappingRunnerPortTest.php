<?php

/**
 * MappingService and MappingMapper answer the mapping ports of the flow map node.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingRunnerInterface;
use OCA\OpenRegister\Service\MappingService;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * runMapping() is executeMapping() for a mapping the lookup port handed out.
 *
 * @covers \OCA\OpenRegister\Service\MappingService
 * @uses   \OCA\OpenRegister\Db\Mapping
 * @uses   \OCA\OpenRegister\Twig\MappingExtension
 * @uses   \OCA\OpenRegister\Twig\MappingRuntimeLoader
 * @uses   \OCA\OpenRegister\Twig\MappingRuntime
 * @uses   \OCA\OpenRegister\Service\MappingKeyRewrite
 * @uses   \OCA\OpenRegister\Service\MappingTwigSandbox
 * @uses   \OCA\OpenRegister\Twig\MappingTwigInstaller
 * @uses   \OCA\OpenRegister\Service\MappingRun
 * @uses   \OCA\OpenRegister\Db\HydrationKey
 * @uses   \OCA\OpenRegister\Service\MappingCasts
 * @uses   \OCA\OpenRegister\Service\MappingDocumentCasts
 */
class MappingRunnerPortTest extends TestCase {

	public function testRunMappingGivesWhatExecuteMappingGives(): void {
		$mapping = new Mapping();
		$mapping->hydrate(['name' => 'Port', 'mapping' => json_encode(['who' => 'name', 'city' => 'address.city'])]);
		$input = ['name' => 'Ada', 'address' => ['city' => 'Delft']];
		$service = $this->service();

		$this->assertInstanceOf(MappingRunnerInterface::class, $service);
		$this->assertSame($service->executeMapping($mapping, $input), $service->runMapping($mapping, $input));
		$this->assertSame(['who' => 'Ada', 'city' => 'Delft'], $service->runMapping($mapping, $input));
	}

	public function testRunMappingRefusesAValueThatIsNoMapping(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service()->runMapping(new stdClass(), []);
	}

	public function testTheMapperIsTheLookupPort(): void {
		$this->assertTrue(is_subclass_of(MappingMapper::class, MappingLookupInterface::class));
	}

	private function service(): MappingService {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$cacheFactory->method('createLocal')->willReturn($this->createMock(ICache::class));

		return new MappingService(
			$this->createMock(MappingMapper::class),
			$cacheFactory,
			$this->createMock(LoggerInterface::class)
		);
	}
}
