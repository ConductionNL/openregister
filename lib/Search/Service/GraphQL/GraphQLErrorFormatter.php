<?php

/**
 * GraphQL Error Formatter
 *
 * Formats GraphQL errors into structured responses with extension codes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

namespace OCA\OpenRegister\Search\Service\GraphQL;

use GraphQL\Error\Error;
use GraphQL\Error\FormattedError;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Formats GraphQL errors into a structured response with extension codes.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.StaticAccess)
 */
class GraphQLErrorFormatter {
	/**
	 * Format a GraphQL error into a structured response.
	 *
	 * @param Error $error The GraphQL error
	 *
	 * @return array<string, mixed> The formatted error
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function format(Error $error): array {
		$formatted = FormattedError::createFromException($error);

		$previous = $error->getPrevious();

		$code = (self::previousCode(previous: $previous) ?? self::extensionCode(error: $error));
		if ($code === null && $previous !== null) {
			$code = 'INTERNAL_ERROR';
		}

		if ($code !== null) {
			$formatted['extensions']['code'] = $code;
		}

		return $formatted;
	}//end format()

	/**
	 * The code a known cause gives: FORBIDDEN for a refused right, VALIDATION_ERROR for a failed validation.
	 *
	 * @param \Throwable|null $previous The error's cause.
	 *
	 * @return string|null
	 */
	private static function previousCode(\Throwable|null $previous): string|null {
		if ($previous instanceof NotAuthorizedException) {
			return 'FORBIDDEN';
		}

		if ($previous instanceof \OCA\OpenRegister\Exception\ValidationException
			|| $previous instanceof \OCA\OpenRegister\Exception\CustomValidationException
		) {
			return 'VALIDATION_ERROR';
		}

		return null;
	}//end previousCode()

	/**
	 * The code the error carries in its own extensions, if any.
	 *
	 * @param Error $error The error.
	 *
	 * @return mixed
	 */
	private static function extensionCode(Error $error): mixed {
		$extensions = $error->getExtensions();
		if ($extensions === null || isset($extensions['code']) === false) {
			return null;
		}

		return $extensions['code'];
	}//end extensionCode()

	/**
	 * Create a field-level forbidden error.
	 *
	 * @param string $field The field name
	 * @param array<string> $path The field path
	 *
	 * @return Error The GraphQL error
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public static function fieldForbidden(string $field, array $path): Error {
		return new Error(
			"Not authorized to read field '$field'",
			null,
			null,
			[],
			$path,
			null,
			['code' => 'FIELD_FORBIDDEN']
		);

	}//end fieldForbidden()

	/**
	 * Create a not-found error, the same one the resolver raises for a missing record.
	 *
	 * @param string $type The object type
	 * @param string $id The object ID
	 *
	 * @return Error The GraphQL error
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public static function notFound(string $type, string $id): Error {
		return new Error(
			"$type with ID '$id' not found",
			null,
			null,
			[],
			null,
			null,
			['code' => 'NOT_FOUND']
		);

	}//end notFound()
}//end class
