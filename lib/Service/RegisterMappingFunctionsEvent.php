<?php

/**
 * Lets other apps contribute Twig functions to the one mapping engine.
 *
 * Mapping evaluation lives in OpenRegister, but some mapping functions can only
 * be provided by the app that owns the capability: `callSource` needs
 * OpenConnector's CallService, the synchronisation-contract lookups need its
 * contract service. Importing those into OpenRegister would invert the fleet's
 * dependency direction — OpenRegister is the foundation and must load on an
 * instance where OpenConnector is absent.
 *
 * So the engine stays here and the app-specific functions are contributed, the
 * same shape as `RegisterFlowNodesEvent` for flow nodes.
 *
 * A contributed function MUST also be allowlisted, because the mapping Twig
 * environment is SANDBOXED (SSTI hardening — mapping templates are user-authored
 * and compiled at runtime). `registerFunction()` does both in one call so a
 * contributor cannot register a function that the sandbox then silently blocks:
 * that failure surfaces as "unknown function" inside a mapping, far from the
 * registration site.
 *
 * Every function has an OWNER: the app that contributes it, `openregister` for
 * the engine's own. Function names share one namespace, so a second
 * registration of a name is refused, its owners are recorded as a clash, and
 * MappingService logs a warning naming them. The first registration is kept,
 * and the engine's own names are reserved before any app contributes, so no
 * app can replace a built-in function or another app's function by accident.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Closure;
use OCP\EventDispatcher\Event;
use ReflectionFunction;
use Twig\TwigFunction;

/**
 * Collects Twig functions contributed by other apps, each with its owner.
 */
class RegisterMappingFunctionsEvent extends Event {

	/**
	 * The owner of OpenRegister's and Twig's own functions.
	 *
	 * @var string
	 */
	public const BUILT_IN_OWNER = 'openregister';

	/**
	 * The owner recorded when it cannot be read from the function's callable.
	 *
	 * @var string
	 */
	public const UNKNOWN_OWNER = 'unknown';

	/**
	 * The contributed functions.
	 *
	 * @var array<int, TwigFunction>
	 */
	private array $functions = [];

	/**
	 * The names those functions are allowed to be called by, for the sandbox.
	 *
	 * @var array<int, string>
	 */
	private array $allowedNames = [];

	/**
	 * The owner of every known name: reserved and contributed.
	 *
	 * @var array<string, string>
	 */
	private array $owners = [];

	/**
	 * Names registered more than once: name => every owner, the kept one first.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $clashes = [];

	/**
	 * Start the collection with the engine's own names reserved.
	 *
	 * @param array<int, string> $reservedNames The names the engine already has.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-mapping-function-has-an-owner
	 */
	public function __construct(array $reservedNames = []) {
		parent::__construct();
		foreach ($reservedNames as $name) {
			$this->owners[$name] = self::BUILT_IN_OWNER;
		}
	}//end __construct()

	/**
	 * Contribute one Twig function, and allowlist it for the sandbox.
	 *
	 * A name that is already known is not registered again: the clash and its
	 * owners are recorded instead.
	 *
	 * @param TwigFunction $function The function to expose to mapping templates.
	 * @param string|null  $owner    The contributing app; read from the callable's
	 *                               `OCA\<App>\` namespace when omitted.
	 *
	 * @return bool True when the function was registered, false on a clash.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-mapping-function-has-an-owner
	 */
	public function registerFunction(TwigFunction $function, ?string $owner = null): bool {
		$name  = $function->getName();
		$owner = $owner ?? self::ownerOf(function: $function);

		if (isset($this->owners[$name]) === true) {
			$this->clashes[$name]   = $this->clashes[$name] ?? [$this->owners[$name]];
			$this->clashes[$name][] = $owner;
			return false;
		}

		$this->owners[$name]  = $owner;
		$this->functions[]    = $function;
		$this->allowedNames[] = $name;
		return true;

	}//end registerFunction()

	/**
	 * Every contributed function.
	 *
	 * @return array<int, TwigFunction> The functions.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	public function getFunctions(): array {
		return $this->functions;
	}//end getFunctions()

	/**
	 * The names to add to the sandbox allowlist.
	 *
	 * @return array<int, string> The allowed function names.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	public function getAllowedNames(): array {
		return $this->allowedNames;
	}//end getAllowedNames()

	/**
	 * The owner of every known function name.
	 *
	 * @return array<string, string> Name => owner.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-mapping-function-has-an-owner
	 */
	public function getOwners(): array {
		return $this->owners;
	}//end getOwners()

	/**
	 * The names registered more than once.
	 *
	 * @return array<string, array<int, string>> Name => every owner that registered it, the kept one first.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-mapping-function-has-an-owner
	 */
	public function getClashes(): array {
		return $this->clashes;
	}//end getClashes()

	/**
	 * The app a function belongs to, read from its callable's class namespace.
	 *
	 * @param TwigFunction $function The function.
	 *
	 * @return string The app id in lower case, or `unknown`.
	 */
	private static function ownerOf(TwigFunction $function): string {
		$parts = explode('\\', ltrim((string)self::callableClass(callable: $function->getCallable()), '\\'));
		if (count($parts) > 2 && $parts[0] === 'OCA') {
			return strtolower($parts[1]);
		}

		return self::UNKNOWN_OWNER;
	}//end ownerOf()

	/**
	 * The class a callable belongs to.
	 *
	 * @param mixed $callable The function's callable.
	 *
	 * @return string|null The class name, or null for a plain function.
	 */
	private static function callableClass(mixed $callable): ?string {
		if (is_array($callable) === true && isset($callable[0]) === true) {
			return self::namedClass(callable: $callable[0]) ?? (string)$callable[0];
		}

		if ($callable instanceof Closure) {
			return (new ReflectionFunction($callable))->getClosureScopeClass()?->getName();
		}

		return self::namedClass(callable: $callable);
	}//end callableClass()

	/**
	 * The class a `Class::method` string or an invokable object names.
	 *
	 * @param mixed $callable The callable.
	 *
	 * @return string|null The class name, or null for a plain function name or anything else.
	 */
	private static function namedClass(mixed $callable): ?string {
		if (is_string($callable) === true && str_contains($callable, '::') === true) {
			return explode('::', $callable)[0];
		}

		if (is_object($callable) === true) {
			return $callable::class;
		}

		return null;
	}//end namedClass()
}//end class
