<?php

/**
 * The parse-time checks of one generated-identifier annotation.
 *
 * Split off {@see GeneratedIdentifierDeclaration}: each check refuses a
 * malformed declaration with a {@see GeneratedIdentifierException} naming the
 * property's path, and holds no state beyond that path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Refuses a generated-identifier annotation that cannot produce unique string identifiers.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */
final class GeneratedIdentifierChecks {

	/**
	 * The keys the annotation may carry.
	 *
	 * Checked rather than ignored, because a misspelled `reset` next to a
	 * working `format` is a counter that never resets and a year of case
	 * numbers that look right until the first of January.
	 *
	 * @var array<int, string>
	 */
	private const KNOWN_KEYS = ['sequence', 'format', 'resetOn', 'reserved', 'kind', 'length', 'alphabet', 'partitionBy'];

	/**
	 * Constructor.
	 *
	 * @param string $path The property's path, named in every refusal.
	 */
	public function __construct(
		public readonly string $path,
	) {

	}//end __construct()

	/**
	 * Refuse the annotation on a property that is not a string.
	 *
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @throws GeneratedIdentifierException When the property is not a string.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function assertStringProperty(array $property): void {
		$type = ($property['type'] ?? null);
		if ($type === 'string') {
			return;
		}

		$label = $type;
		if (is_string($label) === false) {
			$label = (string)json_encode($label);
		}

		$message = sprintf('%s at \'%s\' is declared on a \'%s\' property. A generated identifier is a string.', GeneratedIdentifierDeclaration::ANNOTATION, $this->path, $label);
		throw $this->refusal(message: $message);
	}//end assertStringProperty()

	/**
	 * Refuse an annotation carrying a key it does not know.
	 *
	 * @param array<string, mixed> $raw The annotation block.
	 *
	 * @throws GeneratedIdentifierException When a key is unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function assertNoUnknownKeys(array $raw): void {
		$unknown = array_diff(array_map('strval', array_keys($raw)), self::KNOWN_KEYS);
		if ($unknown === []) {
			return;
		}

		$message = sprintf(
			'%s at \'%s\' carries unknown key(s) \'%s\'. It accepts %s.',
			GeneratedIdentifierDeclaration::ANNOTATION,
			$this->path,
			implode(', ', $unknown),
			implode(', ', self::KNOWN_KEYS)
		);
		throw $this->refusal(message: $message);
	}//end assertNoUnknownKeys()

	/**
	 * A required, non-empty string key of the annotation.
	 *
	 * @param array<string, mixed> $raw The annotation block.
	 * @param string               $key The key.
	 *
	 * @throws GeneratedIdentifierException When the key is missing, empty or not a string.
	 *
	 * @return string The value.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function required(array $raw, string $key): string {
		$value = ($raw[$key] ?? null);
		if (is_string($value) === true && trim($value) !== '') {
			return $value;
		}

		throw $this->refusal(
			message: sprintf('%s.%s at \'%s\' is required and must be a non-empty string.', GeneratedIdentifierDeclaration::ANNOTATION, $key, $this->path)
		);
	}//end required()

	/**
	 * The declared reset period: never (the default) or year.
	 *
	 * @param array<string, mixed> $raw The annotation block.
	 *
	 * @throws GeneratedIdentifierException When the period is neither.
	 *
	 * @return string The reset period.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function resetOn(array $raw): string {
		$resetOn = (string)($raw['resetOn'] ?? GeneratedIdentifierDeclaration::RESET_NEVER);
		if (in_array($resetOn, [GeneratedIdentifierDeclaration::RESET_NEVER, GeneratedIdentifierDeclaration::RESET_YEAR], true) === true) {
			return $resetOn;
		}

		$message = sprintf(
			'%s.resetOn at \'%s\' is \'%s\'. It must be \'%s\' or \'%s\'.',
			GeneratedIdentifierDeclaration::ANNOTATION,
			$this->path,
			$resetOn,
			GeneratedIdentifierDeclaration::RESET_NEVER,
			GeneratedIdentifierDeclaration::RESET_YEAR
		);
		throw $this->refusal(message: $message);
	}//end resetOn()

	/**
	 * Refuse a format that cannot produce a unique value: an unknown placeholder,
	 * no {seq}, or a yearly reset that does not render {year}.
	 *
	 * @param string $format  The declared format.
	 * @param string $resetOn The declared reset period.
	 *
	 * @throws GeneratedIdentifierException When the format is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function assertRenderable(string $format, string $resetOn): void {
		$this->assertKnownPlaceholders(format: $format);
		if (preg_match('/\{seq(?::\d+)?\}/', $format) !== 1) {
			$message = '%s.format at \'%s\' has no {seq} placeholder, so every object would get the same identifier.';
			throw $this->refusal(message: sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $this->path));
		}

		if ($resetOn === GeneratedIdentifierDeclaration::RESET_YEAR && str_contains($format, '{year}') === false) {
			$message = '%s.format at \'%s\' resets each year but does not render {year}, so next year repeats this year\'s identifiers.';
			throw $this->refusal(message: sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $this->path));
		}
	}//end assertRenderable()

	/**
	 * Refuse a placeholder other than {seq}, {seq:n}, {year} and {month}.
	 *
	 * @param string $format The declared format.
	 *
	 * @throws GeneratedIdentifierException When a placeholder is unknown.
	 *
	 * @return void
	 */
	private function assertKnownPlaceholders(string $format): void {
		preg_match_all('/\{([^}]*)\}/', $format, $matches);
		foreach ($matches[1] as $placeholder) {
			if (preg_match('/^(seq(?::\d+)?|year|month)$/D', $placeholder) !== 1) {
				$message = '%s.format at \'%s\' uses unknown placeholder \'{%s}\'. It accepts {seq}, {seq:n}, {year} and {month}.';
				throw $this->refusal(message: sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $this->path, $placeholder));
			}
		}
	}//end assertKnownPlaceholders()

	/**
	 * The refusal of this property's declaration.
	 *
	 * @param string $message Why it is refused.
	 *
	 * @return GeneratedIdentifierException The exception to throw.
	 */
	private function refusal(string $message): GeneratedIdentifierException {
		return new GeneratedIdentifierException($message, path: $this->path);
	}//end refusal()
}//end class
