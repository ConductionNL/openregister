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

use EasyRdf\Graph;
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
	 * @param Schema $schema The schema.
	 * @param string $uuid   The slice's uuid.
	 * @param string $format `turtle` or `jsonld`.
	 *
	 * @return string|null The body; null also when the slice must be rewritten and does not parse.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function bodyOf(Schema $schema, string $uuid, string $format): ?string {
		$slice = self::sliceOf(schema: $schema, uuid: $uuid);
		if ($slice === null) {
			return null;
		}

		if ($slice['format'] === $format) {
			return $slice['body'];
		}

		// A stored slice that does not parse has no other form to offer.
		$graph = new Graph();
		try {
			$graph->parse(data: $slice['body'], format: $slice['format']);
		} catch (Throwable) {
			return null;
		}

		return (string) $graph->serialise(format: $format);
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
			if (is_array($slice) === false || ($slice['uuid'] ?? null) !== $uuid || is_string($slice['body'] ?? null) === false) {
				continue;
			}

			$format = ($slice['format'] ?? 'turtle');
			if ($format !== 'jsonld') {
				$format = 'turtle';
			}

			return ['body' => $slice['body'], 'format' => $format];
		}

		return null;
	}//end sliceOf()
}//end class
