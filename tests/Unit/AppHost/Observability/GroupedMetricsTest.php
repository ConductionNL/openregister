<?php

/**
 * Grouped metrics keep their label names and zero series; a family renders once (openregister#2308).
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
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricDescriptor;
use OCA\OpenRegister\AppHost\Observability\MetricSample;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCA\OpenRegister\AppHost\Observability\MetricSources;
use OCA\OpenRegister\AppHost\Observability\MetricsRuntime;
use OCA\OpenRegister\AppHost\Observability\ObservabilityManifest;
use OCA\OpenRegister\AppHost\Observability\ObservabilityProbes;
use OCA\OpenRegister\AppHost\Observability\ObservabilityValidationException;
use OCA\OpenRegister\AppHost\Observability\Source\AppConfigMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\GroupedLabels;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCP\ICacheFactory;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\AppHost\Observability\Source\GroupedLabels::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\Observability\MetricsEngine::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\Observability\MetricDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\AppProviderResolver::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\DescriptorValue::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricSample::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\HealthResponsePolicy::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricSources::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricsRuntime::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\ObservabilityManifest::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\ObservabilityProbes::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\PrometheusRenderer::class)]
class GroupedMetricsTest extends TestCase {
	public function testAnObjectFieldIsPublishedUnderItsMappedLabel(): void {
		$samples = [['labels' => ['statusCode' => '200', 'method' => ''], 'value' => 4]];
		$source  = ['labelMap' => ['statusCode' => 'status'], 'labelDefaults' => ['method' => 'unknown']];

		$this->assertSame(
			[['labels' => ['status' => '200', 'method' => 'unknown'], 'value' => 4]],
			GroupedLabels::relabelled(samples: $samples, source: $source)
		);
	}

	public function testADeclaredLabelSetIsEmittedAsZeroOnlyWhenMissing(): void {
		$samples = [['labels' => ['status' => '500'], 'value' => 2]];
		$source  = ['zeroLabels' => [['status' => '200'], ['status' => '500']]];

		$this->assertSame(
			[['labels' => ['status' => '500'], 'value' => 2], ['labels' => ['status' => '200'], 'value' => 0]],
			GroupedLabels::withZeroes(samples: $samples, source: $source)
		);
		$this->assertSame([['labels' => ['status' => '200'], 'value' => 0]], GroupedLabels::withZeroes(samples: [], source: ['zeroLabels' => [['status' => 200]]]));
	}

	public function testAnObjectSourceAcceptsLabelMapsAndZeroLabels(): void {
		$descriptor = MetricDescriptor::fromArray([
			'name'   => 'calls_total',
			'type'   => 'counter',
			'source' => ['kind' => 'objectCount', 'schema' => 'call-log', 'groupBy' => ['statusCode'], 'labelMap' => ['statusCode' => 'status'], 'zeroLabels' => [['status' => '200']]],
		]);

		$this->assertSame(['statusCode' => 'status'], $descriptor->source['labelMap']);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function badZeroLabels(): array {
		return [
			'not a list'      => [['kind' => 'objectCount', 'schema' => 's', 'groupBy' => ['a'], 'zeroLabels' => ['a' => 'b']]],
			'empty set'       => [['kind' => 'objectCount', 'schema' => 's', 'groupBy' => ['a'], 'zeroLabels' => [[]]]],
			'bad label name'  => [['kind' => 'tableCount', 'table' => 't', 'groupBy' => ['a'], 'zeroLabels' => [['a-b' => 'x']]]],
			'without groupBy' => [['kind' => 'objectCount', 'schema' => 's', 'zeroLabels' => [['a' => 'x']]]],
			'bad labelMap'    => [['kind' => 'objectCount', 'schema' => 's', 'groupBy' => ['a'], 'labelMap' => ['a' => ['x']]]],
		];
	}

	/**
	 * @param array<string, mixed> $source A malformed source block.
	 */
	#[DataProvider('badZeroLabels')]
	public function testAMalformedLabelBlockIsRefused(array $source): void {
		$this->expectException(ObservabilityValidationException::class);
		MetricDescriptor::fromArray(['name' => 'm', 'type' => 'gauge', 'source' => $source]);
	}

	public function testAProviderDescriptorGetsOnlyTheFamilyItNames(): void {
		$provider = new class implements IMetricsProvider {
			public function metrics(): array {
				return [
					new MetricSample('circuit_breaker_state', 'gauge', 'State', [['labels' => [], 'value' => 1]]),
					new MetricSample('api_product_latency_seconds', 'gauge', 'Latency', [['labels' => [], 'value' => 2]]),
				];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($provider);
		$locator = $this->createMock(AppContainerLocator::class);
		$locator->method('findOr')->willReturn($container);
		$source = new ProviderMetricSource(new AppProviderResolver($this->createMock(ContainerInterface::class), $locator), $this->createMock(LoggerInterface::class));

		$named = $source->collect('openconnector', new MetricDescriptor('circuit_breaker_state', 'gauge', 'provider', ['kind' => 'provider']));
		$this->assertSame(['circuit_breaker_state'], array_map(static fn (MetricSample $s): string => $s->name, $named));

		$unnamed = $source->collect('openconnector', new MetricDescriptor('bridge', 'gauge', 'provider', ['kind' => 'provider']));
		$this->assertCount(2, $unnamed);
	}

	/**
	 * @spec openspec/specs/apphost-observability/spec.md#scenario-three-provider-descriptors-render-each-family-once
	 */
	public function testAFamilyIsRenderedOnceAcrossDescriptors(): void {
		$provider = $this->createMock(ProviderMetricSource::class);
		$provider->method('collect')->willReturn([new MetricSample('circuit_breaker_state', 'gauge', 'State', [['labels' => [], 'value' => 1]])]);
		$cache = $this->createMock(ICacheFactory::class);
		$cache->method('isAvailable')->willReturn(false);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('34.0.0');
		$engine = new MetricsEngine(
			new MetricSources($this->createMock(ObjectMetricSource::class), $this->createMock(TableMetricSource::class), $this->createMock(AppConfigMetricSource::class), $provider),
			new MetricsRuntime($this->createMock(ManifestLoader::class), $cache, $config),
			$this->createMock(LoggerInterface::class)
		);
		$descriptors = [
			new MetricDescriptor('a', 'gauge', 'provider', ['kind' => 'provider']),
			new MetricDescriptor('b', 'gauge', 'provider', ['kind' => 'provider']),
			new MetricDescriptor('c', 'gauge', 'provider', ['kind' => 'provider']),
		];

		$out = $engine->render(new ObservabilityManifest('openconnector', new ObservabilityProbes([], $descriptors)));

		$this->assertSame(1, substr_count($out, '# HELP openconnector_circuit_breaker_state '));
	}

	/**
	 * A declared metric named like an implicit one is left out: the implicit `up` stands, once, with its own value.
	 */
	public function testADeclaredMetricNamedLikeAnImplicitOneIsLeftOut(): void {
		$provider = $this->createMock(ProviderMetricSource::class);
		$provider->method('collect')->willReturn([new MetricSample('up', 'gauge', 'Declared up', [['labels' => [], 'value' => 7]])]);
		$cache = $this->createMock(ICacheFactory::class);
		$cache->method('isAvailable')->willReturn(false);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('34.0.0');
		$engine = new MetricsEngine(
			new MetricSources($this->createMock(ObjectMetricSource::class), $this->createMock(TableMetricSource::class), $this->createMock(AppConfigMetricSource::class), $provider),
			new MetricsRuntime($this->createMock(ManifestLoader::class), $cache, $config),
			$this->createMock(LoggerInterface::class)
		);
		$descriptors = [new MetricDescriptor('a', 'gauge', 'provider', ['kind' => 'provider'])];

		$out = $engine->render(new ObservabilityManifest('openconnector', new ObservabilityProbes([], $descriptors)));

		$this->assertSame(1, substr_count($out, '# HELP openconnector_up '));
		$this->assertStringNotContainsString('Declared up', $out);
		$this->assertStringNotContainsString('openconnector_up 7', $out);
	}
}
