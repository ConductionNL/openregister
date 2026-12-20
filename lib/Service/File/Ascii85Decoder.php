<?php

/**
 * Decodes PDF's ASCII85Decode filter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * ASCII85 decoding, as PDF's ASCII85Decode filter writes it (an image stream before DCTDecode).
 *
 * Pure: holds no state and has no collaborators.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
 */
final class Ascii85Decoder {

	/**
	 * Decode ASCII85 (PDF's ASCII85Decode filter).
	 *
	 * Whitespace is ignored, `<~` and `~>` are optional, `z` stands for four
	 * zero bytes, and a final partial group of n characters gives n - 1 bytes.
	 *
	 * @param string $data The encoded stream.
	 *
	 * @return string|null The bytes, or null when the data is not ASCII85.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	public function decode(string $data): ?string {
		$data   = $this->ascii85Body(data: $data);
		$out    = '';
		$group  = [];
		$length = strlen($data);
		for ($i = 0; $i < $length; $i++) {
			$bytes = $this->ascii85Step(char: $data[$i], group: $group);
			if ($bytes === null) {
				return null;
			}

			$out .= $bytes;
		}

		return $this->ascii85Tail(out: $out, group: $group);
	}//end decode()

	/**
	 * The ASCII85 data without whitespace, the optional `<~` and everything from the first `~>` on.
	 *
	 * @param string $data The encoded stream.
	 *
	 * @return string The digits.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private function ascii85Body(string $data): string {
		$data = (string)preg_replace(['/\s+/', '/^<~/'], '', $data);

		return explode('~>', $data, 2)[0];
	}//end ascii85Body()

	/**
	 * Read one ASCII85 character into the open group.
	 *
	 * @param string    $char  The character.
	 * @param list<int> $group The digits of the open group; a full group is decoded and emptied.
	 *
	 * @return string|null The bytes it completes (often none), or null when it is not ASCII85.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private function ascii85Step(string $char, array &$group): ?string {
		if ($char === 'z' && $group === []) {
			return "\0\0\0\0";
		}

		$digit = $this->ascii85Digit(char: $char);
		if ($digit === null) {
			return null;
		}

		$group[] = $digit;
		return $this->ascii85Flush(group: $group);
	}//end ascii85Step()

	/**
	 * The base-85 digit of one character, or null when it is not an ASCII85 digit.
	 *
	 * @param string $char The character.
	 *
	 * @return int|null The digit, 0 to 84.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private function ascii85Digit(string $char): ?int {
		$digit = (ord($char) - 33);
		if ($digit < 0 || $digit > 84) {
			return null;
		}

		return $digit;
	}//end ascii85Digit()

	/**
	 * Decode the open group once it holds five digits, and empty it.
	 *
	 * @param list<int> $group The digits of the open group.
	 *
	 * @return string The four bytes of a full group, or '' while it is still open.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private function ascii85Flush(array &$group): string {
		if (count($group) < 5) {
			return '';
		}

		$bytes = $this->ascii85Group(digits: $group, bytes: 4);
		$group = [];
		return $bytes;
	}//end ascii85Flush()

	/**
	 * The decoded bytes with a final partial group of n characters added as n - 1 bytes.
	 *
	 * @param string    $out   The bytes decoded so far.
	 * @param list<int> $group The digits of the final partial group, if any.
	 *
	 * @return string|null The bytes, or null when the final group is a single character.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private function ascii85Tail(string $out, array $group): ?string {
		if (count($group) === 1) {
			return null;
		}

		if ($group === []) {
			return $out;
		}

		return $out . $this->ascii85Group(digits: array_pad($group, 5, 84), bytes: (count($group) - 1));
	}//end ascii85Tail()

	/**
	 * The first bytes of one five-digit ASCII85 group.
	 *
	 * @param list<int> $digits Five base-85 digits.
	 * @param int       $bytes  How many of the four bytes to keep.
	 *
	 * @return string The bytes.
	 */
	private function ascii85Group(array $digits, int $bytes): string {
		$value = 0;
		foreach ($digits as $digit) {
			$value = ($value * 85 + $digit);
		}

		return substr(pack('N', ($value & 0xFFFFFFFF)), 0, $bytes);
	}//end ascii85Group()
}//end class
