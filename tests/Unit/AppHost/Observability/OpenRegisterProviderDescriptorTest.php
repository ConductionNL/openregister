<?php

/**
 * OpenRegister's own provider descriptor receives every family its provider reports (openregister#2308).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use OCA\OpenRegister\AppHost\AppContainerLocator;
use OCA\OpenRegister\AppHost\IMetricsProvider;
use OCA\OpenRegister\AppHost\Observability\AppProviderResolver;
use OCA\OpenRegister\AppHost\Observability\MetricDescriptor;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A provider descriptor receives only the family named like it (REQ-AHO-GRP-001).
 * OpenRegister publishes all of its provider families through one descriptor, so
 * that descriptor must be named like none of them, or /api/metrics keeps one
 * family and drops the rest.
 */
#[CoversClass(\OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\AppProviderResolver::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\DescriptorValue::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricSample::class)]
class OpenRegisterProviderDescriptorTest extends TestCase {

	/**
	 * The families OpenRegisterMetricsProvider reports (OpenRegisterMetricsProviderTest).
	 *
	 * @var list<string>
	 */
	private const FAMILIES = [
		'tasks_overdue_total',
		'webhook_retry_queue_depth',
		'search_requests_total',
		'search_duration_seconds',
		'embeddings_generated_total',
		'webhook_delivery_duration_seconds',
		'db_connection_healthy',
		'storage_growth_exceeded',
		'errors_total',
		'objects_total',
		'cache_hits_total',
		'import_duration_seconds',
		'error_rate_exceeded',
	];

	/**
	 * The provider descriptors of src/manifest.json.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function providerDescriptors(): array {
		$manifest = json_decode((string) file_get_contents(__DIR__ . '/../../../../src/manifest.json'), true);
		$metrics = $manifest['observability']['metrics'] ?? [];

		return array_values(array_filter($metrics, static fn (array $raw): bool => (($raw['source']['kind'] ?? null) === 'provider')));
	}//end providerDescriptors()

	public function testNoProviderDescriptorIsNamedLikeAProviderFamily(): void {
		$descriptors = $this->providerDescriptors();

		$this->assertCount(1, $descriptors, 'one provider entry, so each family is collected once');
		$this->assertNotContains($descriptors[0]['name'], self::FAMILIES);
	}//end testNoProviderDescriptorIsNamedLikeAProviderFamily()

	public function testTheManifestDescriptorReceivesEveryProviderFamily(): void {
		$families = array_map(
			static fn (string $name): MetricSample => new MetricSample($name, 'gauge', 'h', [['labels' => [], 'value' => 1]]),
			self::FAMILIES
		);
		$provider = new class($families) implements IMetricsProvider {
			/**
			 * @param MetricSample[] $families The families to report.
			 */
			public function __construct(private readonly array $families) {
			}

			public function metrics(): array {
				return $this->families;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($provider);
		$locator = $this->createMock(AppContainerLocator::class);
		$locator->method('findOr')->willReturn($container);
		$source = new ProviderMetricSource(new AppProviderResolver($this->createMock(ContainerInterface::class), $locator), $this->createMock(LoggerInterface::class));

		$collected = $source->collect('openregister', MetricDescriptor::fromArray($this->providerDescriptors()[0]));

		$this->assertSame(self::FAMILIES, array_map(static fn (MetricSample $sample): string => $sample->name, $collected));
	}//end testTheManifestDescriptorReceivesEveryProviderFamily()
}//end class
