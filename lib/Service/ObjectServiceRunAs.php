<?php

/**
 * Running as another identity on ObjectService
 *
 * The run-as helpers, moved out of ObjectService unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Structural move of existing methods, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use InvalidArgumentException;
use OCP\IUser;

/**
 * Running as another identity on ObjectService.
 */
trait ObjectServiceRunAs
{

    /**
     * Run a callable as a NAMED user, with that user's RBAC and multitenancy.
     *
     * The opposite of runAsSystem(): this narrows rather than elevates. It
     * exists because the read side of the query layer has no acting-user
     * parameter at all — `findAll()` and everything under it resolve the
     * subject from the session, and the two handlers that build the RBAC and
     * organisation predicates (MagicRbacHandler, MagicOrganizationHandler) read
     * `IUserSession::getUser()` directly at roughly a dozen points. A caller who
     * has an explicit user in hand therefore has nowhere to put it.
     *
     * Threading a `?IUser` through would mean changing about twenty signatures
     * across six layers plus OrganisationService and its UID-keyed caches, and
     * missing any one of them yields a query that silently disagrees with the
     * others. Setting the session subject for the duration of the call moves
     * every one of those readers in lockstep instead, including the caches,
     * which are keyed by UID and so stay correct by construction.
     *
     * This is the pattern the background jobs already use — see
     * ActorForwardedJob, which sets the actor, runs, and restores in a
     * `finally` so a cron process never carries one job's identity into the
     * next. Restoring the PREVIOUS user rather than clearing means nesting
     * composes correctly.
     *
     * This does not grant anything. If the named user cannot see a row, neither
     * can the callable, also when the caller runs inside a system-operation scope:
     * that scope is lifted for the callable.
     *
     * 🔴 `setVolatileActiveUser()`, NOT `setUser()`. The two differ in one way
     * that matters here: `setUser()` also writes `user_id` into the PHP session,
     * and `lib/base.php` starts a real session on every request but
     * `status.php`. A `finally` covers a throw, but not a fatal and not an
     * `exit()` — so with `setUser()` a dying request leaves the acting identity
     * written into the caller's session, and the response carries a session
     * cookie for it. `setVolatileActiveUser()` (Nextcloud 29.0+; every fleet app
     * declares `min-version="32"`) sets the active user and nothing else, so
     * there is no persisted state to leak in the first place. The restore below
     * is then a correctness measure for the rest of THIS request rather than the
     * only thing standing between a scope and a hijacked session.
     *
     * This is a workaround for a missing parameter, not the end state. ADR-099
     * keeps threading an acting user through the query layer as the target and
     * records why it is not reachable in one change.
     *
     * @param IUser    $user      The user to act as.
     * @param callable $operation The operation to execute as that user.
     *
     * @return mixed Whatever the callable returns.
     *
     * @spec openspec/specs/delegated-identity/spec.md
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    #[\Override]
    public function runAs(IUser $user, callable $operation)
    {
        $previousUser = $this->caller->userSession->getUser();
        $this->caller->userSession->setVolatileActiveUser($user);

        try {
            // A system scope would otherwise answer every check for the named user.
            return (new SystemOperationContext())->suspend($operation);
        } finally {
            // ALWAYS restore, including on a throw, so a long-lived process
            // (cron worker, queue runner) never leaks this identity forward.
            // Restore the PREVIOUS user rather than clearing, so that a nested
            // scope returns control to its immediate caller's identity and not
            // to nobody.
            $this->caller->userSession->setVolatileActiveUser($previousUser);
        }
    }//end runAs()

    /**
     * Run a callable in an anonymous evaluation context with the request's token grant suspended.
     *
     * The token grant is per-request state on a DI service, not on the session,
     * so neither incognito mode nor the volatile-user clear reaches it.
     * TokenGrantSource restores it in its own `finally`, so the two scopes unwind
     * independently and a throw in either still leaves the request as it found it.
     * `?? null` rather than `=== null`: several unit tests build this service with
     * newInstanceWithoutConstructor(), which leaves every promoted property
     * UNINITIALISED; reading one with `===` raises "must not be accessed before
     * initialization", while `??` answers without throwing.
     *
     * @param callable $operation The operation to execute.
     *
     * @return mixed Whatever the callable returns.
     */
    private function runWithoutTokenGrant(callable $operation): mixed
    {
        $grantSource = ($this->caller->tokenGrantSource ?? null);
        if ($grantSource === null) {
            return (new AnonymousEvaluationContext())->run($operation);
        }

        return $grantSource->runWithoutGrant(
            static fn () => (new AnonymousEvaluationContext())->run($operation)
        );
    }//end runWithoutTokenGrant()

