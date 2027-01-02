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
use OCA\OpenRegister\Files\Service\ProvidedText;
use OCA\OpenRegister\Files\Service\ProvidedTextRequest;

/**
 * Reads the body of `PUT /api/files/{fileId}/text`: `{text, words?, entityTypes?}`.
 *
 * The text a caller already extracted (an OCR engine, a consuming app) is stored
 * as the file's content, and its word boxes let the image seam place a finding
 * on a scan or a photo.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */
final class ProvidedTextBody {

	/**
	 * The longest text accepted, in bytes.
	 */
	public const MAX_TEXT_BYTES = 10485760;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $policyContext The redaction policy context the request carries.
	 */
	public function __construct(
		private readonly array $policyContext=[],
	) {
	}//end __construct()

	/**
	 * Build the request from the body, or refuse it.
	 *
	 * @param int                  $fileId The file the text belongs to.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return ProvidedTextRequest The request.
	 *
	 * @throws InvalidArgumentException When the body is not valid; the message names the field. The words'
	 *                                  boxes are checked by the extraction service, before anything is stored.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function toRequest(int $fileId, array $params): ProvidedTextRequest {
		$text  = $this->requiredText(value: ($params['text'] ?? null));
		$words = $this->words(value: ($params['words'] ?? null));

		return new ProvidedTextRequest(
			fileId: $fileId,
			provided: new ProvidedText(text: $text, words: $words),
			entityTypes: $this->entityTypes(value: ($params['entityTypes'] ?? null)),
			policyContext: $this->policyContext
		);
	}//end toRequest()

	/**
	 * The submitted text, when it is a non-empty string within the size limit.
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return string The text.
	 *
	 * @throws InvalidArgumentException When it is missing, empty or too long.
	 */
	private function requiredText(mixed $value): string {
		if (is_string($value) === false || trim($value) === '') {
			throw new InvalidArgumentException('text is required and must be a non-empty string.');
		}

		if (strlen($value) > self::MAX_TEXT_BYTES) {
			throw new InvalidArgumentException(sprintf('text may hold at most %d bytes.', self::MAX_TEXT_BYTES));
		}

		return $value;
	}//end requiredText()

	/**
	 * The submitted word boxes: null when absent, else the list as given.
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return array<mixed>|null The words.
	 *
	 * @throws InvalidArgumentException When it is not a list.
	 */
	private function words(mixed $value): ?array {
		if ($value !== null && is_array($value) === false) {
			throw new InvalidArgumentException('words must be a list of {text, page, box}.');
		}

		return $value;
	}//end words()

	/**
	 * The entity types to detect: null for all, else a list of names.
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return array<int, string>|null The types.
	 *
	 * @throws InvalidArgumentException When it is not a list of strings.
	 */
	private function entityTypes(mixed $value): ?array {
		if ($value === null) {
			return null;
		}

		if (is_array($value) === false || self::allTypeNames(values: $value) === false) {
			throw new InvalidArgumentException('entityTypes must be a list of entity type names.');
		}

		return array_values($value);
	}//end entityTypes()

	/**
	 * Whether every value is a non-empty string.
	 *
	 * @param array<mixed> $values The submitted values.
	 *
	 * @return bool
	 */
	private static function allTypeNames(array $values): bool {
		foreach ($values as $type) {
			if (is_string($type) === false || $type === '') {
				return false;
			}
		}

		return true;
	}//end allTypeNames()
}//end class
