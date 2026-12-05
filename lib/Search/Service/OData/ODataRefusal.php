<?php

/**
 * ODataRefusal — why an OData request is not answered, with its HTTP status.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeRefusalInterface;
use RuntimeException;

/**
 * A refused OData request.
 *
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataRefusal extends RuntimeException {
	/**
	 * Constructor.
	 *
	 * @param string               $message The reason.
	 * @param int                  $status  The HTTP status.
	 * @param array<string, mixed> $body    The response body.
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(string $message, public readonly int $status, public readonly array $body) {
		parent::__construct(message: $message);
	}//end __construct()

	/**
	 * A malformed or unsupported option: 400, in the OData error format.
	 *
	 * @param string $message The reason, naming the option.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public static function badRequest(string $message): self {
		return new self(message: $message, status: 400, body: ['error' => ['code' => 'BadRequest', 'message' => $message]]);
	}//end badRequest()

	/**
	 * An unknown or unreadable entity set: 404, the same answer for both, as the REST list gives.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public static function notFound(): self {
		return new self(message: 'Not Found', status: 404, body: ['error' => ['code' => 'NotFound', 'message' => 'Not Found']]);
	}//end notFound()

	/**
	 * A read refused for want of a purpose, answered as the REST list answers it.
	 *
	 * @param ReadPurposeRefusalInterface $refusal The refusal.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public static function purpose(ReadPurposeRefusalInterface $refusal): self {
		return new self(message: 'purpose refused', status: $refusal->getStatusCode(), body: $refusal->toResponseBody());
	}//end purpose()
}//end class
