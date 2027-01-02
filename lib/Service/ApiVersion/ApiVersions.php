<?php

/**
 * ApiVersions: the one Core class behind ApiVersionsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ApiVersion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ApiVersion;

use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionsInterface;
use OCP\IRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionNegotiationInterface;

/**
 * A thin facade over the version catalogue, the negotiator and the capabilities
 * service: each method calls one of them with the same arguments.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ApiVersions implements ApiVersionsInterface {

	/**
	 * Constructor.
	 *
	 * @param ApiVersionCatalogueInterface    $catalogue    The declared versions.
	 * @param ApiVersionNegotiatorInterface   $negotiator   Picks the version a request gets.
	 * @param ApiCapabilitiesServiceInterface $capabilities The published capabilities.
	 */
	public function __construct(
		private readonly ApiVersionCatalogueInterface $catalogue,
		private readonly ApiVersionNegotiatorInterface $negotiator,
		private readonly ApiCapabilitiesServiceInterface $capabilities,
	) {
	}//end __construct()

	/**
	 * Every declared version, served or not.
	 *
	 * @return array<string, ApiVersionInterface> Versions keyed by identifier.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function all(): array {
		return $this->catalogue->all();
	}//end all()

	/**
	 * The version a request gets when it asks for none.
	 *
	 * @return ApiVersionInterface
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function current(): ApiVersionInterface {
		return $this->catalogue->current();
	}//end current()

	/**
	 * The version a request asked for, and the one that answers it.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return ApiVersionNegotiationInterface
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function negotiate(IRequest $request): ApiVersionNegotiationInterface {
		return $this->negotiator->negotiate(request: $request);
	}//end negotiate()

	/**
	 * The capabilities any caller may read, without a session.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function publicCapabilities(): array {
		return $this->capabilities->publicCapabilities();
	}//end publicCapabilities()

	/**
	 * The version identifiers a refusal may offer instead, as the negotiator lists them.
	 *
	 * @return array<int, string> Served identifiers, lowest first.
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	#[\Override]
	public function acceptableIdentifiers(): array {
		return $this->negotiator->acceptableIdentifiers();
	}//end acceptableIdentifiers()

	/**
	 * Why the stored declaration fell back to the built-in contract, per version.
	 *
	 * @return array<string, string> Identifier to reason.
	 */
	#[\Override]
	public function rejections(): array {
		return $this->catalogue->rejections();
	}//end rejections()

	/**
	 * Why a candidate declaration could not be served, without storing it.
	 *
	 * @param array<int, mixed> $declarations The candidate declarations.
	 *
	 * @return array<string, string> The refusals, keyed by the version they concern.
	 */
	#[\Override]
	public function inspect(array $declarations): array {
		return $this->catalogue->inspect(declarations: $declarations);
	}//end inspect()
}//end class
