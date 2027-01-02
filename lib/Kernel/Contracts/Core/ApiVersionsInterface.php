<?php

/**
 * Core port: the API versions this instance serves, and which one a request gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionNegotiationInterface;
use OCP\IRequest;

/**
 * What a caller outside Core asks of API versioning (core.md section 3.2).
 *
 * Implemented by Service/ApiVersion/ApiVersions, which delegates to the version
 * catalogue, the negotiator and the capabilities service.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ApiVersionsInterface {

	/**
	 * The response header that names the version which answered (ApiVersionNegotiatorInterface's own literal).
	 *
	 * @var string
	 */
	public const RESPONSE_HEADER = 'API-Version';

	/**
	 * Configuration key holding the administered version declaration, a JSON list.
	 *
	 * @var string
	 */
	public const DECLARATION_CONFIG_KEY = 'api_versions';

	/**
	 * Every declared version, served or not.
	 *
	 * @return array<string, ApiVersionInterface> Versions keyed by identifier.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function all(): array;

	/**
	 * The version a request gets when it asks for none.
	 *
	 * @return ApiVersionInterface
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function current(): ApiVersionInterface;

	/**
	 * The version a request asked for, and the one that answers it.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return ApiVersionNegotiationInterface
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function negotiate(IRequest $request): ApiVersionNegotiationInterface;

	/**
	 * The capabilities any caller may read, without a session.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function publicCapabilities(): array;

	/**
	 * The version identifiers a refusal may offer instead.
	 *
	 * @return array<int, string> Served identifiers, lowest first.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public function acceptableIdentifiers(): array;

	/**
	 * Why the stored declaration fell back to the built-in contract, per version.
	 *
	 * @return array<string, string> Identifier to reason.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-two-contract-versions-are-served-at-once-with-a-declared-lifecycle-req-avs-005
	 */
	public function rejections(): array;

	/**
	 * Why a candidate declaration could not be served, without storing it.
	 *
	 * @param array<int, mixed> $declarations The candidate declarations.
	 *
	 * @return array<string, string> The refusals, keyed by the version they concern.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md#requirement-two-contract-versions-are-served-at-once-with-a-declared-lifecycle-req-avs-005
	 */
	public function inspect(array $declarations): array;
}//end interface
