<?php

/**
 * The engine for federated configuration sharing.
 *
 * OpenRegister owns one way for any app to share its configuration over GitHub.
 * A type ({@see IShareableConfigType}) knows how to (de)serialise its own
 * configuration; this service owns everything common: producing a portable
 * bundle, publishing it to GitHub, and installing one — governed by the org's
 * trust rules.
 *
 * Two deliberate choices from the design:
 *  - **Credentials via the broker (Doriath).** Publishing never handles a GitHub
 *    token: it asks the credential broker to make the outbound call, and the
 *    broker injects the token it custodies (in Doriath's vault where installed,
 *    the Nextcloud vault otherwise). The token never enters this service.
 *  - **Trust is an org allowlist.** Installing from a source outside the org's
 *    allowlist is refused, and an empty allowlist allows no source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

/**
 * Bundles, publishes and installs shareable configuration.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class FederatedConfigService implements FederatedConfigServiceInterface {

	/**
	 * Outcome of discoverOutcome(): GitHub answered the search.
	 *
	 * @var string
	 */
	public const DISCOVERY_OK = 'ok';

	/**
	 * Outcome of discoverOutcome(): GitHub refused the search for its rate limit (403 or 429).
	 *
	 * @var string
	 */
	public const DISCOVERY_RATE_LIMITED = 'rate_limited';

	/**
	 * Outcome of discoverOutcome(): the search failed for any other reason.
	 *
	 * @var string
	 */
	public const DISCOVERY_UNREACHABLE = 'unreachable';

	/**
	 * The most bytes one fetchPackage() read returns (16 MiB).
	 *
	 * @var int
	 */
	public const MAX_PACKAGE_BYTES = FederatedConfigFetcher::MAX_PACKAGE_BYTES;

	/**
	 * The most files a file-by-file fetchPackage() read fetches.
	 *
	 * @var int
	 */
	public const MAX_PACKAGE_FILES = FederatedConfigFetcher::MAX_PACKAGE_FILES;

	/**
	 * Resolves types, installs bundles and holds the trust rules.
	 *
	 * @var FederatedConfigBundles
	 */
	private readonly FederatedConfigBundles $bundles;

	/**
	 * Writes to and reads from GitHub.
	 *
	 * @var FederatedConfigGitHub
	 */
	private readonly FederatedConfigGitHub $github;

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport      $transport The credential, signing and HTTP collaborators federated config sharing talks through.
	 * @param ShareableConfigTypeRegistry   $registry  The contributed types.
	 * @param FederatedConfigRuntime        $runtime   The org settings store, the logger and the user session.
	 * @param FederatedConfigRepoTools|null $repoTools The repository reader and tree committer; each is built from the transport when null.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		ShareableConfigTypeRegistry $registry,
		FederatedConfigRuntime $runtime,
		?FederatedConfigRepoTools $repoTools = null,
	) {
		$this->bundles = new FederatedConfigBundles(registry: $registry, runtime: $runtime, signer: $transport->signer);
		$this->github  = new FederatedConfigGitHub(transport: $transport, runtime: $runtime, repoTools: $repoTools);
	}//end __construct()











	/**
	 * The registered shareable types, as `{id, name, topic}` rows.
	 *
	 * @return array<int, array{id: string, name: string, topic: string}> The types.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function types(): array {
		return $this->bundles->types();
	}//end types()

	/**
	 * Produce a portable bundle for a selection of a type's configuration.
	 *
	 * @param string $typeId    The shareable type id.
	 * @param array  $selection What to share, in the type's own terms.
	 *
	 * @return array The portable bundle.
	 *
	 * @throws \UnexpectedValueException When no type owns the id.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function bundle(string $typeId, array $selection): array {
		return $this->bundles->bundle(typeId: $typeId, selection: $selection);
	}//end bundle()

	/**
	 * Install a bundle, subject to the org's source allowlist.
	 *
	 * @param string                        $typeId  The shareable type id.
	 * @param array                         $bundle  A bundle produced by a type of this id.
	 * @param string                        $source  Where the bundle came from (a repo/source id), for the allowlist.
	 * @param (callable(array): array)|null $prepare Runs on the verified bundle before it is imported, such as stamping an install target.
	 *
	 * @return array The install result.
	 *
	 * @throws \UnexpectedValueException When no type owns the id.
	 * @throws \RuntimeException When the source is not allowlisted.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When a type's install guard refuses the bundle for this caller.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
	 */
	#[\Override]
	public function install(string $typeId, array $bundle, string $source = '', ?callable $prepare = null): array {
		return $this->bundles->install(typeId: $typeId, bundle: $bundle, source: $source, prepare: $prepare);
	}//end install()

	/**
	 * Publish a bundle to a GitHub repository, with the token supplied by the
	 * broker (Doriath). One file per bundle path via the contents API.
	 *
	 * @param string $typeId The shareable type id.
	 * @param array $selection What to share.
	 * @param ConfigPublishTarget $target Where to publish: repo, path, branch and visibility of a created repo.
	 * @param string $credentialId The broker credential id custodying the GitHub token.
	 * @param string|null $appId The app the broker calls are made for; OpenRegister when null.
	 * @param string|null $actingUserId The acting user for a sessionless call, or null.
	 *
	 * @return array `{published: true, path, status}`.
	 *
	 * @throws \RuntimeException When the push fails.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function publish(
		string $typeId,
		array $selection,
		ConfigPublishTarget $target,
		string $credentialId,
		?string $appId = null,
		?string $actingUserId = null
	): array {
		return $this->github->publisher()->publish(
			type: $this->bundles->typeOrFail(typeId: $typeId),
			selection: $selection,
			target: $target,
			credentialId: $credentialId,
			identity: BrokerIdentity::of(appId: $appId, actingUserId: $actingUserId)
		);
	}//end publish()




	/**
	 * Publish many files into a GitHub repository as ONE commit (G4).
	 *
	 * Unlike {@see publish()}, which writes one bundle file with the contents
	 * API, this builds a Git Data commit on the branch tip's tree, so files
	 * outside the package survive, an existing repository can be updated
	 * (a republish, a bundle re-sync), and the new commit's sha comes back.
	 * The repository is created when absent, with the target's visibility and
	 * description; the request's topics are added to the repository's own.
	 * A request made {@see RepoFilesPublish::onlyIntoANewRepository()} refuses a
	 * repository that exists, and fails when it cannot create one, so it never
	 * writes into a repository it did not create.
	 *
	 * @param RepoFilesPublish $request The files, the message, the target and the broker credential.
	 *
	 * @return array{published: true, repo: string, branch: string, commit: string, files: int}
	 *
	 * @throws \RuntimeException When the repository exists for a new-only request, cannot be created
	 *                          for one, no file is publishable, or a GitHub call fails.
	 *
	 * @spec openspec/changes/store-through-federated-config
	 */
	#[\Override]
	public function publishFiles(RepoFilesPublish $request): array {
		return $this->github->publisher()->publishFiles(request: $request);
	}//end publishFiles()




	/**
	 * Discover published bundles across GitHub by their type's discovery topic.
	 *
	 * Discovery is public data (GitHub topic search), so it runs anonymously by
	 * default; when a broker credential is supplied it goes through the broker
	 * (higher rate limit, private-visible repos). Returns lightweight cards for a
	 * browse UI — never installs.
	 *
	 * @param string $topic The discovery topic to search for.
	 * @param string|null $credentialId Optional broker credential for an authenticated search.
	 * @param string|null $appId The app the broker calls are made for; OpenRegister when null.
	 * @param string|null $actingUserId The acting user for a sessionless call, or null.
	 *
	 * @return array<int, array<string, mixed>> The discovered repositories as
	 *                                          `{repo, name, description, url, stars, updated, topics}` cards.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function discover(string $topic, ?string $credentialId = null, ?string $appId = null, ?string $actingUserId = null): array {
		$identity = BrokerIdentity::of(appId: $appId, actingUserId: $actingUserId);

		return $this->github->fetcher()->discover(topic: $topic, credentialId: $credentialId, identity: $identity);
	}//end discover()

	/**
	 * Discover published bundles and say how the search went (see the interface).
	 *
	 * @param string              $topic        The discovery topic to search for.
	 * @param string              $term         A free-text term searched together with the topic; '' for none.
	 * @param string|null         $credentialId Optional broker credential for an authenticated search.
	 * @param BrokerIdentity|null $identity     The app and acting user the broker call is made for; OpenRegister when null.
	 *
	 * @return array{outcome: string, cards: array<int, array<string, mixed>>, brokerUsed: bool, rateLimited: bool, status: int}
	 *
	 * @spec openspec/changes/store-through-federated-config
	 */
	#[\Override]
	public function discoverOutcome(string $topic, string $term = '', ?string $credentialId = null, ?BrokerIdentity $identity = null): array {
		return $this->github->fetcher()->discoverOutcome(
			topic: $topic,
			term: $term,
			credentialId: $credentialId,
			identity: ($identity ?? BrokerIdentity::of())
		);
	}//end discoverOutcome()

	/**
	 * Fetch a published bundle file from a GitHub repository.
	 *
	 * The bridge between discover() (which returns repo cards) and install()
	 * (which takes a bundle): given a repo and the path of its bundle file, this
	 * reads and decodes it. Public repos are read anonymously; a broker credential
	 * is used when supplied (rate limit, private repos).
	 *
	 * @param string $repo The `owner/repo`.
	 * @param string $path The bundle file path within the repo.
	 * @param string|null $credentialId Optional broker credential for an authenticated read.
	 * @param string|null $appId The app the broker calls are made for; OpenRegister when null.
	 * @param string|null $actingUserId The acting user for a sessionless call, or null.
	 *
	 * @return array The decoded bundle.
	 *
	 * @throws \RuntimeException When the file cannot be fetched or decoded.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function fetchBundle(
		string $repo,
		string $path,
		?string $credentialId = null,
		?string $appId = null,
		?string $actingUserId = null
	): array {
		return $this->github->fetcher()->fetchBundle(
			repo: $repo,
			path: $path,
			credentialId: $credentialId,
			identity: BrokerIdentity::of(appId: $appId, actingUserId: $actingUserId)
		);
	}//end fetchBundle()

	/**
	 * Read a package's files out of a GitHub repository at a ref (G3).
	 *
	 * Unlike {@see fetchBundle()}, which reads one JSON file, this reads every
	 * file the caller names — a markdown package and the auxiliary files beside
	 * it, or a bundle's `skills/` and `agents/` trees — with ONE tarball download
	 * where it can, and falls back to the tree and one contents read per file
	 * when it cannot. A brokered read that the broker refuses is retried
	 * anonymously. The files are returned as they are; decoding a format is the
	 * calling type's job.
	 *
	 * @param string              $repo         The `owner/repo`.
	 * @param string|null         $ref          A branch, tag or commit; the default branch when null.
	 * @param array<int, string>  $paths        Exact paths, and prefixes ending in `/`; [] reads every file.
	 * @param string|null         $credentialId Optional broker credential for an authenticated read.
	 * @param BrokerIdentity|null $identity     The app and acting user a brokered read names; OpenRegister when null.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string} `source` is `archive`,
	 *                                                                              `tree`, or `none` when
	 *                                                                              the repository could not be read.
	 *
	 * @throws \RuntimeException When the repository or the ref is not a safe GitHub coordinate.
	 *
	 * @spec openspec/changes/store-through-federated-config
	 */
	#[\Override]
	public function fetchPackage(
		string $repo,
		?string $ref = null,
		array $paths = [],
		?string $credentialId = null,
		?BrokerIdentity $identity = null
	): array {
		return $this->github->fetcher()->package(repo: $repo, ref: $ref, paths: $paths, credentialId: $credentialId, identity: $identity);
	}//end fetchPackage()




	/**
	 * This instance's signing public key (base64) for others to trust.
	 *
	 * @return string The base64 Ed25519 public key.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function publicKey(): string {
		return $this->transport->signer->publicKey();
	}//end publicKey()






	/**
	 * The organisation's trust configuration (for a governance UI).
	 *
	 * @return array{sourceAllowlist: string, trustedKeys: string, publishGroups: string, installGroups: string}
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function getTrustConfig(): array {
		return $this->bundles->trust()->getTrustConfig();
	}//end getTrustConfig()

	/**
	 * Set one trust setting.
	 *
	 * @param string $field The trust field.
	 * @param string $value The new value.
	 *
	 * @return void
	 *
	 * @throws \UnexpectedValueException When the field is unknown.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function setTrustValue(string $field, string $value): void {
		$this->bundles->trust()->setTrustValue(field: $field, value: $value);
	}//end setTrustValue()

	/**
	 * Trust a publisher's public key.
	 *
	 * @param string $publicKey The key to add to the trusted list.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function trustPublisherKey(string $publicKey): void {
		$this->bundles->trust()->trustPublisherKey(publicKey: $publicKey);
	}//end trustPublisherKey()

	/**
	 * Whether a source is on the org's allowlist.
	 *
	 * @param string $source The source id (repo or org).
	 *
	 * @return bool True when allowed.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function isSourceAllowed(string $source): bool {
		return $this->bundles->trust()->isSourceAllowed(source: $source);
	}//end isSourceAllowed()

}//end class