    /**
     * Run a callable acting for one organisation, as a caller who is not a Nextcloud user.
     *
     * For code that serves callers outside Nextcloud's user base, such as a
     * portal account whose organisation the app verified from a signed session
     * or claim. Inside the callable:
     *
     * - the organisation is the caller's organisation for every tenancy
     *   decision: the organisation filter (with its parent chain and shared
     *   master data), the `$organisation` token in read rules, and the
     *   organisation stamped on new objects;
     * - the callable runs as {@see runAsAnonymous()}: the session user, an API
     *   token's grant and the system scope do not apply, so with RBAC on only
     *   `public` rules decide;
     * - the organisation filter cannot be switched off: `_multitenancy: false`,
     *   the admin bypass and rules marked `crossOrganisation` do not widen it.
     *
     * Only PHP code can open the context; nothing in a request can. It is
     * restored when the callable ends, also on a throw, and nested contexts
     * apply the innermost organisation.
     *
     * @param string   $organisationUuid The organisation to act for.
     * @param callable $operation        The operation to run.
     *
     * @return mixed Whatever the callable returns.
     *
     * @throws InvalidArgumentException When the organisation does not exist or is not active.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function runForOrganisation(string $organisationUuid, callable $operation)
    {
        if ($this->organisationService->findContextOrganisation(uuid: $organisationUuid) === null) {
            throw new InvalidArgumentException(
                message: 'Cannot act for organisation "'.$organisationUuid.'": it does not exist or is not active.'
            );
        }

        return (new OrganisationContext())->run(
            $organisationUuid,
            fn () => $this->runAsAnonymous(operation: $operation)
        );
    }//end runForOrganisation()

    /**
     * Run a callable acting for one organisation, as the named app, without a Nextcloud user.
     *
     * Like runForOrganisation(), with one addition: inside the callable a create that
     * the `public` rules refuse is also decided by the schema's rules for the
     * principal `app:<appId>`. A destination app grants that principal on its own
     * schema (`"create": ["app:portaliq"]`) to accept another app's writes into a
     * schema that is closed to the public; withdrawing the grant closes the door.
     *
     * Only create is admitted this way. Reads, updates and deletes are decided
     * exactly as in runForOrganisation(): the session user, an API token's grant
     * and the system scope do not apply, and the organisation filter always does.
     * The system scope is never used, so the boundary of runAsSystem() (ADR-099)
     * is unchanged.
     *
     * @param string   $appId            The Nextcloud app id that acts.
     * @param string   $organisationUuid The organisation to act for.
     * @param callable $operation        The operation to run.
     *
     * @return mixed Whatever the callable returns.
     *
     * @throws InvalidArgumentException When the app id is invalid, or the organisation does not exist or is not active.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) AppPrincipalContext is the static scope helper.
     *
     * @spec openspec/specs/rbac-scopes/spec.md
     */
    public function runForOrganisationAsApp(string $appId, string $organisationUuid, callable $operation)
    {
        if (AppPrincipalContext::isValidAppId(appId: $appId) === false) {
            throw new InvalidArgumentException(
                message: 'Cannot act as app "'.$appId.'": it is not a valid app id.'
            );
        }

        return $this->runForOrganisation(
            organisationUuid: $organisationUuid,
            operation: static fn () => AppPrincipalContext::run($appId, $operation)
        );
    }//end runForOrganisationAsApp()
}//end trait
