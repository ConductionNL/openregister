<?php

/**
 * PartyEntries: the stored address and indicator lists of a party, normalised.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

/**
 * Reads a party's stored address and indicator lists into their normalised shapes.
 *
 * A bare string reads as a correspondence address or as an indicator key, so a register that has
 * always held one e-mail per party keeps working; an indicator naming no effect, or an unknown one,
 * reads as the weakest effect (`warn`).
 *
 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
 */
final class PartyEntries {

	/**
	 * The indicator effects this version knows, weakest first.
	 *
	 * @var list<string>
	 */
	public const EFFECTS = ['warn', 'refuse-publication', 'refuse-send'];

	/**
	 * The stored addresses, each normalised to `{kind, type, value, label}`; malformed entries are dropped.
	 *
	 * @param mixed $raw The stored addresses value.
	 *
	 * @return array<int, array{kind: string, type: string, value: string, label: string|null}> The addresses.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function addresses(mixed $raw): array {
		return $this->each(raw: $raw, normalise: $this->normaliseAddress(...));
	}//end addresses()

	/**
	 * The stored indicators, each normalised to `{key, label, effect, note}`; malformed entries are dropped.
	 *
	 * @param mixed $raw The stored indicators value.
	 *
	 * @return array<int, array{key: string, label: string, effect: string, note: string|null}> The indicators.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function indicators(mixed $raw): array {
		return $this->each(raw: $raw, normalise: $this->normaliseIndicator(...));
	}//end indicators()

	/**
	 * Normalise every entry of a stored list, dropping the malformed ones; a
	 * value that is not a list holds none.
	 *
	 * @param mixed $raw The stored value.
	 * @param callable(mixed): (array<string, mixed>|null) $normalise The entry normaliser.
	 *
	 * @return array<int, array<string, mixed>> The normalised entries.
	 */
	private function each(mixed $raw, callable $normalise): array {
		if (is_array($raw) === false) {
			return [];
		}

		$entries = [];
		foreach ($raw as $entry) {
			$normalised = $normalise($entry);
			if ($normalised !== null) {
				$entries[] = $normalised;
			}
		}

		return $entries;
	}//end each()

	/**
	 * One address entry, normalised, or null when it carries no value.
	 *
	 * @param mixed $entry A string or an array.
	 *
	 * @return array{kind: string, type: string, value: string, label: string|null}|null The address.
	 */
	private function normaliseAddress(mixed $entry): ?array {
		if (is_string($entry) === true) {
			$entry = ['value' => $entry];
		}

		if (is_array($entry) === false) {
			return null;
		}

		$value = $this->text(value: ($entry['value'] ?? ($entry['email'] ?? ($entry['address'] ?? null))));
		if ($value === null) {
			return null;
		}

		return $this->addressOf(entry: $entry, value: $value);
	}//end normaliseAddress()

	/**
	 * An address entry with its value, its kind and type defaulted.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param string               $value Its value.
	 *
	 * @return array{kind: string, type: string, value: string, label: string|null} The address.
	 */
	private function addressOf(array $entry, string $value): array {
		return [
			'kind' => ($this->text(value: ($entry['kind'] ?? null)) ?? 'correspondence'),
			'type' => ($this->text(value: ($entry['type'] ?? null)) ?? 'email'),
			'value' => $value,
			'label' => $this->text(value: ($entry['label'] ?? null)),
		];
	}//end addressOf()

	/**
	 * One indicator entry, normalised, or null when it names nothing.
	 *
	 * @param mixed $entry A string or an array.
	 *
	 * @return array{key: string, label: string, effect: string, note: string|null}|null The indicator.
	 */
	private function normaliseIndicator(mixed $entry): ?array {
		if (is_string($entry) === true) {
			$entry = ['key' => $entry];
		}

		if (is_array($entry) === false) {
			return null;
		}

		$key = $this->text(value: ($entry['key'] ?? null));
		if ($key === null) {
			return null;
		}

		return $this->indicatorOf(entry: $entry, key: $key);
	}//end normaliseIndicator()

	/**
	 * An indicator entry with its key, its label defaulted to the key.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param string               $key   Its key.
	 *
	 * @return array{key: string, label: string, effect: string, note: string|null} The indicator.
	 */
	private function indicatorOf(array $entry, string $key): array {
		return [
			'key' => $key,
			'label' => ($this->text(value: ($entry['label'] ?? null)) ?? $key),
			'effect' => $this->effectOf(entry: $entry),
			'note' => $this->text(value: ($entry['note'] ?? null)),
		];
	}//end indicatorOf()

	/**
	 * An indicator's declared effect; one naming none, or one this version
	 * does not know, warns.
	 *
	 * @param array<mixed> $entry The stored indicator.
	 *
	 * @return string The effect.
	 */
	private function effectOf(array $entry): string {
		$effect = ($this->text(value: ($entry['effect'] ?? null)) ?? 'warn');
		if (in_array($effect, self::EFFECTS, true) === false) {
			return 'warn';
		}

		return $effect;
	}//end effectOf()

	/**
	 * An address value reduced to what a comparison should care about.
	 *
	 * @param string $value The raw value.
	 *
	 * @return string The normalised value.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function value(string $value): string {
		return mb_strtolower(trim($value));
	}//end value()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The text.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function text(mixed $value): ?string {
		if (is_scalar($value) === false) {
			return null;
		}

		$text = trim((string)$value);
		if ($text === '') {
			return null;
		}

		return $text;
	}//end text()
}//end class
