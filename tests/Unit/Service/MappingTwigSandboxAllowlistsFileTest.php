<?php

/**
 * The allowlists MappingTwigSandbox reads from mapping-twig-sandbox.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\MappingNativeValue;
use OCA\OpenRegister\Service\MappingTwigSandbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Twig\Sandbox\SecurityPolicy;

/**
 * The sandbox policy holds exactly the tags, filters and functions the class constants held, the
 * capture function and contributed names come after them, and nothing reaches a method or property.
 */
#[CoversClass(\OCA\OpenRegister\Service\MappingTwigSandbox::class)]
class MappingTwigSandboxAllowlistsFileTest extends TestCase {
	private function policy(array $contributed = []): SecurityPolicy {
		$policy = (new MappingTwigSandbox())->extension($contributed)->getSecurityPolicy();
		$this->assertInstanceOf(SecurityPolicy::class, $policy);
		return $policy;
	}

	private function allowed(SecurityPolicy $policy, string $name): array {
		return (new ReflectionProperty(SecurityPolicy::class, $name))->getValue($policy);
	}

	public function testTheTagsAreTheFourControlTags(): void {
		$this->assertSame(['if', 'for', 'set', 'apply'], $this->allowed($this->policy(), 'allowedTags'));
	}

	public function testTheFiltersAreTheValueTransforms(): void {
		$this->assertSame(
			[
				'date', 'date_modify', 'upper', 'lower', 'trim', 'length', 'default',
				'number_format', 'round', 'abs', 'split', 'join', 'slice', 'first', 'last',
				'replace', 'format', 'merge', 'keys', 'escape', 'raw', 'b64enc', 'b64dec',
				'json_decode', 'json_encode', 'zgw_enum', 'zgw_enum_reverse', 'zgw_extract_uuid',
				'filter', 'map', 'reduce', 'sort', 'column', 'url_encode',
			],
			$this->allowed($this->policy(), 'allowedFilters')
		);
	}

	public function testTheFunctionsEndWithTheCaptureFunctionAndThenTheContributedNames(): void {
		$this->assertSame(
			[
				'max', 'min', 'range', 'executeMapping', 'generateUuid', 'json_decode', 'jsonDecode',
				'createSlug', 'getFileContents', 'getFiles', 'b64enc', 'b64dec',
				'zgwEnum', 'zgwEnumReverse', 'zgwExtractUuid', 'attribute', 'structured', 'fail',
				MappingNativeValue::CAPTURE_FUNCTION, 'contributedOne',
			],
			$this->allowed($this->policy(['contributedOne']), 'allowedFunctions')
		);
	}

	public function testNoDangerousNameIsAllowedAndNoMethodOrProperty(): void {
		$policy = $this->policy();
		$names  = array_merge($this->allowed($policy, 'allowedFilters'), $this->allowed($policy, 'allowedFunctions'));
		foreach (['system', 'exec', 'include', 'source', 'constant', 'block', 'parent'] as $dangerous) {
			$this->assertNotContains($dangerous, $names);
		}

		$this->assertNotContains('import', $this->allowed($policy, 'allowedTags'));
		$this->assertSame([], $this->allowed($policy, 'allowedMethods'));
		$this->assertSame([], $this->allowed($policy, 'allowedProperties'));
	}
}
