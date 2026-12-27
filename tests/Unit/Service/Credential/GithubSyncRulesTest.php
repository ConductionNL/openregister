<?php

/**
 * The github provider's allow rules cover what an organisation sync needs, and no more.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/github-provider-sync-rules/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Matches calls against the shipped catalogue the way the broker does (method + fnmatch).
 */
final class GithubSyncRulesTest extends TestCase {

	/**
	 * The github provider's allow rules.
	 *
	 * @var array<int, array<string, string>>
	 */
	private array $rules;

	/**
	 * Load the shipped catalogue.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 4));
		$github = (new ProviderCatalogue(appManager: $appManager, logger: $this->createMock(originalClassName: LoggerInterface::class)))->get('github');
		$this->rules = $github['allowRules'];
	}//end setUp()

	/**
	 * The calls an organisation sync makes.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function syncCalls(): array {
		return [
			'next page by repository id' => ['GET', '/repositories/123456/issues?page=2'],
			'organisation repositories' => ['GET', '/orgs/acme/repos?per_page=100'],
			'organisation webhooks' => ['GET', '/orgs/acme/hooks'],
			'one organisation webhook' => ['GET', '/orgs/acme/hooks/42'],
			'comment on an issue' => ['POST', '/repos/acme/app/issues/7/comments'],
		];
	}//end syncCalls()

	/**
	 * Calls the new rules must still refuse.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedCalls(): array {
		return [
			'organisation members' => ['GET', '/orgs/acme/members'],
			'organisation settings' => ['PATCH', '/orgs/acme'],
			'delete an organisation' => ['DELETE', '/orgs/acme'],
			'rewrite an organisation webhook' => ['PATCH', '/orgs/acme/hooks/42'],
			'register an organisation webhook' => ['POST', '/orgs/acme/hooks'],
			'remove an organisation webhook' => ['DELETE', '/orgs/acme/hooks/42'],
			'delete a comment' => ['DELETE', '/repos/acme/app/issues/comments/9'],
		];
	}//end refusedCalls()

	/**
	 * Every sync call matches an allow rule.
	 *
	 * @param string $method The HTTP method.
	 * @param string $path   The call's path.
	 *
	 * @return void
	 */
	#[DataProvider('syncCalls')]
	public function testASyncCallIsAllowed(string $method, string $path): void {
		$this->assertTrue(condition: $this->allowed(method: $method, path: $path), message: $method.' '.$path.' should be allowed');
	}//end testASyncCallIsAllowed()

	/**
	 * The widened rules stay narrow.
	 *
	 * @param string $method The HTTP method.
	 * @param string $path   The call's path.
	 *
	 * @return void
	 */
	#[DataProvider('refusedCalls')]
	public function testOtherOrganisationCallsStayRefused(string $method, string $path): void {
		$this->assertFalse(condition: $this->allowed(method: $method, path: $path), message: $method.' '.$path.' should be refused');
	}//end testOtherOrganisationCallsStayRefused()

	/**
	 * Whether a rule allows the call, as CredentialBrokerService::assertRuleAllowed decides it.
	 *
	 * @param string $method The HTTP method.
	 * @param string $path   The call's path, query included.
	 *
	 * @return bool True when a rule matches.
	 */
	private function allowed(string $method, string $path): bool {
		$matchPath = (string) parse_url($path, PHP_URL_PATH);
		foreach ($this->rules as $rule) {
			if (($rule['method'] ?? '') === $method && fnmatch((string) $rule['pathPattern'], $matchPath) === true) {
				return true;
			}
		}

		return false;
	}//end allowed()
}//end class
