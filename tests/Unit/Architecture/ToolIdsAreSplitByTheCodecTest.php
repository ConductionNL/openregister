<?php

/**
 * Only ToolGrantCodec splits a tool id.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The tool and grant code reads an id's coordinates through ToolGrantCodec, never by splitting it.
 */
final class ToolIdsAreSplitByTheCodecTest extends TestCase {

	/**
	 * The directories that handle tool and grant ids.
	 */
	private const DIRECTORIES = ['lib/Service/Capability', 'lib/Mcp'];

	/**
	 * Files allowed to split on a dot, with the reason.
	 *
	 * @var array<string, string>
	 */
	private const ALLOWED = [
		'lib/Service/Capability/ToolGrantCodec.php'  => 'the codec itself',
		'lib/Mcp/Service/Mcp/ToolRegistryFacade.php' => 'splits a `<app>.<group>` registry id, not a tool id',
	];

	/**
	 * No file outside the codec splits an id on a dot.
	 *
	 * @return void
	 */
	public function testNoConsumerSplitsAToolIdItself(): void {
		$root      = dirname(__DIR__, 3);
		$offenders = [];
		foreach (self::DIRECTORIES as $directory) {
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS));
			foreach ($files as $file) {
				$relative = substr((string) $file->getPathname(), (strlen($root) + 1));
				if (str_ends_with($relative, '.php') === false || isset(self::ALLOWED[$relative]) === true) {
					continue;
				}

				if (preg_match("/explode\\(\\s*'\\.'/", (string) file_get_contents($file->getPathname())) === 1) {
					$offenders[] = $relative;
				}
			}
		}

		sort($offenders);
		$this->assertSame(expected: [], actual: $offenders, message: 'These files split an id on a dot; read it through ToolGrantCodec instead');
	}//end testNoConsumerSplitsAToolIdItself()
}//end class
