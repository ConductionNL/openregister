<?php

/**
 * BaseAttachments: the attachments in one cell of a base read from another product.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Reads an attachment cell into the neutral shape every base reader produces.
 *
 * Each attachment is `{name, size, mime, url, entry}`: the file name shown in
 * the product, its size in bytes (0 when the export does not say), its mime
 * type, the URL the product serves it at (empty when there is none) and the
 * name of the entry in the export archive that holds its bytes (empty when
 * the archive does not hold it). The keys each product uses are passed in.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class BaseAttachments {

	/**
	 * The attachments of a cell.
	 *
	 * @param mixed                 $raw  The cell: a list of file objects, or that list as a JSON string.
	 * @param array<string, string> $keys The product's key per neutral key (name, size, mime, url, entry); a missing key is not read.
	 *
	 * @return list<array{name: string, size: int, mime: string, url: string, entry: string}>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function fromCell(mixed $raw, array $keys): array {
		if (is_string($raw) === true) {
			$raw = json_decode($raw, true);
		}

		if (is_array($raw) === false) {
			return [];
		}

		$files = array_map(static fn (mixed $file): ?array => self::attachmentOf(file: $file, keys: $keys), $raw);

		return array_values(array_filter($files, static fn (?array $attachment): bool => $attachment !== null));
	}//end fromCell()

	/**
	 * One file object as an attachment, or null when it is not one: no name, or neither a url nor an entry.
	 *
	 * @param mixed                 $file The file object.
	 * @param array<string, string> $keys The product's key per neutral key.
	 *
	 * @return array{name: string, size: int, mime: string, url: string, entry: string}|null
	 */
	private static function attachmentOf(mixed $file, array $keys): array|null {
		if (is_array($file) === false) {
			return null;
		}

		$attachment         = self::recordOf(file: $file, keys: $keys);
		$attachment['name'] = self::nameOf(attachment: $attachment);
		if ($attachment['name'] === '' || ($attachment['url'] === '' && $attachment['entry'] === '')) {
			return null;
		}

		return $attachment;
	}//end attachmentOf()

	/**
	 * A file object's fields under the neutral keys; a missing key reads as empty.
	 *
	 * @param array<string, mixed>  $file The file object.
	 * @param array<string, string> $keys The product's key per neutral key.
	 *
	 * @return array{name: string, size: int, mime: string, url: string, entry: string}
	 */
	private static function recordOf(array $file, array $keys): array {
		return [
			'name'  => self::text(file: $file, key: ($keys['name'] ?? '')),
			'size'  => (int) ($file[($keys['size'] ?? '')] ?? 0),
			'mime'  => self::text(file: $file, key: ($keys['mime'] ?? '')),
			'url'   => self::text(file: $file, key: ($keys['url'] ?? '')),
			'entry' => self::text(file: $file, key: ($keys['entry'] ?? '')),
		];
	}//end recordOf()

	/**
	 * The file names of a cell's attachments, which the object keeps as the property's value.
	 *
	 * @param mixed $cell The neutral cell.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function names(mixed $cell): array {
		return array_map(static fn (array $file): string => $file['name'], self::listOf(cell: $cell));
	}//end names()

	/**
	 * The attachments of a neutral cell, or none when it holds something else.
	 *
	 * @param mixed $cell The neutral cell.
	 *
	 * @return list<array{name: string, size: int, mime: string, url: string, entry: string}>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function listOf(mixed $cell): array {
		if (is_array($cell) === false) {
			return [];
		}

		return array_values(
			array_filter(
				$cell,
				static fn (mixed $file): bool => is_array($file) === true && isset($file['name'], $file['url'], $file['entry']) === true
			)
		);
	}//end listOf()

	/**
	 * The attachments of a table: how many and how many bytes the export declares.
	 *
	 * @param BaseTable $table The source table.
	 *
	 * @return array{count: int, bytes: int}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function declaredIn(BaseTable $table): array {
		$declared = ['count' => 0, 'bytes' => 0];
		foreach ($table->columns as $column) {
			if ($column->type !== BaseColumn::TYPE_FILE) {
				continue;
			}

			foreach ($table->rows as $values) {
				foreach (self::listOf(cell: ($values[$column->name] ?? null)) as $file) {
					$declared['count']++;
					$declared['bytes'] += $file['size'];
				}
			}
		}

		return $declared;
	}//end declaredIn()

	/**
	 * The attachment's name, else its archive entry's file name, else its URL's.
	 *
	 * @param array{name: string, size: int, mime: string, url: string, entry: string} $attachment The attachment.
	 *
	 * @return string
	 */
	private static function nameOf(array $attachment): string {
		foreach ([$attachment['name'], basename($attachment['entry']), basename((string) parse_url($attachment['url'], PHP_URL_PATH))] as $name) {
			if ($name !== '') {
				return $name;
			}
		}

		return '';
	}//end nameOf()

	/**
	 * A text member of a file object.
	 *
	 * @param array<string, mixed> $file The file object.
	 * @param string               $key  The member.
	 *
	 * @return string
	 */
	private static function text(array $file, string $key): string {
		$value = ($file[$key] ?? '');
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string) $value);
	}//end text()
}//end class
