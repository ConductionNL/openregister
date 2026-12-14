<?php

/**
 * Which object a reply belongs to, decided by the headers and never guessed.
 *
 * 🔑 THE SUBJECT LINE IS NOT A THREAD. A citizen who edits the subject loses
 * the `[ZAAK-…]` tag the inbound job matches on, and the reply lands nowhere.
 * `In-Reply-To` and `References` are what a mail client actually threads on,
 * and they survive an edited subject.
 *
 * 🔴 A WRONG GUESS PUTS ONE CITIZEN'S REPLY ON ANOTHER CITIZEN'S CASE. That is
 * the failure this class is shaped around, and it is why there is no fuzzy
 * match, no prefix match and no subject fallback anywhere in it. A reference
 * either equals a `Message-ID` this instance recorded when it sent or linked a
 * mail, or it resolves nothing.
 *
 * 🔴 A CHAIN THAT POINTS AT TWO OBJECTS RESOLVES NEITHER. `References`
 * accumulates every ancestor, and a person who replies to a mail about case A
 * while quoting a mail about case B hands us both. Picking the first, the
 * last, or the most recent is a coin flip with a disclosure on one side, so
 * the answer is `ambiguous` and a human decides.
 *
 * 🔴 NO USABLE REFERENCE IS ITS OWN ANSWER, NAMED. `unthreaded` is not a
 * failure to be swallowed into "no match": the reply is real, it arrived, and
 * somebody has to see it. An empty answer would leave it in a queue nobody
 * reads, which is how a citizen's reply goes unanswered while the system looks
 * healthy.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * Resolves a reply onto the object its headers point at.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
class ReplyThreadResolver {

	/**
	 * The headers are read in this order.
	 *
	 * `In-Reply-To` names the direct parent and is the strongest claim a mail
	 * client makes. `References` is the whole ancestry, and its LAST entry is
	 * the nearest ancestor, which is why it is walked from the end.
	 *
	 * @var array<int,string>
	 */
	public const HEADER_ORDER = ['In-Reply-To', 'References'];

	/**
	 * The reply belongs to exactly one object.
	 *
	 * @var string
	 */
	public const THREADED = 'threaded';

	/**
	 * Nothing in the headers matches anything this instance recorded.
	 *
	 * @var string
	 */
	public const UNTHREADED = 'unthreaded';

	/**
	 * The headers point at more than one object.
	 *
	 * @var string
	 */
	public const AMBIGUOUS = 'ambiguous';

	/**
	 * How many references are followed before the rest are ignored.
	 *
	 * A `References` chain grows by one per reply and mail clients do not trim
	 * it; a thread forwarded around an office for a year arrives with hundreds.
	 * The nearest ancestors are the ones that matter, and they are at the end.
	 *
	 * @var int
	 */
	public const MAX_REFERENCES = 25;

	/**
	 * Which object this reply threads onto.
	 *
	 * @param array<string,mixed>                          $headers The reply's headers.
	 * @param callable                                     $lookup  `fn(string $messageId): ?array` — the recorded link, or null.
	 *                                                              A link names `objectUuid`, or `objectUuids` when one
	 *                                                              message is linked to several objects.
	 *
	 * @return array{state:string,objectUuid:string,matchedOn:string,messageId:string,candidates:array<int,string>}
	 *         What it threads onto, which header decided it, and which objects were in play when nothing could.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function resolve(array $headers, callable $lookup): array {
		$found = $this->collectHits(headers: $headers, lookup: $lookup);

		if (count($found['objects']) > 1) {
			// Two objects in one chain. Picking either is a coin flip with a
			// disclosure on one side: the reply would be filed on a case its
			// author has nothing to do with, and read by that case's handler.
			return $this->unthreadable(state: self::AMBIGUOUS, candidates: array_keys($found['objects']));
		}

		if ($found['firstMatch'] !== null) {
			return $this->threaded(hit: $found['firstMatch']);
		}

		// Named, never empty: the reply is real and somebody has to see it.
		return $this->unthreadable(state: self::UNTHREADED, candidates: []);
	}//end resolve()

	/**
	 * Fold the headers' hits in header order, stopping as soon as the answer is decided.
	 *
	 * @param array<string,mixed> $headers The reply's headers.
	 * @param callable            $lookup  `fn(string $messageId): ?array`.
	 *
	 * @return array{objects: array<string, true>, firstMatch: ?array{objectUuid:string,matchedOn:string,messageId:string}}
	 *         Every object hit so far, and the earliest hit.
	 */
	private function collectHits(array $headers, callable $lookup): array {
		$found = ['objects' => [], 'firstMatch' => null];

		foreach ($this->hitsByHeader(headers: $headers, lookup: $lookup) as $header => $hits) {
			$found = self::withHits(found: $found, hits: $hits);
			if (self::decided(found: $found, header: (string)$header) === true) {
				break;
			}
		}

		return $found;
	}//end collectHits()

	/**
	 * The hits so far, with one header's hits added.
	 *
	 * @param array<string, mixed>      $found The hits so far: `objects` and `firstMatch`, as collectHits() returns them.
	 * @param array<int, array<string, string>> $hits  One header's hits: objectUuid, matchedOn, messageId.
	 *
	 * @return array{objects: array<string, true>, firstMatch: ?array{objectUuid:string,matchedOn:string,messageId:string}}
	 */
	private static function withHits(array $found, array $hits): array {
		foreach ($hits as $hit) {
			$found['objects'][$hit['objectUuid']] = true;
			$found['firstMatch'] ??= $hit;
		}

		return $found;
	}//end withHits()

	/**
	 * Whether the hits so far decide the answer, so later headers need not be read.
	 *
	 * `In-Reply-To` is the direct parent, so a single unambiguous hit
	 * there is the answer and `References` is not consulted. Walking
	 * on would only add ancestors that can disagree with it. More than
	 * one object is ambiguous whatever follows.
	 *
	 * @param array<string, mixed> $found  The hits so far: `objects` and `firstMatch`, as collectHits() returns them.
	 * @param string               $header The header just read.
	 *
	 * @return bool
	 */
	private static function decided(array $found, string $header): bool {
		if (count($found['objects']) > 1) {
			return true;
		}

		return count($found['objects']) === 1 && $found['firstMatch'] !== null && $found['firstMatch']['matchedOn'] === $header;
	}//end decided()

	/**
	 * The answer for a reply that threads onto no object.
	 *
	 * @param string            $state      AMBIGUOUS or UNTHREADED.
	 * @param array<int,string> $candidates The objects in play (empty when none was found).
	 *
	 * @return array{state:string,objectUuid:string,matchedOn:string,messageId:string,candidates:array<int,string>}
	 */
	private function unthreadable(string $state, array $candidates): array {
		return [
			'state' => $state,
			'objectUuid' => '',
			'matchedOn' => '',
			'messageId' => '',
			'candidates' => $candidates,
		];
	}//end unthreadable()

	/**
	 * Walk each header's references in HEADER_ORDER, listing the objects they point at.
	 *
	 * Lazy: a header is only looked up when the caller asks for it, so a
	 * decisive `In-Reply-To` never costs a `References` lookup. The caller
	 * folds the hits of BOTH headers: `References` adds to what `In-Reply-To`
	 * already found, and the earliest hit keeps its place.
	 *
	 * @param array<string,mixed> $headers The reply's headers.
	 * @param callable            $lookup  `fn(string $messageId): ?array`.
	 *
	 * @return \Generator<string,array<int,array{objectUuid:string,matchedOn:string,messageId:string}>> The hits per header, in header order.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	private function hitsByHeader(array $headers, callable $lookup): \Generator {
		foreach (self::HEADER_ORDER as $header) {
			$hits = [];
			foreach ($this->referencesIn(headers: $headers, header: $header) as $messageId) {
				$link = $lookup($messageId);
				if (is_array($link) === false) {
					continue;
				}

				foreach ($this->objectUuidsOf(link: $link) as $objectUuid) {
					$hits[] = ['objectUuid' => $objectUuid, 'matchedOn' => $header, 'messageId' => $messageId];
				}
			}

			yield $header => $hits;
		}
	}//end hitsByHeader()

	/**
	 * The objects a recorded link names.
	 *
	 * @param array<string,mixed> $link The link.
	 *
	 * @return array<int,string> The uuids, blanks dropped.
	 */
	private function objectUuidsOf(array $link): array {
		$named = (array)($link['objectUuids'] ?? [($link['objectUuid'] ?? '')]);

		return array_filter(array_map(static fn ($uuid): string => trim((string)$uuid), $named), static fn (string $uuid): bool => $uuid !== '');
	}//end objectUuidsOf()

	/**
	 * The threaded answer for a match.
	 *
	 * @param array<string,string> $hit The match: objectUuid, matchedOn, messageId.
	 *
	 * @return array{state:string,objectUuid:string,matchedOn:string,messageId:string,candidates:array<int,string>} The answer.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	private function threaded(array $hit): array {
		return [
			'state' => self::THREADED,
			'objectUuid' => $hit['objectUuid'],
			'matchedOn' => $hit['matchedOn'],
			'messageId' => $hit['messageId'],
			'candidates' => [],
		];
	}//end threaded()

	/**
	 * The message ids one header carries, nearest ancestor first.
	 *
	 * @param array<string,mixed> $headers The headers.
	 * @param string              $header  Which one to read.
	 *
	 * @return array<int,string> The ids, normalised.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function referencesIn(array $headers, string $header): array {
		$raw = self::headerValue(headers: $headers, header: $header);

		if (trim($raw) === '') {
			return [];
		}

		if (preg_match_all('/<[^<>\s]+>/', $raw, $matches) < 1) {
			return [];
		}

		// Reversed: the LAST entry of References is the nearest ancestor, and
		// the nearest ancestor is the one a reply is actually about.
		$ids = array_reverse(array_values(array_unique($matches[0])));

		return array_slice($ids, 0, self::MAX_REFERENCES);
	}//end referencesIn()

	/**
	 * The text of one header, the first that matches, with a list joined by spaces.
	 *
	 * Header names are case-insensitive per RFC 5322, and a client
	 * that writes `in-reply-to` is not malformed. Matching case
	 * sensitively would drop the thread for that client alone, which
	 * is the kind of bug nobody reproduces.
	 *
	 * @param array<string,mixed> $headers The headers.
	 * @param string              $header  Which one to read.
	 *
	 * @return string The value; empty when the header is absent.
	 */
	private static function headerValue(array $headers, string $header): string {
		foreach ($headers as $name => $value) {
			if (strcasecmp((string)$name, $header) === 0) {
				if (is_array($value) === true) {
					return implode(' ', $value);
				}

				return (string)$value;
			}
		}

		return '';
	}//end headerValue()

	/**
	 * Whether this outcome may be filed automatically.
	 *
	 * Only one of the three may. The other two are a person's decision, and a
	 * caller that treated them as "nothing to do" would leave real replies in
	 * a queue nobody reads.
	 *
	 * @param string $state The resolved state.
	 *
	 * @return bool True when the reply may be attached without a human.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function mayFileAutomatically(string $state): bool {
		return ($state === self::THREADED);
	}//end mayFileAutomatically()
}//end class
