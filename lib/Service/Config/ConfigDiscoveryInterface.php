<?php

/**
 * Finding and fetching configuration bundles published elsewhere.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use RuntimeException;

/**
 * Discovery by topic and brokered reads of a published bundle or package.
 *
 * Every method is described on the implementation of FederatedConfigServiceInterface.
 */
interface ConfigDiscoveryInterface {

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
	public function discover(string $topic, ?string $credentialId = null, ?string $appId = null, ?string $actingUserId = null): array;

	/**
	 * Discover published bundles and say how the search went.
	 *
	 * Like discover(), with a free-text term searched together with the topic,
	 * and the outcome instead of an empty list on failure: `ok`, `rate_limited`
	 * (GitHub answered 403 or 429) or `unreachable` (any other failure). A read
	 * the broker refuses is retried anonymously; `brokerUsed` says which one
	 * GitHub answered.
	 *
	 * @param string              $topic        The discovery topic to search for.
	 * @param string              $term         A free-text term searched together with the topic; '' for none.
	 * @param string|null         $credentialId Optional broker credential for an authenticated search.
	 * @param BrokerIdentity|null $identity     The app and acting user the broker call is made for; OpenRegister when null.
	 *
	 * @return array{outcome: string, cards: array<int, array<string, mixed>>, brokerUsed: bool, rateLimited: bool, status: int}
	 *
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
	 */
	public function discoverOutcome(string $topic, string $term = '', ?string $credentialId = null, ?BrokerIdentity $identity = null): array;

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
	 * @throws RuntimeException When the file cannot be fetched or decoded.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function fetchBundle(string $repo, string $path, ?string $credentialId = null, ?string $appId = null, ?string $actingUserId = null): array;
}//end interface
