<?php

/**
 * OpenRegister ReviewDeclarationException
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Decision
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Decision;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclarationRefusalInterface;

/**
 * Raised when an `x-openregister-review` declaration is refused at schema save.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ReviewDeclarationException extends Exception implements DeclarationRefusalInterface {
	/**
	 * Constructor.
	 *
	 * @param array<int, array{code: string, message: string}> $errors The refusals.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(private readonly array $errors) {
		$messages = array_map(
			static fn (array $error): string => (string)($error['message'] ?? ''),
			$errors
		);

		parent::__construct(message: 'Invalid review declaration: '.implode(' ', $messages));
	}//end __construct()

	/**
	 * The individual refusals.
	 *
	 * @return array<int, array{code: string, message: string}> The refusals.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function getErrors(): array {
		return $this->errors;
	}//end getErrors()
}//end class
