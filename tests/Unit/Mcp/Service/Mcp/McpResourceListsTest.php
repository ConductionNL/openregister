<?php

/**
 * The resource lists McpResourcesService reads from mcp-resources.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Mcp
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

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Mcp;

use OCA\OpenRegister\Mcp\Service\Mcp\McpResourcesService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the lists moved out of McpResourcesService unchanged, no capability of their own
 */
class McpResourceListsTest extends TestCase {

	/**
	 * Read one list through the service's own reader.
	 *
	 * @param string $name The list.
	 *
	 * @return list<array<string, string>> The list.
	 */
	private static function lists(string $name): array {
		$reader = new ReflectionMethod(McpResourcesService::class, 'table');

		return $reader->invoke(null, $name);
	}

	public function testTheStaticResourcesAreAllRegistersAndAllSchemas(): void {
		$resources = self::lists('staticResources');

		$this->assertSame(['openregister://registers', 'openregister://schemas'], array_column($resources, 'uri'));
		foreach ($resources as $resource) {
			$this->assertSame(['uri', 'name', 'description', 'mimeType'], array_keys($resource));
			$this->assertSame('application/json', $resource['mimeType']);
		}
	}

	public function testTheTemplatesAddressOneRegisterSchemaOrObject(): void {
		$templates = self::lists('resourceTemplates');

		$this->assertSame(
			[
				'openregister://registers/{id}',
				'openregister://schemas/{id}',
				'openregister://objects/{register}/{schema}/{id}',
			],
			array_column($templates, 'uriTemplate')
		);
		foreach ($templates as $template) {
			$this->assertSame(['uriTemplate', 'name', 'description', 'mimeType'], array_keys($template));
			$this->assertNotSame('', $template['name']);
			$this->assertSame('application/json', $template['mimeType']);
		}
	}
}
