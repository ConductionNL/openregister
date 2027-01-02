<?php

/**
 * Architecture test NoOwnRbacTest for lib/Service/Rdf.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Service\Rdf;

use PHPUnit\Framework\TestCase;

/**
 * The RDF adapter asks the engine for rights; it holds no user, group or rule of its own.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-access-control-must-be-identical-across-every-syntax
 */
class NoOwnRbacTest extends TestCase {
	private const FORBIDDEN = ['IUserSession', 'IGroupManager', 'PermissionHandler', 'AuthorizationService', 'PropertyRbacHandler', '$userId', 'ObjectEntity', 'Mapper', 'IDBConnection'];

	public function testAdapterAsksTheEngine(): void {
		$files = glob(dirname(__DIR__, 4).'/lib/Service/Rdf/*.php');
		$this->assertNotEmpty(actual: $files);
		foreach ($files as $file) {
			$code = (string) file_get_contents($file);
			foreach (self::FORBIDDEN as $name) {
				$this->assertStringNotContainsString(needle: $name, haystack: $code, message: basename($file).' must not reference '.$name);
			}
		}
	}
}
