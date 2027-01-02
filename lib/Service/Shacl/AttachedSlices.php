<?php

/**
 * OpenRegister Attached Slices
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Db\Schema;
use Throwable;

/**
 * Reads one slice attached to a schema (`configuration.shacl.shapes[]`) in
 * the format a caller asks for: as stored, or parsed and rewritten.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class AttachedSlices {
	/**
	 * The body of the attached slice with this uuid in the requested format, or null when there is none.
	 *
	 * @param Schema       $schema  The schema.
	 * @param SliceRequest $request The slice's uuid and the format asked for.
	 *
	 * @return string|null The body; null also when the slice must be rewritten and does not parse.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function bodyOf(Schema $schema, SliceRequest $request): ?string {
		$slice = self::sliceOf(schema: $schema, uuid: $request->uuid);
		if ($slice === null) {
			return null;
		}

		if ($slice['format'] === $request->format) {
			return $slice['body'];
		}

		// A stored slice that does not parse has no other form to offer.
		try {
			$graph = (new SliceGraph())->of(body: $slice['body'], format: $slice['format']);
		} catch (Throwable) {
			return null;
		}

		return (string) $graph->serialise(format: $request->format);
	}//end bodyOf()

	/**
	 * The attached slice with this uuid and a body, or null.
	 *
	 * @param Schema $schema The schema.
	 * @param string $uuid   The slice's uuid.
	 *
	 * @return array{body: string, format: string}|null The slice.
	 */
	private static function sliceOf(Schema $schema, string $uuid): ?array {
		$shapes = (($schema->getConfiguration() ?? [])['shacl']['shapes'] ?? []);
		if (is_array($shapes) === false) {
			return null;
		}

		foreach ($shapes as $slice) {
			if (self::isSliceWithBody(slice: $slice, uuid: $uuid) === true) {
				return ['body' => $slice['body'], 'format' => self::formatOf(slice: $slice)];
			}
		}

		return null;
	}//end sliceOf()

	/**
	 * Whether a stored entry is the slice with this uuid and has a body.
	 *
	 * @param mixed  $slice The stored entry.
	 * @param string $uuid  The slice's uuid.
	 *
	 * @return bool True for a match with a string body.
	 *
	 * @psalm-assert-if-true array{body: string} $slice
	 */
	private static function isSliceWithBody(mixed $slice, string $uuid): bool {
		return is_array($slice) === true && ($slice['uuid'] ?? null) === $uuid && is_string($slice['body'] ?? null) === true;
	}//end isSliceWithBody()

	/**
	 * A stored slice's format: JSON-LD when it says so, else Turtle.
	 *
	 * @param array<string, mixed> $slice The stored slice.
	 *
	 * @return string `jsonld` or `turtle`.
	 */
	private static function formatOf(array $slice): string {
		if (($slice['format'] ?? null) === 'jsonld') {
			return 'jsonld';
		}

		return 'turtle';
	}//end formatOf()
}//end class
