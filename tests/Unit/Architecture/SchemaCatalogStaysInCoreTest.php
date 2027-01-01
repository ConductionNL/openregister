<?php

/**
 * Only Core names Db\SchemaCatalogInterface and Service\OrganisationServiceInterface: every other area
 * types against the Kernel ports they extend (RegisterSchemaCatalogInterface, the Tenancy ports), so
 * neither Core interface is exposed to another component.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Guards the component boundary of the schema catalogue (openregister#16986).
 */
final class SchemaCatalogStaysInCoreTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * Matches a use statement or a fully qualified name of either Core interface.
	 *
	 * @var string
	 */
	private const NAMES_CORE_CATALOG = '/OCA\\\\OpenRegister\\\\(Db\\\\SchemaCatalogInterface|Service\\\\OrganisationServiceInterface)\b/';

	/**
	 * Every lib file that names the Core interface belongs to Core.
	 *
	 * @return void
	 */
	public function testOnlyCoreNamesTheCoreSchemaCatalog(): void {
		$areas   = $this->areas();
		$outside = [];
		foreach ($this->namingFiles() as $path) {
			$area = ($areas[$path] ?? 'unmapped');
			if ($area !== 'Core') {
				$outside[] = $path . ' (' . $area . ')';
			}
		}

		$this->assertSame(
			expected: [],
			actual: $outside,
			message: 'Outside Core, type against the Kernel ports in lib/Kernel/Contracts/Core instead'
		);
	}//end testOnlyCoreNamesTheCoreSchemaCatalog()

	/**
	 * The guard sees the files it is meant to see: Core's own callers.
	 *
	 * @return void
	 */
	public function testTheScanFindsCoreCallers(): void {
		$this->assertContains(needle: 'Service/Object/RenderMappers.php', haystack: $this->namingFiles());
		$this->assertContains(needle: 'Service/Object/DeleteRowRules.php', haystack: $this->namingFiles());
	}//end testTheScanFindsCoreCallers()

	/**
	 * The lib files, relative to lib/, that name the Core interface.
	 *
	 * @return list<string> The paths.
	 */
	private function namingFiles(): array {
		$lib   = realpath(self::ROOT . '/lib');
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS));
		$found = [];
		foreach ($files as $file) {
			$path = $file->getPathname();
			if (str_ends_with($path, '.php') === true && preg_match(self::NAMES_CORE_CATALOG, (string) file_get_contents($path)) === 1) {
				$found[] = substr($path, strlen($lib) + 1);
			}
		}

		sort($found);
		return $found;
	}//end namingFiles()

	/**
	 * The component of each mapped file, from the last column of scripts/component-map.csv.
	 *
	 * @return array<string, string> Component by path relative to lib/.
	 */
	private function areas(): array {
		$areas = [];
		$lines = file(self::ROOT . '/scripts/component-map.csv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		foreach (array_slice($lines, 1) as $line) {
			$columns = str_getcsv($line, ',', '"', '');
			$areas[$columns[0]] = (string) end($columns);
		}

		return $areas;
	}//end areas()
}//end class
