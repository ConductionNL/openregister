<?php

/**
 * Tests the schema slugs ImportService reads from a register bundle.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ImportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ImportService::class)]
class ImportServiceBundleSchemaSlugsTest extends TestCase {

	public static function bundles(): array {
		return [
			'empty' => [[], []],
			'no schemas or objects' => [['components' => []], []],
			'entries and objects' => [
				[
					'components' => [
						'schemas' => [
							'a' => [],
							'b' => ['slug' => 'bb'],
							'c' => ['slug' => null],
							'd' => ['slug' => ''],
							0   => [],
							'e' => 'not an array',
							'f' => ['slug' => 5],
						],
						'objects' => [
							['@self' => ['schema' => 'a']],
							['@self' => ['schema' => 'z']],
							'not an array',
							['@self' => []],
							['@self' => ['schema' => '']],
							['@self' => ['schema' => 3]],
							['@self' => 'not an array'],
						],
					],
				],
				['a', 'bb', 'c', 'e', 'z'],
			],
			'distinct, first seen first' => [
				[
					'components' => [
						'objects' => [['@self' => ['schema' => 'z']], ['@self' => ['schema' => 'z']]],
						'schemas' => ['z' => ['slug' => 'y'], 'y' => []],
					],
				],
				['y', 'z'],
			],
			'numeric slug stays a string' => [['components' => ['schemas' => ['10' => [], 'k' => ['slug' => '10']]]], ['10']],
		];
	}

	#[DataProvider('bundles')]
	public function testBundleSchemaSlugs(array $bundle, array $expected): void {
		$method = new ReflectionMethod(ImportService::class, 'bundleSchemaSlugs');

		$this->assertSame($expected, $method->invoke(null, $bundle));
	}
}
