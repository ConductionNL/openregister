<?php

/**
 * Switchboard for the namespaced function shadows in tests/Support/function-shadows/.
 *
 * A lib class calls tempnam(), file_get_contents(), class_exists() and the like
 * unqualified, so PHP looks for the function in the class's own namespace
 * first. The shadows live there and pass every call straight through to the
 * global function unless a test has set an override here. That lets a unit
 * test reach the failure branch of a call that cannot fail on a healthy disk
 * (a full temp directory, an unreadable shipped file, an absent optional app)
 * without touching the filesystem.
 *
 * Tests set overrides with FunctionShadow::override() and call
 * FunctionShadow::reset() in tearDown().
 *
 * Adding a shadow: put it in tests/Support/function-shadows/<Namespace>.php,
 * guarded by function_exists() like the others. The bootstraps load every file
 * there before any lib class runs: PHP caches where an unqualified call resolves
 * the first time it runs, so a shadow declared later is never seen.
 *
 * Never shadow a function that takes a parameter by reference (preg_match's
 * $matches, preg_replace's $count, openssl_sign's $signature, exec's $output):
 * the shadow's variadic `mixed ...$args` receives a copy, so the caller's
 * variable is never filled and the lib code breaks silently in every test.
 * Never shadow a function in a namespace where a test already declares one
 * without a function_exists() guard (OCA\OpenRegister\Db\Mapping has
 * class_exists): that is a redeclaration fatal.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

/**
 * Per-test overrides for the namespaced function shadows.
 */
final class FunctionShadow {

	/**
	 * Overrides by function name; each gets the call's arguments and the global function.
	 *
	 * @var array<string, callable>
	 */
	private static array $overrides = [];

	/**
	 * Route calls to $name through $override until reset().
	 *
	 * The override receives the call's arguments as an array and a callable
	 * that runs the real global function, so it can fail on one argument and
	 * pass the rest through.
	 *
	 * @param string   $name     The global function's name.
	 * @param callable $override fn(array $args, callable $real): mixed.
	 *
	 * @return void
	 */
	public static function override(string $name, callable $override): void {
		self::$overrides[$name] = $override;
	}//end override()

	/**
	 * Whether a test overrides the function. A shadow with a by-reference
	 * parameter calls the real function itself when nothing overrides it,
	 * because call()'s pass-through takes its arguments by value.
	 *
	 * @param string $name The global function's name.
	 *
	 * @return bool
	 */
	public static function overrides(string $name): bool {
		return isset(self::$overrides[$name]);
	}//end overrides()

	/**
	 * Drop every override.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$overrides = [];
	}//end reset()

	/**
	 * Run a shadowed call: the override when one is set, else the global function.
	 *
	 * @param string            $name The global function's name.
	 * @param array<int, mixed> $args The call's arguments.
	 *
	 * @return mixed
	 */
	public static function call(string $name, array $args): mixed {
		$real = static fn (mixed ...$realArgs): mixed => ('\\' . $name)(...$realArgs);
		if (isset(self::$overrides[$name]) === true) {
			return (self::$overrides[$name])($args, $real);
		}

		return $real(...$args);
	}//end call()

	/**
	 * Load every shadow file. Called by the bootstraps, before any lib class runs.
	 *
	 * @return void
	 */
	public static function loadShadows(): void {
		foreach ((glob(__DIR__ . '/function-shadows/*.php') ?: []) as $file) {
			require_once $file;
		}
	}//end loadShadows()
}//end class
