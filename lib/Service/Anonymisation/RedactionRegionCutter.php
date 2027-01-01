<?php

/**
 * OpenRegister RedactionRegionCutter
 *
 * Cuts the regions between two markers out of a lower-cased file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

/**
 * Marker-delimited regions, shared by the route readers.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
 */
trait RedactionRegionCutter {

	/**
	 * Everything between two markers, every time they occur.
	 *
	 * An opening marker without a closing one runs to the end of the file:
	 * a false positive costs somebody a second look, a false negative
	 * publishes a name.
	 *
	 * @param string                    $haystack The lower-cased file.
	 * @param array{0: string, 1: string} $markers  The opening and the closing marker.
	 *
	 * @return string The concatenated regions, or an empty string.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
	 */
	private function between(string $haystack, array $markers): string {
		[$start, $end] = $markers;
		$out           = '';
		$from          = strpos($haystack, $start);
		while ($from !== false) {
			$to = strpos($haystack, $end, ($from + strlen($start)));
			if ($to === false) {
				return $out . substr($haystack, $from);
			}

			$out .= substr($haystack, $from, (($to - $from) + strlen($end))) . "\n";
			$from = strpos($haystack, $start, ($to + strlen($end)));
		}

		return $out;
	}//end between()

	/**
	 * A region with its XML markup also read as text, so a value split over
	 * several runs (`<w:t>Jan</w:t><w:t> Jansen</w:t>`) is still found.
	 *
	 * @param string $region The lower-cased region.
	 *
	 * @return string The region followed by its text.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
	 */
	private function withText(string $region): string {
		if ($region === '' || str_contains($region, '<') === false) {
			return $region;
		}

		return $region . "\n" . html_entity_decode(strip_tags($region), (ENT_QUOTES | ENT_XML1), 'UTF-8');
	}//end withText()
}//end class
