<?php

/**
 * A tool's read-only hint is advisory: it never stands in for the
 * authorisation the tool itself applies when it is invoked.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Mcp;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
final class McpReadOnlyHintAuthorizationTest extends TestCase {

	/**
	 * A provider whose one tool claims to be read-only and whose invocation is
	 * refused by the RBAC check inside it, counting how often it is asked.
	 *
	 * @return IMcpToolProvider&object{invoked: int}
	 */
	private static function deniedReadOnlyTool(): IMcpToolProvider {
		return new class implements IMcpToolProvider {
			public int $invoked = 0;

			public function getAppId(): string {
				return 'openregister';
			}

			public function getTools(): array {
				return [[
					'id'           => 'openregister.objects.search',
					'name'         => 'search',
					'description'  => 'Search objects',
					'scope'        => 'read',
					'readOnlyHint' => true,
					'inputSchema'  => ['type' => 'object'],
				]];
			}

			public function invokeTool(string $toolId, array $arguments): array {
				$this->invoked++;
				throw new NotAuthorizedException(message: 'You may not read objects of this schema.');
			}
		};
	}//end deniedReadOnlyTool()

	/**
	 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-an-untrusted-read-only-hint-cannot-bypass-authorization
	 *
	 * @return void
	 */
	public function testAReadOnlyHintDoesNotGrantWhatRbacRefusesAtInvokeTime(): void {
		$provider = self::deniedReadOnlyTool();
		$service  = new McpToolsService([$provider], new NullLogger());

		$called = $service->callTool('openregister.objects.search', ['query' => 'x']);
		$this->assertTrue($called['isError']);
		$this->assertStringContainsString('You may not read objects of this schema.', $called['content'][0]['text']);

		$invoked = $service->invokeTool('openregister.objects.search', ['query' => 'x']);
		$this->assertTrue($invoked['isError']);
		$this->assertSame(['error' => 'You may not read objects of this schema.'], $invoked['result']);

		// Each call reached the tool, so its RBAC check decided: the hint was not
		// read as permission to answer without asking.
		$this->assertSame(2, $provider->invoked);
	}//end testAReadOnlyHintDoesNotGrantWhatRbacRefusesAtInvokeTime()
}//end class
