<?php

/**
 * OpenRegister ProvidedTextBody.
 *
 * Reads the body of `PUT /api/files/{fileId}/text` into a provided-text request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Files\Service\ProvidedTextRequest;
use OCA\OpenRegister\Service\File\OcrWords;

/**
 * Reads the body of `PUT /api/files/{fileId}/text`: `{text, words?, entityTypes?}`.
 *
 * The text a caller already extracted (an OCR engine, a consuming app) is stored
 * as the file's content, and its word boxes let the image seam place a finding
 * on a scan or a photo.
 *
 * @spec openspec/changes/anonymisation-image-seam/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */
final class ProvidedTextBody {

	/**
	 * The longest text accepted, in bytes.
	 */
	public const MAX_TEXT_BYTES = 10485760;

	/**
	 * Build the request from the body, or refuse it.
	 *
	 * @param int                  $fileId        The file the text belongs to.
	 * @param array<string, mixed> $params        The request parameters.
	 * @param array<string, mixed> $policyContext The redaction policy context.
	 *
	 * @return ProvidedTextRequest The request.
	 *
	 * @throws InvalidArgumentException When the body is not valid; the message names the field.
	 *
	 * @spec openspec/changes/anonymisation-image-seam/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public static function toRequest(int $fileId, array $params, array $policyContext=[]): ProvidedTextRequest {
		$text = ($params['text'] ?? null);
		if (is_string($text) === false || trim($text) === '') {
			throw new InvalidArgumentException('text is required and must be a non-empty string.');
		}

		if (strlen($text) > self::MAX_TEXT_BYTES) {
			throw new InvalidArgumentException(sprintf('text may hold at most %d bytes.', self::MAX_TEXT_BYTES));
		}

		$words = ($params['words'] ?? null);
		if ($words !== null && is_array($words) === false) {
			throw new InvalidArgumentException('words must be a list of {text, page, box}.');
		}

		if ($words !== null) {
			// Validated here so a bad box is a 400 before anything is stored.
			$words = OcrWords::normalise(words: $words);
		}

		return new ProvidedTextRequest(
			fileId: $fileId,
			text: $text,
			entityTypes: self::entityTypes(value: ($params['entityTypes'] ?? null)),
			words: $words,
			policyContext: $policyContext
		);
	}//end toRequest()

	/**
	 * The entity types to detect: null for all, else a list of names.
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return array<int, string>|null The types.
	 *
	 * @throws InvalidArgumentException When it is not a list of strings.
	 */
	private static function entityTypes(mixed $value): ?array {
		if ($value === null) {
			return null;
		}

		if (is_array($value) === false) {
			throw new InvalidArgumentException('entityTypes must be a list of entity type names.');
		}

		$types = [];
		foreach ($value as $type) {
			if (is_string($type) === false || $type === '') {
				throw new InvalidArgumentException('entityTypes must be a list of entity type names.');
			}

			$types[] = $type;
		}

		return $types;
	}//end entityTypes()
}//end class
