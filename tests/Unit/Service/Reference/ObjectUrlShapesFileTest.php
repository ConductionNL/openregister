<?php

/**
 * The object URL shapes ObjectPreviewFormatter reads from object-url-shapes.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the URL shapes moved out of ObjectPreviewFormatter unchanged, no capability of their own
 */
final class ObjectUrlShapesFileTest extends TestCase {
	/**
	 * The shapes as the formatter reads them.
	 *
	 * @return array<int, array{name: string, pathTemplate: string, pathPattern: string}>
	 */
	private static function shapes(): array {
		return (new ReflectionMethod(ObjectPreviewFormatter::class, 'shapes'))->invoke(null);
	}

	public function testTheFileHoldsTheShapesTheFormatterUsedToDeclare(): void {
		$expected = [
			[
				'name' => 'hash-routed',
				'pathTemplate' => '/apps/openregister/#/registers/{registerId}/schemas/{schemaId}/objects/{uuid}',
				'pathPattern' => '\/apps\/openregister\/#\/registers\/(\d+)\/schemas\/(\d+)\/objects\/(%s)',
			],
			[
				'name' => 'api',
				'pathTemplate' => '/apps/openregister/api/objects/{registerId}/{schemaId}/{uuid}',
				'pathPattern' => '\/apps\/openregister\/api\/objects\/(\d+)\/(\d+)\/(%s)',
			],
			[
				'name' => 'api-v1',
				'pathTemplate' => '/apps/openregister/api/v1/objects/{registerId}/{schemaId}/{uuid}',
				'pathPattern' => '\/apps\/openregister\/api\/v1\/objects\/(\d+)\/(\d+)\/(%s)',
			],
			[
				'name' => 'direct-route',
				'pathTemplate' => '/apps/openregister/objects/{registerId}/{schemaId}/{uuid}',
				'pathPattern' => '\/apps\/openregister\/objects\/(\d+)\/(\d+)\/(%s)',
			],
		];

		$this->assertSame($expected, self::shapes());
	}

	public function testEveryShapeRecognisesTheUrlItBuilds(): void {
		$uuid = '0b7a8f1e-2c3d-4e5f-8a9b-0c1d2e3f4a5b';
		foreach (self::shapes() as $shape) {
			$path  = strtr($shape['pathTemplate'], ['{registerId}' => '12', '{schemaId}' => '34', '{uuid}' => $uuid]);
			$regex = '/' . sprintf($shape['pathPattern'], '[0-9a-f-]{36}') . '/';

			$this->assertSame(1, preg_match($regex, $path, $match), $shape['name'] . ' does not recognise ' . $path);
			$this->assertSame(['12', '34', $uuid], array_slice($match, 1), $shape['name'] . ' captures the wrong parts');
		}
	}

	public function testTheShapeNamesAreUnique(): void {
		$names = array_column(self::shapes(), 'name');

		$this->assertSame($names, array_values(array_unique($names)));
	}
}
