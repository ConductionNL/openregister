<?php

/**
 * AnnotationFault: what a schema save found wrong with one annotation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

/**
 * The annotation family, the validator's errors and what they mean for the schema.
 *
 * An empty error list is no fault: the annotation is valid.
 *
 * @spec openspec/specs/annotation-validation-surfacing/spec.md
 */
final readonly class AnnotationFault {

	/**
	 * Constructor.
	 *
	 * @param string                             $family The annotation family.
	 * @param array<int, array{message: string}> $errors The validator's errors.
	 * @param string                             $text   What the fault means for the schema.
	 */
	public function __construct(
		public string $family,
		public array $errors,
		public string $text,
	) {
	}//end __construct()

	/**
	 * Whether the validator found anything.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	public function found(): bool {
		return count($this->errors) > 0;
	}//end found()

	/**
	 * The log line: the text, then every error message.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	public function message(): string {
		return $this->text . ': ' . implode(' ', array_map(static fn (array $err) => $err['message'], $this->errors));
	}//end message()
}//end class
