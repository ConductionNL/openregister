<?php

/**
 * ShaclConfigurationException: a refused `configuration.shacl` block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclarationRefusalInterface;

/**
 * Why a schema's `shacl` block was refused: a code (`shacl_config_invalid`,
 * `shapes_too_large`, `shapes_parse_failed`) and its detail.
 *
 * It fails the whole schema save rather than dropping the key, so a
 * hand-edited export never stores a block that looks valid and is not
 * (ConfigurationValidator re-throws it). The controller answers it as 422
 * with the error in `errors[0]`.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclConfigurationException extends InvalidArgumentException implements DeclarationRefusalInterface
{

	/**
	 * The refusal's detail, such as the `key`.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $detail;

	/**
	 * Constructor.
	 *
	 * @param string               $errorCode The refusal's code.
	 * @param array<string, mixed> $why       `message`, what is wrong for a person, and optionally `detail`.
	 */
	public function __construct(
		private readonly string $errorCode,
		array $why,
	) {
		parent::__construct(message: (string) ($why['message'] ?? $errorCode));
		$this->detail = ($why['detail'] ?? []);
	}//end __construct()

	/**
	 * The refusal's code.
	 *
	 * @return string `shacl_config_invalid`, `shapes_too_large` or `shapes_parse_failed`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function getErrorCode(): string {
		return $this->errorCode;
	}//end getErrorCode()

	/**
	 * The refusal's detail.
	 *
	 * @return array<string, mixed> Such as `key` for `shacl_config_invalid`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function getDetail(): array {
		return $this->detail;
	}//end getDetail()

	/**
	 * The one fault, as the 422 answer lists it.
	 *
	 * @return array<int, array{code: string, message: string, detail: array<string, mixed>}>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function getErrors(): array {
		return [['code' => $this->errorCode, 'message' => $this->getMessage(), 'detail' => $this->detail]];
	}//end getErrors()
}//end class
