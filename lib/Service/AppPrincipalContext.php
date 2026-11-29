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
 * Like the other scopes it is a static PHP marker: nothing in a request can open,
 * close or change it. Nested contexts apply the innermost app, and the previous
 * one is in force again when the callable returns or throws.
 *
 * @spec openspec/changes/app-principal-for-organisation-writes/specs/rbac-scopes/spec.md
 */
final class AppPrincipalContext {

	/**
	 * The prefix of an app principal in an authorization rule.
	 */
	public const PREFIX = 'app:';

	/**
	 * A Nextcloud app id: lower case letters, digits and underscores, starting with a letter.
	 */
	private const APP_ID_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

	/**
	 * The app ids, innermost last.
	 *
	 * @var string[]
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
	 *
	 * @return mixed Whatever the operation returns.
	 *
	 * @throws InvalidArgumentException When the app id is not a valid app id.
	 *
	 * @spec openspec/changes/app-principal-for-organisation-writes/specs/rbac-scopes/spec.md
	 */
	public static function run(string $appId, callable $operation) {
		if (self::isValidAppId(appId: $appId) === false) {
			throw new InvalidArgumentException(message: 'Cannot act as app "' . $appId . '": it is not a valid app id.');
		}

		self::$stack[] = $appId;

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
	 * @spec openspec/changes/app-principal-for-organisation-writes/specs/rbac-scopes/spec.md
	 */
	public static function isValidAppId(string $appId): bool {
		return preg_match(self::APP_ID_PATTERN, $appId) === 1;
	}//end isValidAppId()


	/**
	 * The acting app, or null outside a context.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/app-principal-for-organisation-writes/specs/rbac-scopes/spec.md
	 */
	public static function current(): ?string {
		if (self::$stack === []) {
			return null;
		}

		return self::$stack[array_key_last(self::$stack)];
	}//end current()


	/**
	 * The principal of the acting app (`app:<appId>`), or null outside a context.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/app-principal-for-organisation-writes/specs/rbac-scopes/spec.md
	 */
	public static function principal(): ?string {
		$appId = self::current();
		if ($appId === null) {
			return null;
		}

		return self::PREFIX . $appId;
	}//end principal()
}//end class
