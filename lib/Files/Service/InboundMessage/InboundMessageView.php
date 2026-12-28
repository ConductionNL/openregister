<?php

/**
 * An inbound message as the viewer shows it, remote references held unless the reader allowed them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\InboundMessage;

use DateTimeInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use OCP\Files\File;
use OCP\Files\IRootFolder;

/**
 * Reads a collected `.eml` file and answers what the message viewer renders.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
final class InboundMessageView {

	/**
	 * Constructor.
	 *
	 * @param IRootFolder          $rootFolder Where the message file is read from (access is checked by the caller).
	 * @param EmlParser            $parser     The message parser.
	 * @param RemoteReferenceHold  $hold       Cleans the HTML and holds remote references.
	 * @param RemoteContentConsent $consent    The reader's per-message choices.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly EmlParser $parser,
		private readonly RemoteReferenceHold $hold,
		private readonly RemoteContentConsent $consent,
	) {
	}//end __construct()

	/**
	 * The message as the reader sees it.
	 *
	 * @param int    $fileId The `.eml` file; the caller checked the reader may open it.
	 * @param string $uid    The reader.
	 *
	 * @return array<string, mixed>|null The message (subject, from, to, date, html, plainText, remoteHeld, remoteAllowed), or null for no message.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function show(int $fileId, string $uid): ?array {
		$structure = $this->structure(fileId: $fileId);
		if ($structure === null) {
			return null;
		}

		$allowed = $this->consent->isAllowed(uid: $uid, fileId: $fileId);
		return $this->render(structure: $structure, allowed: $allowed);
	}//end show()

	/**
	 * Allow remote references for this message, record it, and answer the message as now shown.
	 *
	 * @param int    $fileId The `.eml` file; the caller checked the reader may open it.
	 * @param string $uid    The reader.
	 *
	 * @return array<string, mixed>|null The message (subject, from, to, date, html, plainText, remoteHeld, remoteAllowed), or null for no message.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function allowRemote(int $fileId, string $uid): ?array {
		$structure = $this->structure(fileId: $fileId);
		if ($structure === null) {
			return null;
		}

		$held = $this->render(structure: $structure, allowed: false)['remoteHeld'];
		$this->consent->allow(uid: $uid, message: new HeldReferences(fileId: $fileId, held: $held));

		return $this->render(structure: $structure, allowed: true);
	}//end allowRemote()

	/**
	 * Parse the file, when it is a readable `.eml`.
	 *
	 * @param int $fileId The file.
	 *
	 * @return EmlStructure|null
	 */
	private function structure(int $fileId): ?EmlStructure {
		$node = $this->rootFolder->getById($fileId)[0] ?? null;
		if ($node instanceof File === false || preg_match('/\.eml$/i', $node->getName()) !== 1) {
			return null;
		}

		return $this->parser->parse(file: $node);
	}//end structure()

	/**
	 * The answer for one structure.
	 *
	 * @param EmlStructure $structure The parsed message.
	 * @param bool         $allowed   Whether remote references stay.
	 *
	 * @return array<string, mixed> The message: subject, from, to, date, html, plainText, remoteHeld, remoteAllowed.
	 */
	private function render(EmlStructure $structure, bool $allowed): array {
		$clean = $this->cleanHtml(structure: $structure, allowed: $allowed);

		return [
			'subject' => $this->header(structure: $structure, name: 'subject'),
			'from' => $this->header(structure: $structure, name: 'from'),
			'to' => $this->header(structure: $structure, name: 'to'),
			'date' => $this->header(structure: $structure, name: 'date'),
			'html' => $clean['html'],
			'plainText' => $structure->body->plainText,
			'remoteHeld' => $clean['held'],
			'remoteAllowed' => $allowed,
		];
	}//end render()

	/**
	 * The message's HTML with remote references held back, and how many were held.
	 *
	 * @param EmlStructure $structure The parsed message.
	 * @param bool         $allowed   Whether remote references stay.
	 *
	 * @return array{html: string|null, held: int} The HTML, null for a message without one, and the count held.
	 */
	private function cleanHtml(EmlStructure $structure, bool $allowed): array {
		if ($structure->body->html === null) {
			return ['html' => null, 'held' => 0];
		}

		$clean = $this->hold->apply(html: $structure->body->html, allowRemote: $allowed);

		return ['html' => $clean['html'], 'held' => $clean['held']];
	}//end cleanHtml()

	/**
	 * One header as a line of text.
	 *
	 * @param EmlStructure $structure The parsed message.
	 * @param string       $name      The header, lower case.
	 *
	 * @return string
	 */
	private function header(EmlStructure $structure, string $name): string {
		$value = $structure->headers[$name] ?? '';
		if (is_array($value) === true) {
			return implode(', ', array_map(static fn ($part): string => self::text(value: $part), $value));
		}

		return self::text(value: $value);
	}//end header()

	/**
	 * A scalar or a date as text; anything else as nothing.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		// The parser hands the Date header over as a date; it reads back as ISO 8601.
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string) $value;
	}//end text()
}//end class
