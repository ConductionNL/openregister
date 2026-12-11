<?php

declare(strict_types=1);

/**
 * Guards for how the workflows call the shared ConductionNL/.github workflows
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Deploy
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * A shared workflow runs with the secrets and token this repository hands it,
 * so it must be called at a fixed commit, not a branch, and receive only the
 * secrets it declares. These tests read the workflow files as text.
 */
class SharedWorkflowPinningTest extends TestCase {

	/**
	 * Workflows allowed to keep `secrets: inherit`, with the reason.
	 *
	 * The shared release workflow declares no `workflow_call.secrets`, and a
	 * caller may only pass secrets the callee declares.
	 */
	private const INHERIT_ALLOWED = [
		'release.yml' => 2,
	];

	/**
	 * The workflow files, keyed by file name.
	 *
	 * @return array<string, string>
	 */
	private static function workflows(): array {
		$files = glob(dirname(__DIR__, 3) . '/.github/workflows/*.yml');
		self::assertNotEmpty($files);

		$workflows = [];
		foreach ($files as $file) {
			$workflows[basename($file)] = (string) file_get_contents($file);
		}

		return $workflows;
	}//end workflows()

	/**
	 * Every shared workflow is called at a full commit SHA.
	 *
	 * @return void
	 */
	public function testSharedWorkflowsArePinnedToACommit(): void {
		$calls = 0;
		foreach (self::workflows() as $name => $yaml) {
			preg_match_all('/^\s*uses:\s*ConductionNL\/\.github\/\S+@(\S+)/m', $yaml, $matches);
			foreach ($matches[1] as $ref) {
				$calls++;
				self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $ref, "$name calls a shared workflow at $ref, not a commit SHA");
			}
		}

		self::assertGreaterThan(0, $calls);
	}//end testSharedWorkflowsArePinnedToACommit()

	/**
	 * No workflow passes every secret, except where the callee leaves no other way.
	 *
	 * @return void
	 */
	public function testNoWorkflowInheritsAllSecrets(): void {
		foreach (self::workflows() as $name => $yaml) {
			$count = preg_match_all('/^\s*secrets:\s*inherit\s*$/m', $yaml);
			self::assertSame(self::INHERIT_ALLOWED[$name] ?? 0, $count, "$name passes `secrets: inherit`");
		}
	}//end testNoWorkflowInheritsAllSecrets()

	/**
	 * Dependabot proposes updates for the pinned workflow commits.
	 *
	 * @return void
	 */
	public function testDependabotUpdatesWorkflowPins(): void {
		$config = (string) file_get_contents(dirname(__DIR__, 3) . '/.github/dependabot.yml');
		self::assertMatchesRegularExpression('/package-ecosystem:\s*"?github-actions"?\s*\n\s*directory:\s*"\/"/', $config);
	}//end testDependabotUpdatesWorkflowPins()
}//end class
