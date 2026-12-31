<?php

/**
 * Unit test for ConfigPublishRequest.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ConfigPublishRequest;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\ConfigPublishTarget::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ConfigPublishRequest::class)]
class ConfigPublishRequestTest extends TestCase {

	public function testARequestWithTypeRepoAndPathIsComplete(): void {
		$request = new ConfigPublishRequest(type: 'github', target: new ConfigPublishTarget(repo: 'acme/config', path: 'registers/zaken.json'));

		$this->assertFalse(condition: $request->isIncomplete());
		$this->assertSame(expected: 'main', actual: $request->target->branch);
	}

	#[DataProvider('incompleteProvider')]
	public function testAMissingTypeRepoOrPathMakesItIncomplete(string $type, string $repo, string $path): void {
		$request = new ConfigPublishRequest(type: $type, target: new ConfigPublishTarget(repo: $repo, path: $path));

		$this->assertTrue(condition: $request->isIncomplete());
	}

	public static function incompleteProvider(): array {
		return [
			'no type' => ['', 'acme/config', 'registers/zaken.json'],
			'no repo' => ['github', '', 'registers/zaken.json'],
			'no path' => ['github', 'acme/config', ''],
		];
	}
}//end class
