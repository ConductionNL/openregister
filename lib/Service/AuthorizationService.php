<?php

/**
 * Authorization Service for validating incoming API requests.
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
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Service;

use OC\AppFramework\Middleware\Security\Exceptions\SecurityException;
use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Exception\AuthenticationException;
use OCA\OpenRegister\Kernel\Contracts\ConsumerCredentialCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TokenAttributionContextInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsumerTokenGrantBinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\NamedIdentifier;
use OCA\OpenRegister\Kernel\Contracts\Value\TokenIdentity;
use OCA\OpenRegister\Service\Consumer\BearerHeader;
use OCA\OpenRegister\Service\Consumer\ConsumerMapperSource;
use OCA\OpenRegister\Service\Consumer\ConsumerSource;
use OCA\OpenRegister\Service\Consumer\CorsOriginReflection;
use OCA\OpenRegister\Service\Consumer\EndpointAllowList;
use OCA\OpenRegister\Service\Consumer\JwtValidator;
use OCA\OpenRegister\Service\Consumer\ResolvedConsumer;
use OCP\AppFramework\Http\Response;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Service class for handling authorization on incoming calls.
 *
 * Supports JWT (HMAC, RSA PKCS1 and RSA-PSS), Basic Auth, OAuth2 Bearer, and
 * API Key validation. Every entry point is public and takes an optional
 * {@see ConsumerSource}: OpenRegister's own consumer table by default, or the
 * caller's store (integriq keeps its consumers as objects of its own schema).
 * The consumer that authenticated is read back with getResolvedConsumer().
 *
 * @package OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class AuthorizationService implements ConsumerCredentialCheckInterface {

	/**
	 * Supported HMAC algorithms.
	 *
	 * @var string[]
	 */
	public const HMAC_ALGORITHMS = ['HS256', 'HS384', 'HS512'];

	/**
	 * Supported PKCS1 (RSA) algorithms.
	 *
	 * @var string[]
	 */
	public const PKCS1_ALGORITHMS = ['RS256', 'RS384', 'RS512'];

	/**
	 * Supported PSS (RSA-PSS) algorithms.
	 *
	 * @var string[]
	 */
	public const PSS_ALGORITHMS = ['PS256', 'PS384', 'PS512'];

	/**
	 * The consumer resolved for the current request, or null.
	 *
	 * @var ResolvedConsumer|null
	 */
	private ?ResolvedConsumer $resolvedConsumer = null;

	/**
	 * Nextcloud user manager.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * Nextcloud user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group lookups for an endpoint's users/groups allow-list.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * What the calling token may do (the consumer grant binder), or null.
	 *
	 * @var ConsumerTokenGrantBinderInterface|null
	 */
	private readonly ?ConsumerTokenGrantBinderInterface $tokenGrantSource;

	/**
	 * Carries the calling token to the audit writer, or null.
	 *
	 * @var TokenAttributionContextInterface|null
	 */
	private readonly ?TokenAttributionContextInterface $tokenContext;

	/**
	 * Distributed cache for jti replay refusal, or null.
	 *
	 * @var ICacheFactory|null
	 */
	private readonly ?ICacheFactory $cacheFactory;

	/**
	 * The current request (the OAuth Bearer guard), or null.
	 *
	 * @var IRequest|null
	 */
	private readonly ?IRequest $request;

	/**
	 * Constructor.
	 *
	 * @param UserDirectory           $directory      Nextcloud user session, user manager and group lookups for an
	 *                                                endpoint's users/groups allow-list
	 * @param ConsumerMapperInterface $consumerMapper Consumer database mapper
	 * @param AuthorizationTokens     $tokens         What the calling token may do, and who presented it
	 * @param AuthorizationRequest    $guard          The current request and the jti replay cache
	 */
	public function __construct(
		UserDirectory $directory,
		private readonly ConsumerMapperInterface $consumerMapper,
		// BOTH TOKEN COLLABORATORS STAY: `tokens->grants` answers what a token
		// may DO, `tokens->attribution` carries who presented it to the audit
		// writer. Dropping either would compile and quietly disable the other's
		// feature on an authorisation path.
		AuthorizationTokens $tokens = new AuthorizationTokens(),
		AuthorizationRequest $guard = new AuthorizationRequest(),
	) {
		$this->userManager      = $directory->users;
		$this->userSession      = $directory->session;
		$this->groupManager     = $directory->groups;
		$this->tokenGrantSource = $tokens->grants;
		$this->tokenContext     = $tokens->attribution;
		$this->cacheFactory     = $guard->cacheFactory;
		$this->request          = $guard->request;
	}//end __construct()

	/**
	 * The consumer the last authorize call on this request authenticated, or null.
	 *
	 * JWT and consumer-backed API keys resolve a consumer; Basic, OAuth and
	 * rule-inline API keys authenticate a Nextcloud user and leave this null,
	 * so a caller keys rate limits on the client instead.
	 *
	 * @return ResolvedConsumer|null The consumer, with its store's own row in `record`.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function getResolvedConsumer(): ?ResolvedConsumer {
		return $this->resolvedConsumer;
	}//end getResolvedConsumer()

	/**
	 * The consumer source for a call: the caller's, or OpenRegister's own table.
	 *
	 * @param ConsumerSource|null $consumers The caller's source.
	 *
	 * @return ConsumerSource
	 */
	private function sourceFor(?ConsumerSource $consumers): ConsumerSource {
		return $consumers ?? new ConsumerMapperSource(consumers: $this->consumerMapper);
	}//end sourceFor()

	/**
	 * Make the user the acting user for THIS request only.
	 *
	 * `setUser()` also writes the user into the PHP session, so a credential
	 * call carrying a browser session cookie would reassign that browser's
	 * session to the credential's user (ADR-099). The volatile setter persists
	 * nothing.
	 *
	 * @param IUser|null $user The user.
	 *
	 * @return void
	 */
	private function actAs(?IUser $user): void {
		$this->userSession->setVolatileActiveUser($user);
	}//end actAs()

	/**
	 * The account a credential acts as, refused when it is gone or disabled.
	 *
	 * An API key, consumer or token outlives the account it names. Disabling
	 * that account is how an administrator stops a person, so it must stop
	 * every credential that acts as them too.
	 *
	 * @param string $userId  The account the credential names.
	 * @param string $refusal The refusal message, the same one an unknown credential gets.
	 *
	 * @return IUser The enabled account.
	 *
	 * @throws AuthenticationException When the account does not exist or is disabled.
	 */
	private function enabledAccount(string $userId, string $refusal): IUser {
		$user = $this->userManager->get($userId);
		if ($user === null || $user->isEnabled() === false) {
			throw new AuthenticationException(message: $refusal, details: []);
		}

		return $user;
	}//end enabledAccount()

	/**
	 * Bind the consumer's stored grant as the ceiling on this request.
	 *
	 * Call before acting as the consumer's user, so the request never runs as
	 * that user without the ceiling. A consumer without a grant binds null,
	 * which narrows nothing.
	 *
	 * @param ResolvedConsumer $consumer   The consumer whose credential was accepted.
	 * @param string           $fallbackId Grant id when the consumer has no uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function bindConsumerGrant(ResolvedConsumer $consumer, string $fallbackId): void {
		// Bound, then counted against the grant's own rate limit, before acting as the user.
		$this->tokenGrantSource?->bindConsumerGrant(
			storedAuthorization: $consumer->configuration,
			tokenId: (string)($consumer->uuid ?? $fallbackId),
			cacheFactory: $this->cacheFactory,
			now: time()
		);
	}//end bindConsumerGrant()

	/**
	 * Tell the audit writer which consumer's token opened this request.
	 *
	 * The authorisation layer is the ONLY place that knows this. A JWT presents
	 * no Nextcloud app password, so the resolver behind the audit token context finds
	 * nothing to work with, and by the time the save path writes an audit row
	 * the issuer is long out of scope. Without this call a koppeling
	 * authenticating by JWT writes rows that cannot say which koppeling wrote
	 * them, which is the whole question the attribution exists to answer.
	 *
	 * Optional and fail-soft on purpose: this is bookkeeping attached to an
	 * authorisation path, and a container without the context registered must
	 * still be able to authorise a call.
	 *
	 * @param ResolvedConsumer                                 $consumer   The issuer whose credential was accepted.
	 * @param array{mechanism: string, reference: string|null} $credential How it authenticated, and the credential's own identifier (never its value).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function claimConsumerToken(ResolvedConsumer $consumer, array $credential): void {
		if ($this->tokenContext === null) {
			return;
		}

		$this->tokenContext->claim(
			new TokenIdentity(
				mechanism: $credential['mechanism'],
				token: new NamedIdentifier(id: $credential['reference'], name: $consumer->name),
				owner: new NamedIdentifier(id: $consumer->userId),
				consumer: new NamedIdentifier(id: $consumer->uuid, name: $consumer->name),
			)
		);
	}//end claimConsumerToken()

	/**
	 * Find the consumer for a given JWT issuer.
	 *
	 * @param string         $issuer    The issuer from the JWT token.
	 * @param ConsumerSource $consumers Where consumers live.
	 *
	 * @return ResolvedConsumer The consumer matching the issuer.
	 *
	 * @throws AuthenticationException Thrown if no issuer was found.
	 */
	private function findIssuer(string $issuer, ConsumerSource $consumers): ResolvedConsumer {
		$consumer = $consumers->findByIssuer(issuer: $issuer);

		if ($consumer === null) {
			throw new AuthenticationException(
				message: 'The issuer was not found',
				details: ['iss' => $issuer]
			);
		}

		return $consumer;
	}//end findIssuer()

	/**
	 * Validate data in the JWT payload.
	 *
	 * @param array $payload The payload of the JWT token.
	 *
	 * @return void
	 *
	 * Checks: iat present and not in the future beyond the clock skew; exp
	 * (default iat + 1 hour) not passed; nbf, when present, reached; jti, when
	 * present, not seen before (it is remembered until the token expires). A
	 * caller-supplied exp is not capped here: whether OpenRegister caps a
	 * token's lifetime is an open question (Q4).
	 *
	 * @throws AuthenticationException If the token is missing iat, expired, not yet valid, issued in the future or replayed.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function validatePayload(array $payload): void {
		(new JwtValidator(cacheFactory: $this->cacheFactory))->validateClaims(payload: $payload);
	}//end validatePayload()

	/**
	 * Validate data in the JWT payload of a token presented by a ZGW consumer.
	 *
	 * The same checks as validatePayload(), except that the iat may lie up to
	 * JwtValidator::ZGW_ISSUE_TIME_SKEW_SECONDS (300 s) ahead instead of 60 s:
	 * VNG's ZGW API test collections and Open Zaak clients sign with an iat a
	 * few minutes ahead. Callers serving a ZGW API (dossiq's ZgwJwtValidator)
	 * call this one; every other consumer keeps validatePayload().
	 *
	 * @param array $payload The payload of the JWT token.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException If the token is missing iat, expired, not yet valid, issued too far ahead or replayed.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function validateZgwPayload(array $payload): void {
		(new JwtValidator(cacheFactory: $this->cacheFactory))->validateZgwClaims(payload: $payload);
	}//end validateZgwPayload()

	/**
	 * Checks if authorization header contains a valid JWT token.
	 *
	 * @param string              $authorization The authorization header value.
	 * @param ConsumerSource|null $consumers     Where the issuer is looked up (default: OpenRegister's consumers).
	 *
	 * @return void
	 *
	 * @throws AuthenticationException If the token is invalid.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	#[\Override]
	public function authorizeJwt(string $authorization, ConsumerSource|null $consumers=null): void {
		$this->resolvedConsumer = null;
		[$issuer, $payload] = $this->verifiedJwtIssuer(authorization: $authorization, consumers: $consumers);

		// 🔴 THIS LINE IS THE ROW. Making the Consumer act AS its Nextcloud
		// user is what gives a supplier the handler's whole desk: the token
		// resolves to a person and inherits everything that person may do
		// (row Q13.20). Binding the Consumer's grant beside it turns the
		// principal into a filtered one — intersection, never substitution, so
		// it can only narrow what that user could already do.
		//
		// Bound BEFORE the user is set, so there is no window in which the
		// request is the user with no ceiling on it.
		$this->bindConsumerGrant(consumer: $issuer, fallbackId: (string)$payload['iss']);

		// A consumer without a userId keeps acting as nobody; one that names
		// an account acts only while that account exists and is enabled.
		$issuerUser = null;
		if ((string)$issuer->userId !== '') {
			$issuerUser = $this->enabledAccount(userId: (string)$issuer->userId, refusal: 'Invalid token');
		}

		$this->resolvedConsumer = $issuer;
		$this->actAs(user: $issuerUser);

		$reference = $this->jwtReference(payload: $payload, issuer: $issuer);
		$this->claimConsumerToken(consumer: $issuer, credential: ['mechanism' => 'jwt', 'reference' => $reference]);

	}//end authorizeJwt()

	/**
	 * Decode a bearer JWT, find its issuer and verify the token against that issuer.
	 *
	 * @param string              $authorization The Authorization header value, `Bearer <token>`.
	 * @param ConsumerSource|null $consumers     Where the issuers are read from, or null for the default source.
	 *
	 * @return array{0: ResolvedConsumer, 1: array<string, mixed>} The issuer and the verified payload.
	 *
	 * @throws AuthenticationException When the token, its signature or its claims are not valid.
	 */
	private function verifiedJwtIssuer(string $authorization, ConsumerSource|null $consumers): array {
		$token = substr(string: $authorization, offset: strlen(string: 'Bearer '));

		$validator = new JwtValidator(cacheFactory: $this->cacheFactory);
		[$header, $payload] = $validator->decode(token: $token);

		$issuer = $this->findIssuer(issuer: (string)$payload['iss'], consumers: $this->sourceFor(consumers: $consumers));

		// The algorithm comes from the issuer's stored configuration, never
		// from the token header (algorithm confusion); RS/PS are verified
		// against the RSA public key and never fall through to HMAC.
		$validator->verifyPinned(jwt: new Consumer\DecodedJwt(token: $token, header: $header), configuration: $issuer->configuration);
		$validator->validateClaims(payload: $payload);

		return [$issuer, $payload];
	}//end verifiedJwtIssuer()

	/**
	 * The reference a JWT use is recorded under: its own `jti`, else the issuer's uuid.
	 *
	 * The JWT's own id lets a single credential be revoked by name. The token
	 * itself is never passed on: the audit trail is shipped off the instance and
	 * retained for years, and a credential in it is a breach waiting for somebody
	 * to grep for it.
	 *
	 * @param array<string, mixed> $payload The verified JWT payload.
	 * @param ResolvedConsumer     $issuer  The consumer that issued the token.
	 *
	 * @return string|null The reference.
	 */
	private function jwtReference(array $payload, ResolvedConsumer $issuer): string|null {
		if (isset($payload['jti']) === true && is_string($payload['jti']) === true && $payload['jti'] !== '') {
			return $payload['jti'];
		}

		return $issuer->uuid;
	}//end jwtReference()

	/**
	 * Authorize user based on HTTP Basic Auth.
	 *
	 * @param string $header The authorization header value
	 * @param array $users The users allowed to authenticate
	 * @param array $groups The groups allowed to authenticate
	 *
	 * @return void
	 *
	 * @throws AuthenticationException If credentials are invalid or the user is outside the allow-list.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 *
	 * @orphan-auth exclude cross-app entry point; caller is integriq's endpoint runtime (gate 23 gap 2)
	 */
	public function authorizeBasic(string $header, array $users = [], array $groups = []): void {
		$this->resolvedConsumer = null;
		$user = $this->basicUser(header: $header);

		$audience = new Consumer\EndpointAudience(users: $users, groups: $groups);
		(new EndpointAllowList(groupManager: $this->groupManager))->assertAdmits(user: $user, audience: $audience);
		$this->actAs(user: $user);

	}//end authorizeBasic()

	/**
	 * The user whose password a Basic header carries.
	 *
	 * @param string $header The authorization header value.
	 *
	 * @return IUser The user the password belongs to.
	 *
	 * @throws AuthenticationException If the header is malformed, the password is wrong or the account is disabled.
	 */
	private function basicUser(string $header): IUser {
		$header = substr(string: $header, offset: strlen(string: 'Basic '));

		// Guard against malformed base64 (base64_decode returns false on
		// invalid input, which explode() cannot accept in PHP 8).
		$decode = base64_decode(string: $header, strict: true);
		if ($decode === false || str_contains($decode, ':') === false) {
			throw new AuthenticationException(message: 'Invalid username or password', details: []);
		}

		// Limit to 2 parts so a password containing ':' is preserved intact.
		[$username, $password] = explode(separator: ':', string: $decode, limit: 2);

		$user = $this->userManager->checkPassword($username, $password);

		// The password check answers for a disabled account too; a disabled
		// account gets the same refusal as a wrong password.
		if ($user === false || $user->isEnabled() === false) {
			throw new AuthenticationException(message: 'Invalid username or password', details: []);
		}

		return $user;
	}//end basicUser()

	/**
	 * Authorize user based on OAuth2 Bearer token.
	 *
	 * @param string $header The authorization header value
	 * @param array $users The users allowed to authenticate
	 * @param array $groups The groups allowed to authenticate
	 *
	 * @return void
	 *
	 * Nextcloud validates the Bearer token before this runs; this makes sure the
	 * request really carried one, so a plain session cookie plus a made-up
	 * header value is not taken for a token.
	 *
	 * @throws AuthenticationException If the token is invalid, the request carried no Bearer header, or the user is outside the allow-list.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 *
	 * @orphan-auth exclude cross-app entry point; caller is integriq's endpoint runtime (gate 23 gap 2)
	 */
	public function authorizeOAuth(string $header, array $users = [], array $groups = []): void {
		$this->resolvedConsumer = null;
		(new BearerHeader(header: $header))->assertPresent();
		$this->assertRequestCarriedBearer();
		$user = $this->oauthSessionUser();

		$audience = new Consumer\EndpointAudience(users: $users, groups: $groups);
		(new EndpointAllowList(groupManager: $this->groupManager))->assertAdmits(user: $user, audience: $audience);

	}//end authorizeOAuth()

	/**
	 * Refuse a request that did not itself carry a Bearer Authorization header.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException If the request is missing or carried no Bearer header.
	 */
	private function assertRequestCarriedBearer(): void {
		// Fail closed without the request: the header is the only proof that
		// Nextcloud authenticated a token rather than a session cookie.
		$requestHeader = (string)$this->request?->getHeader('Authorization');
		if (str_starts_with($requestHeader, 'Bearer ') === false) {
			throw new AuthenticationException(
				message: 'Not authorized',
				details: ['reason' => 'OAuth endpoints require Bearer token authentication, not session cookie auth.']
			);
		}
	}//end assertRequestCarriedBearer()

	/**
	 * The signed-in user Nextcloud resolved the Bearer token to.
	 *
	 * @return IUser The user.
	 *
	 * @throws AuthenticationException If nobody is signed in.
	 */
	private function oauthSessionUser(): IUser {
		$user = $this->userSession->getUser();
		if ($this->userSession->isLoggedIn() === false || $user === null) {
			throw new AuthenticationException(
				message: 'Not authorized',
				details: ['reason' => 'The token you used has either expired or was not recognized as a valid token']
			);
		}

		return $user;
	}//end oauthSessionUser()

	/**
	 * Authorize the Nextcloud user of the current browser session.
	 *
	 * For endpoints that accept a signed-in Nextcloud user. The request must
	 * pass Nextcloud's CSRF check, because an app's dispatch route is usually
	 * #[NoCSRFRequired] and would otherwise be forgeable from any origin. Fails
	 * closed when the request is not available.
	 *
	 * @param array $users  The users allowed (uid or e-mail); empty with empty groups means any user.
	 * @param array $groups The groups allowed.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException Without a signed-in user, without a passing CSRF check, or outside the allow-list.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 *
	 * @orphan-auth exclude cross-app entry point; caller is integriq's endpoint runtime (gate 23 gap 2)
	 */
	public function authorizeNcSession(array $users = [], array $groups = []): void {
		$this->resolvedConsumer = null;
		$user = $this->sessionUser();
		$this->assertSameOriginRequest();

		$audience = new Consumer\EndpointAudience(users: $users, groups: $groups);
		(new EndpointAllowList(groupManager: $this->groupManager))->assertAdmits(user: $user, audience: $audience);
	}//end authorizeNcSession()

	/**
	 * The signed-in Nextcloud user of this session.
	 *
	 * @return IUser The user.
	 *
	 * @throws AuthenticationException Without a signed-in user.
	 */
	private function sessionUser(): IUser {
		$user = $this->userSession->getUser();
		if ($this->userSession->isLoggedIn() === false || $user === null) {
			throw new AuthenticationException(
				message: 'Not authorized',
				details: ['reason' => 'This endpoint requires an authenticated Nextcloud session.']
			);
		}

		return $user;
	}//end sessionUser()

	/**
	 * Refuse a request that does not pass the CSRF check.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException Without a passing CSRF check.
	 */
	private function assertSameOriginRequest(): void {
		if ($this->request?->passesCSRFCheck() !== true) {
			throw new AuthenticationException(
				message: 'Not authorized',
				details: ['reason' => 'A same-origin request with a valid CSRF request token is required for session authentication.']
			);
		}
	}//end assertSameOriginRequest()

	/**
	 * Add CORS headers to controller result.
	 *
	 * @param IRequest $request The incoming request
	 * @param Response $response The outgoing response
	 *
	 * @return Response The updated response.
	 *
	 * @throws SecurityException If CSRF-unsafe headers are detected.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-3/tasks.md#task-5
	 */
	public function corsAfterController(IRequest $request, Response $response): Response {
		return (new CorsOriginReflection())->apply(request: $request, response: $response);
	}//end corsAfterController()

	/**
	 * Authorize user based on API key.
	 *
	 * The endpoint's own keys (`key => uid`) are tried first; then a consumer
	 * whose configured `apiKey` equals the presented key, which is then the
	 * resolved consumer. Comparisons are constant-time; an empty key never
	 * matches.
	 *
	 * @param string              $header    The API key from the request header
	 * @param array               $keys      Map of valid API keys to user IDs
	 * @param ConsumerSource|null $consumers Where consumer keys are looked up (default: OpenRegister's consumers).
	 *
	 * @return void
	 *
	 * @throws AuthenticationException If the API key is invalid.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 *
	 * @orphan-auth exclude cross-app entry point; caller is integriq's endpoint runtime (gate 23 gap 2)
	 */
	#[\Override]
	public function authorizeApiKey(string $header, array $keys, ?ConsumerSource $consumers=null): void {
		$this->resolvedConsumer = null;
		if ($header !== '' && $this->actAsEndpointKeyUser(header: $header, keys: $keys) === true) {
			return;
		}

		$this->actAsKeyConsumer(consumer: $this->keyConsumer(header: $header, consumers: $consumers));
	}//end authorizeApiKey()

	/**
	 * The consumer that holds an API key, refusing an empty or unknown key.
	 *
	 * An empty key is refused before any lookup, as it was before the endpoint keys are tried.
	 *
	 * @param string              $header    The API key from the request header
	 * @param ConsumerSource|null $consumers Where consumer keys are looked up (default: OpenRegister's consumers).
	 *
	 * @return ResolvedConsumer The consumer holding the key.
	 *
	 * @throws AuthenticationException If the API key is empty or no consumer holds it.
	 */
	private function keyConsumer(string $header, ?ConsumerSource $consumers): ResolvedConsumer {
		$consumer = null;
		if ($header !== '') {
			$consumer = $this->sourceFor(consumers: $consumers)->findByApiKey(apiKey: $header);
		}

		if ($consumer === null) {
			throw new AuthenticationException(message: 'Invalid API key', details: []);
		}

		return $consumer;
	}//end keyConsumer()

	/**
	 * Act as the user of the endpoint key that matches the header, when one does.
	 *
	 * @param string $header The API key from the request header.
	 * @param array  $keys   Map of valid API keys to user IDs.
	 *
	 * @return bool True when an endpoint key matched and its user is now acting.
	 *
	 * @throws AuthenticationException If the matching key's user does not exist or is disabled.
	 */
	private function actAsEndpointKeyUser(string $header, array $keys): bool {
		foreach ($keys as $key => $userId) {
			if (hash_equals((string)$key, $header) === true) {
				$this->actAs(user: $this->enabledAccount(userId: (string)$userId, refusal: 'Invalid API key'));
				return true;
			}
		}

		return false;
	}//end actAsEndpointKeyUser()

	/**
	 * Bind the key consumer's grant, then act as its user and claim the token.
	 *
	 * @param ResolvedConsumer $consumer The consumer whose API key matched.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException If the consumer's account does not exist or is disabled.
	 */
	private function actAsKeyConsumer(ResolvedConsumer $consumer): void {
		$this->bindConsumerGrant(consumer: $consumer, fallbackId: $consumer->name);

		$keyUser = null;
		if ((string)$consumer->userId !== '') {
			$keyUser = $this->enabledAccount(userId: (string)$consumer->userId, refusal: 'Invalid API key');
		}

		$this->resolvedConsumer = $consumer;
		if ($keyUser !== null) {
			$this->actAs(user: $keyUser);
		}

		$this->claimConsumerToken(consumer: $consumer, credential: ['mechanism' => 'apiKey', 'reference' => $consumer->uuid]);
	}//end actAsKeyConsumer()
}//end class
