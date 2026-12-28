<?php

/**
 * The sentences refusals are thrown with, values spliced in, that ErrorMessageTranslationMiddleware translates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\SchemaImportException;

/**
 * Refusals thrown with values spliced into a fixed sentence, read from error-message-templates.json.
 *
 * A template an exception class also throws with is not copied into the file: all() takes it from that
 * class's constant, so the thrown sentence and its template cannot drift apart.
 *
 * Each template is a catalogue key whose `%s` stand where the values were concatenated in, in order; a
 * message that matches one is translated with the values it carried. A sentence built with `%d` is listed
 * with `%s`, which matches the digits. The first template a message matches wins, so the order is kept.
 *
 * The `located` templates are the schema authorization validator's refusals: each unquoted `%s` but a
 * trailing list carries a location (`action 'read' in property 'title'`), which is translated too, so the
 * sentence reads in one language. A quoted `'%s'` is a name (action, property, role, operator) and stays
 * as written. The file is read once per process.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */
final class ErrorMessageTemplates {

	/**
	 * The decoded file, null until first read.
	 *
	 * @var array{templates: list<string>, located: list<string>}|null
	 */
	private static ?array $catalogue = null;

	/**
	 * Every template, in matching order: the plain ones, the schema-import ones, the object-state ones, then the located ones.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	public static function all(): array {
		return [
			...self::catalogue()['templates'],
			SchemaImportException::UNKNOWN_REFERENCE_TEMPLATE,
			SchemaImportException::UNDETECTABLE_DIALECT_TEMPLATE,
			ObjectStateWriteException::ARCHIVED_TEMPLATE,
			ObjectStateWriteException::FROZEN_ON_STATE_TEMPLATE,
			ObjectStateWriteException::FROZEN_TEMPLATE,
			...self::catalogue()['located'],
		];
	}//end all()

	/**
	 * The templates whose `%s` carry a location that is translated too.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	public static function located(): array {
		return self::catalogue()['located'];
	}//end located()

	/**
	 * The decoded template file.
	 *
	 * @return array{templates: list<string>, located: list<string>}
	 */
	private static function catalogue(): array {
		if (self::$catalogue === null) {
			self::$catalogue = json_decode((string) file_get_contents(__DIR__ . '/error-message-templates.json'), true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$catalogue;
	}//end catalogue()
}//end class
