<?php

/**
 * Ambient marker naming the app a forced-anonymous write is made for.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Context\OrganisationContext;
use OCA\OpenRegister\Kernel\Context\AnonymousEvaluationContext;

/**
 * Names the Nextcloud app that acts, while code acts for an organisation without a user.
 *
 * Opened only by {@see ObjectService::runForOrganisationAsApp()}, which nests it
 * inside {@see OrganisationContext} and {@see AnonymousEvaluationContext}. While it
 * is active, a create that the `public` rules refuse is also asked of the rules
 * for the principal `app:<appId>`, so a destination app can admit one other app's
 * writes on its own schema (`"create": ["app:portaliq"]`) without opening the
 * schema to the public and without the system scope, which stays reserved for
 * install and migration (ADR-099).
 *
 * A scope admits `create` only, unless its opener names more verbs: the unattended
 * handoff lane ({@see \OCA\OpenRegister\Service\Handoff\HandoffService::executeAsApp()})
 * also admits `read` and `update`, so the declaring app can read and update the
 * source it hands off. Every verb still needs a rule that names `app:<appId>`.
 * Like the other scopes it is a static PHP marker: nothing in a request can open,
 * close or change it. Nested contexts apply the innermost app, and the previous
 * one is in force again when the callable returns or throws.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class AppPrincipalContext {

	/**
	 * The prefix of an app principal in an authorization rule.
	 */
	public const PREFIX = 'app:';

	/**
	 * A Nextcloud app id: lower case letters, digits and underscores, starting with a letter.
	 */
	private const APP_ID_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/D';

	/**
	 * The verbs a scope admits when its opener names none.
	 */
	public const DEFAULT_VERBS = ['create'];

	/**
	 * The verbs a scope may admit at most.
	 */
	private const ALLOWED_VERBS = ['read', 'create', 'update'];

	/**
	 * The scopes, innermost last: the app id and the verbs it admits.
	 *
	 * @var array<int, array{app: string, verbs: string[]}>
	 */
	private static array $stack = [];


	/**
	 * Not instantiable — static scope only.
	 */
	private function __construct() {
	}//end __construct()


	/**
	 * Execute an operation with the named app as the acting app.
	 *
	 * @param string   $appId     The Nextcloud app id.
	 * @param callable $operation The operation to run.
	 * @param string[] $verbs     The verbs the app's rules may admit (read, create, update); create when omitted.
	 *
	 * @return mixed Whatever the operation returns.
	 *
	 * @throws InvalidArgumentException When the app id is not a valid app id, or a verb is not admissible.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public static function run(string $appId, callable $operation, array $verbs=self::DEFAULT_VERBS) {
		if (self::isValidAppId(appId: $appId) === false) {
			throw new InvalidArgumentException(message: 'Cannot act as app "' . $appId . '": it is not a valid app id.');
		}

		$unknown = array_diff($verbs, self::ALLOWED_VERBS);
		if ($verbs === [] || $unknown !== []) {
			throw new InvalidArgumentException(message: 'An app scope admits only read, create and update.');
		}

		self::$stack[] = ['app' => $appId, 'verbs' => array_values($verbs)];

		try {
			return $operation();
		} finally {
			array_pop(self::$stack);
		}
	}//end run()


	/**
	 * Whether a string is a valid Nextcloud app id.
	 *
	 * @param string $appId The candidate.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public static function isValidAppId(string $appId): bool {
		return preg_match(self::APP_ID_PATTERN, $appId) === 1;
	}//end isValidAppId()


	/**
	 * The acting app, or null outside a context.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public static function current(): ?string {
		if (self::$stack === []) {
			return null;
		}

		return self::$stack[array_key_last(self::$stack)]['app'];
	}//end current()

	/**
	 * Whether the innermost scope admits a verb for the acting app.
	 *
	 * @param string $verb The action asked (read, create, update, delete).
	 *
	 * @return bool False outside a context.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public static function admits(string $verb): bool {
		if (self::$stack === []) {
			return false;
		}

		return in_array($verb, self::$stack[array_key_last(self::$stack)]['verbs'], true);
	}//end admits()


	/**
	 * The principal of the acting app (`app:<appId>`), or null outside a context.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public static function principal(): ?string {
		$appId = self::current();
		if ($appId === null) {
			return null;
		}

		return self::PREFIX . $appId;
	}//end principal()
}//end class
