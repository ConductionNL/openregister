<?php

/**
 * The two deferred opt-in property-reference validators that orphan-auth flags stay in place, registered and unwired.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/orphan-auth-remediation/spec.md
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Service\Integration\PropertyReferenceTypeValidator;
use OCA\OpenRegister\Service\Integration\PropertySemanticReferenceValidator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each deferred validator keeps its public validateAll(), stays DI-registered, is called by nothing in lib/,
 * and its UNSURE/deferred verdict stays recorded in the remediation's design.
 */
#[CoversNothing]
final class OrphanAuthDeferredValidatorsLeftInPlaceTest extends TestCase {

	/**
	 * The deferred validators and the row number the remediation's design gives each verdict.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function deferredValidators(): array {
		return [
			'reference type marker'          => [PropertyReferenceTypeValidator::class, '| 12 |'],
			'semantic reference type marker' => [PropertySemanticReferenceValidator::class, '| 13 |'],
		];
	}//end deferredValidators()

	/**
	 * A deferred validator is left in place: not deleted, still registered, not wired into a write path, verdict recorded.
	 *
	 * @param class-string $class The validator.
	 * @param string       $row   The start of its verdict row in the design table.
	 *
	 * @spec openspec/specs/orphan-auth-remediation/spec.md#scenario-a-deferred-opt-in-marker-validator-is-left-in-place-documented
	 *
	 * @return void
	 */
	#[DataProvider('deferredValidators')]
	public function testDeferredValidatorIsLeftInPlaceAndDocumented(string $class, string $row): void {
		$reflection = new ReflectionClass($class);
		$short      = $reflection->getShortName();

		// Not force-deleted: the public batch entry point the gate flags is still there.
		$message = $short.'::validateAll() is a deferred opt-in validator and must not be deleted to satisfy orphan-auth.';
		$this->assertTrue($reflection->hasMethod('validateAll'), $message);
		$this->assertTrue($reflection->getMethod('validateAll')->isPublic(), $short.'::validateAll() stays public API.');

		// Still DI-registered, so wiring it later is one call away.
		$lib    = dirname(__DIR__, 3).'/lib';
		$wiring = (string) file_get_contents($lib.'/Service/Integration/IntegrationRegistryFactories.php');
		$this->assertStringContainsString($short.'::class', $wiring, $short.' stays registered in the DI container.');

		// Not force-wired: no class in lib/ besides the validator itself and its registration names it.
		$users = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php' || $file->getRealPath() === $reflection->getFileName()) {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			$code   = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $source);
			if (str_ends_with($file->getPathname(), 'IntegrationRegistryFactories.php') === false && preg_match('/\b'.$short.'\b/', $code) === 1) {
				$users[] = substr($file->getPathname(), strlen($lib) + 1);
			}
		}

		$this->assertSame([], $users, $short.' is a deferred opt-in validator; wiring it into a write path is a spec change, not a gate fix.');

		// The UNSURE/deferred verdict stays recorded, with its file evidence.
		$designs = glob(dirname(__DIR__, 3).'/openspec/changes/archive/*-orphan-auth-remediation/design.md');
		$this->assertNotEmpty($designs, 'The orphan-auth remediation design that records the verdicts exists.');
		$verdict = '';
		foreach (explode("\n", (string) file_get_contents($designs[0])) as $line) {
			if (str_starts_with($line, $row) === true) {
				$verdict = $line;
			}
		}

		$this->assertStringContainsString('lib/Service/Integration/'.$short.'.php', $verdict, 'The verdict row names the validator file.');
		$this->assertStringContainsString('validateAll', $verdict, 'The verdict row names the flagged method.');
		$this->assertStringContainsString('LEAVE (deferred opt-in) / UNSURE', $verdict, 'The verdict is recorded as a deferred UNSURE leave.');
	}//end testDeferredValidatorIsLeftInPlaceAndDocumented()
}//end class
