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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * runMapping() is executeMapping() for a mapping the lookup port handed out.
 */
#[CoversClass(\OCA\OpenRegister\Service\MappingService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingExtension::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingRuntimeLoader::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingKeyRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingTwigSandbox::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingTwigInstaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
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
