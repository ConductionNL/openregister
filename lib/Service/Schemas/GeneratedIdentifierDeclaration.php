<?php

/**
 * GeneratedIdentifierDeclaration: one reading of `x-openregister-generated`.
 *
 * The declaration is parsed once, here, and the same object answers every
 * question about it afterwards: which counter to draw from, which period keys
 * that counter, how a value renders, and what sequence number a value already
 * in hand was rendered from. Keeping all four together is the point. A format
 * that renders one way and parses another is an import that silently collides
 * with the next create, and it is invisible until two objects carry the same
 * number.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use DateTimeInterface;
use LogicException;

/**
 * A parsed, validated `x-openregister-generated` block.
 */
final class GeneratedIdentifierDeclaration implements GeneratedIdentifierDeclarationInterface {

	/**
	 * The annotation key a property carries.
	 *
	 * @var string
	 */
	public const ANNOTATION = 'x-openregister-generated';

	/**
	 * The counter is never reset; one running number for all time.
	 *
	 * @var string
	 */
	public const RESET_NEVER = 'never';

	/**
	 * The counter restarts each calendar year.
	 *
	 * @var string
	 */
	public const RESET_YEAR = 'year';

	/**
	 * What a `partitionBy` value must look like: one plain property name.
	 *
	 * @var string
	 */
	private const PARTITION_PROPERTY = '/^[A-Za-z_][A-Za-z0-9_]*$/D';

	/**
	 * The property whose value splits the counter, or null for one counter.
	 *
	 * Set once, by {@see self::fromAnnotation()}, right after construction.
	 *
	 * @var string|null
	 */
	private ?string $partitionBy = null;

	/**
	 * A counter shown as its number: the default kind.
	 */
	public const KIND_COUNTER = 'counter';

	/**
	 * A counter shown through a keyed permutation as a code of `length`
	 * characters from `alphabet` (REQ-GID-004).
	 */
	public const KIND_RANDOM = 'random';

	/**
	 * The alphabet of a random code when none is declared: digits and capitals
	 * without I and O, which read as 1 and 0.
	 */
	public const DEFAULT_ALPHABET = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ';

	/**
	 * A placeholder the format renders: `{seq}`, `{seq:n}`, `{year}` or `{month}`.
	 *
	 * One expression for rendering and for reading back, so the two cannot drift.
	 *
	 * @var string
	 */
	private const PLACEHOLDER = '/\{(seq(?::(\d+))?|year|month)\}/';

	/**
	 * Constructor.
	 *
	 * Private: a declaration only ever comes from {@see self::fromProperty()},
	 * so an instance that exists has been validated.
	 *
	 * @param string $sequence The counter's name.
	 * @param string $format The format, with its placeholders.
	 * @param string $resetOn When the counter restarts.
	 * @param array<int, string> $reserved The reserved values and patterns.
	 * @param array{alphabet: string, length: int}|null $random The code shape of a random sequence, null for a counter.
	 */
	private function __construct(
		private readonly string $sequence,
		private readonly string $format,
		private readonly string $resetOn,
		private readonly array $reserved = [],
		private readonly ?array $random = null,
	) {
	}//end __construct()

	/**
	 * Read the declaration off a property, or answer null when it carries none.
	 *
	 * @param array<string, mixed> $property The property definition.
	 * @param string $path The property's path, for the error message.
	 *
	 * @throws GeneratedIdentifierException When the declaration is malformed.
	 *
	 * @return self|null The declaration, or null when the property has none.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public static function fromProperty(array $property, string $path = ''): ?self {
		$raw = ($property[self::ANNOTATION] ?? null);
		if ($raw === null) {
			return null;
		}

		if (is_array($raw) === false) {
			throw self::refusal(message: sprintf('%s at \'%s\' must be an object with a sequence and a format.', self::ANNOTATION, $path), path: $path);
		}

		$checks = new GeneratedIdentifierChecks(path: $path);
		$checks->assertStringProperty(property: $property);
		$checks->assertNoUnknownKeys(raw: $raw);
		return self::fromAnnotation(raw: $raw, checks: $checks);
	}//end fromProperty()

	/**
	 * Build a declaration from an annotation block whose keys are known.
	 *
	 * The sequence and format are required first, then the reset period, then
	 * whether the format can produce a unique value.
	 *
	 * @param array<string, mixed>      $raw    The annotation block.
	 * @param GeneratedIdentifierChecks $checks The parse-time checks, bound to the property's path.
	 *
	 * @throws GeneratedIdentifierException When the declaration is malformed.
	 *
	 * @return self The validated declaration.
	 */
	private static function fromAnnotation(array $raw, GeneratedIdentifierChecks $checks): self {
		$path = $checks->path;
		$declaration = new self(
			sequence: $checks->required(raw: $raw, key: 'sequence'),
			format: $checks->required(raw: $raw, key: 'format'),
			resetOn: $checks->resetOn(raw: $raw),
			reserved: self::reservedOf(raw: $raw, path: $path),
			random: self::randomOf(raw: $raw, path: $path)
		);
		// Only a plain property name splits the counter: a path or an expression would
		// make the counter depend on how a nested value happens to be shaped.
		$partitionBy = ($raw['partitionBy'] ?? null);
		if (array_key_exists('partitionBy', $raw) === true
			&& (is_string($partitionBy) === false || preg_match(self::PARTITION_PROPERTY, $partitionBy) !== 1)
		) {
			$message = '%s.partitionBy at \'%s\' must be the name of one property of the object.';
			throw self::refusal(message: sprintf($message, self::ANNOTATION, $path), path: $path);
		}

		$declaration->partitionBy = $partitionBy;
		$checks->assertRenderable(format: $declaration->format, resetOn: $declaration->resetOn);
		return $declaration;
	}//end fromAnnotation()

	/**
	 * The code shape of a random sequence, or null for a counter.
	 *
	 * `kind` defaults to `counter`. A `random` kind needs a whole-number
	 * `length` and may name an `alphabet` of at least two distinct characters;
	 * the code space they span must fit RandomSequenceCode::MAX_CAPACITY.
	 *
	 * @param array<string, mixed> $raw  The annotation block.
	 * @param string               $path The property's path, for the error message.
	 *
	 * @return array{alphabet: string, length: int}|null
	 *
	 * @throws GeneratedIdentifierException When the kind, length or alphabet is refused.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
	 */
	private static function randomOf(array $raw, string $path): ?array {
		$kind = ($raw['kind'] ?? self::KIND_COUNTER);
		if ($kind === self::KIND_COUNTER) {
			return null;
		}

		if ($kind !== self::KIND_RANDOM) {
			$message = '%s.kind at \'%s\' must be counter or random.';
			throw self::refusal(message: sprintf($message, self::ANNOTATION, $path), path: $path);
		}

		return self::withCapacity(random: self::randomSettings(raw: $raw, path: $path), path: $path);
	}//end randomOf()

	/**
	 * A random declaration's alphabet and length, refused unless the length is a whole number and the alphabet text.
	 *
	 * @param array<string, mixed> $raw  The declaration as written.
	 * @param string               $path Where it was declared.
	 *
	 * @return array{alphabet: string, length: int} The settings.
	 */
	private static function randomSettings(array $raw, string $path): array {
		$length = ($raw['length'] ?? null);
		$alphabet = ($raw['alphabet'] ?? self::DEFAULT_ALPHABET);
		if (is_int($length) === false || is_string($alphabet) === false) {
			$message = '%s at \'%s\' is random, so it needs a whole-number length and a text alphabet.';
			throw self::refusal(message: sprintf($message, self::ANNOTATION, $path), path: $path);
		}

		return ['alphabet' => $alphabet, 'length' => $length];
	}//end randomSettings()

	/**
	 * The settings, refused when the alphabet and length cannot hold a code (RandomSequenceCode's own check).
	 *
	 * @param array{alphabet: string, length: int} $random The settings.
	 * @param string                               $path   Where they were declared.
	 *
	 * @return array{alphabet: string, length: int} The settings.
	 */
	private static function withCapacity(array $random, string $path): array {
		try {
			RandomSequenceCode::capacityOf(base: count(RandomSequenceCode::symbolsOf(alphabet: $random['alphabet'])), length: $random['length']);
		} catch (\InvalidArgumentException $e) {
			throw self::refusal(message: sprintf('%s at \'%s\': %s', self::ANNOTATION, $path, $e->getMessage()), path: $path);
		}

		return $random;
	}//end withCapacity()

	/**
	 * The property whose value splits the counter, or null for one counter.
	 *
	 * @return string|null The property name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-sequence-may-count-separately-per-value-of-a-property
	 */
	#[\Override]
	public function getPartitionBy(): ?string {
		return $this->partitionBy;
	}//end getPartitionBy()

	/**
	 * Whether this identifier is drawn from a random sequence.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
	 */
	#[\Override]
	public function isRandom(): bool {
		return $this->random !== null;
	}//end isRandom()

	/**
	 * The counter's name.
	 *
	 * Named rather than derived from the schema, because two schemas naming the
	 * same counter is how they come to share one.
	 *
	 * @return string The sequence name.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-two-schemas-may-share-one-sequence
	 */
	#[\Override]
	public function sequence(): string {
		return $this->sequence;

	}//end sequence()

	/**
	 * The format, as declared.
	 *
	 * @return string The format string.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function format(): string {
		return $this->format;

	}//end format()

	/**
	 * The period that keys the counter at a given moment.
	 *
	 * An empty string for `resetOn: never`, the four-digit year for
	 * `resetOn: year`. The period is part of the counter's identity, which is
	 * what makes `Z-2026-00001` and `Z-2027-00001` two different first values
	 * rather than one collision.
	 *
	 * @param DateTimeInterface $moment The moment the object is being created.
	 *
	 * @return string The period key.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	#[\Override]
	public function periodAt(DateTimeInterface $moment): string {
		if ($this->resetOn === self::RESET_YEAR) {
			return $moment->format('Y');
		}

		return '';

	}//end periodAt()

	/**
	 * Render one value of this identifier.
	 *
	 * A random sequence renders `{seq}` as the code of the number, which needs
	 * the key of the permutation.
	 *
	 * @param int $sequenceValue The number taken from the counter.
	 * @param DateTimeInterface $moment The moment the object is being created.
	 * @param string|null $randomKey The permutation key; required for a random sequence.
	 *
	 * @return string The rendered identifier.
	 *
	 * @throws \LogicException When a random sequence is rendered without a key.
	 * @throws \OverflowException When a random sequence has issued every code it has.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
	 */
	#[\Override]
	public function render(int $sequenceValue, DateTimeInterface $moment, ?string $randomKey=null): string {
		$number = (string)$sequenceValue;
		$code = $this->randomCode(sequenceValue: $sequenceValue, randomKey: $randomKey);

		return (string)preg_replace_callback(
			self::PLACEHOLDER,
			static fn (array $match): string => match ($match[1]) {
				'year' => $moment->format('Y'),
				'month' => $moment->format('m'),
				default => $code ?? str_pad($number, (int)($match[2] ?? 1), '0', STR_PAD_LEFT),
			},
			$this->format
		);
	}//end render()

	/**
	 * The random code for a sequence value, or null for a counter sequence.
	 *
	 * @param int         $sequenceValue The sequence value.
	 * @param string|null $randomKey     The key a random sequence is rendered with.
	 *
	 * @return string|null The code.
	 *
	 * @throws LogicException When a random sequence is rendered without its key.
	 */
	private function randomCode(int $sequenceValue, ?string $randomKey): ?string {
		if ($this->random === null) {
			return null;
		}

		return (new RandomSequenceCode(alphabet: $this->random['alphabet'], length: $this->random['length'], key: self::requiredKey(randomKey: $randomKey)))
			->encode(number: $sequenceValue);
	}//end randomCode()

	/**
	 * The key a random sequence is rendered with; it cannot be missing.
	 *
	 * @param string|null $randomKey The key.
	 *
	 * @return string The key.
	 *
	 * @throws LogicException When it is missing or empty.
	 */
	private static function requiredKey(?string $randomKey): string {
		if ($randomKey === null || $randomKey === '') {
			throw new LogicException('A random sequence is rendered with its key.');
		}

		return $randomKey;
	}//end requiredKey()

	/**
	 * Read back the sequence number and period a value was rendered from.
	 *
	 * This is what lets an import advance the counter past the values it
	 * supplied. Without it, importing `Z-2026-00120` leaves the counter at zero
	 * and the next create issues `Z-2026-00001`, which collides on the
	 * hundred-and-twentieth create rather than the first, so the bug ships.
	 *
	 * The pattern is built from the SAME format that renders, so the two cannot
	 * drift: a placeholder added to one is added to the other.
	 *
	 * @param string $value A value already in hand.
	 *
	 * @return array{sequence: int, period: string}|null The parsed parts, or null when the value does not match.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	#[\Override]
	public function parse(string $value): ?array {
		// A random code does not read back to its number without the key, and the
		// counter behind it is not ordered by code, so there is nothing to advance.
		if ($this->random !== null) {
			return null;
		}

		['pattern' => $pattern, 'groups' => $groups] = $this->readBackPattern();
		if (preg_match('/^'.$pattern.'$/', $value, $found) !== 1) {
			return null;
		}

		$captured = $this->capturedByKind(groups: $groups, found: $found);
		if (array_key_exists('seq', $captured) === false) {
			return null;
		}

		return ['sequence' => (int)$captured['seq'], 'period' => $this->periodOf(year: ($captured['year'] ?? null))];
	}//end parse()

	/**
	 * Whether no sequence may issue this value: it is reserved exactly, or matches a reserved pattern.
	 *
	 * A reserved entry written between slashes (`/-0666$/`) is a pattern; any
	 * other entry is one exact value.
	 *
	 * @param string $value A rendered identifier.
	 *
	 * @return bool True when the value must be skipped.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	#[\Override]
	public function isReserved(string $value): bool {
		foreach ($this->reserved as $entry) {
			if (self::isPattern(entry: $entry) === true && preg_match($entry, $value) === 1) {
				return true;
			}

			if ($entry === $value) {
				return true;
			}
		}

		return false;
	}//end isReserved()

	/**
	 * The reserved entries of an annotation, refused when they are not a list of non-empty strings or a pattern does not compile.
	 *
	 * @param array  $raw  The annotation.
	 * @param string $path The property path.
	 *
	 * @return array<int, string> The reserved values and patterns.
	 *
	 * @throws GeneratedIdentifierException When an entry is unusable.
	 */
	private static function reservedOf(array $raw, string $path): array {
		$reserved = ($raw['reserved'] ?? []);
		if (is_array($reserved) === false || array_is_list($reserved) === false) {
			throw self::refusal(message: sprintf('%s.reserved at \'%s\' must be a list of values or /patterns/.', self::ANNOTATION, $path), path: $path);
		}

		foreach ($reserved as $entry) {
			self::assertReservedEntry(entry: $entry, path: $path);
		}

		return $reserved;
	}//end reservedOf()

	/**
	 * Refuse one reserved entry that is empty, not a string, or a pattern that does not compile.
	 *
	 * @param mixed  $entry The entry.
	 * @param string $path  The property path.
	 *
	 * @return void
	 *
	 * @throws GeneratedIdentifierException When the entry is unusable.
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) An invalid pattern answers false; @ silences its warning.
	 */
	private static function assertReservedEntry(mixed $entry, string $path): void {
		if (is_string($entry) === false || $entry === '') {
			throw self::refusal(
				message: sprintf('%s.reserved at \'%s\' holds an entry that is not a non-empty string.', self::ANNOTATION, $path),
				path: $path
			);
		}

		// The @ keeps a broken pattern from raising a warning; its false return is the refusal.
		if (self::isPattern(entry: $entry) === true && @preg_match($entry, '') === false) {
			throw self::refusal(
				message: sprintf('%s.reserved at \'%s\' holds \'%s\', which is not a valid pattern.', self::ANNOTATION, $path, $entry),
				path: $path
			);
		}
	}//end assertReservedEntry()

	/**
	 * Whether a reserved entry is a pattern: written between slashes, at least three characters.
	 *
	 * @param string $entry The entry.
	 *
	 * @return bool
	 */
	private static function isPattern(string $entry): bool {
		return strlen($entry) >= 3 && str_starts_with($entry, '/') === true && str_ends_with($entry, '/') === true;
	}//end isPattern()

	/**
	 * What each kind of placeholder captured; a later group of one kind wins.
	 *
	 * @param array<int, string>     $groups The kind of each capture group, in order.
	 * @param array<int|string, string> $found  The preg_match captures.
	 *
	 * @return array<string, string> The captured text by kind.
	 */
	private function capturedByKind(array $groups, array $found): array {
		$captured = [];
		foreach ($groups as $index => $kind) {
			$captured[$kind] = ($found[($index + 1)] ?? '');
		}

		return $captured;
	}//end capturedByKind()

	/**
	 * The period a parsed value belongs to.
	 *
	 * The period comes from the value itself, not from the clock: an import
	 * landing in January that carries last year's numbers must advance LAST
	 * year's counter, not this one's.
	 *
	 * @param string|null $year The year the value rendered, when it rendered one.
	 *
	 * @return string The period key.
	 */
	private function periodOf(?string $year): string {
		if ($this->resetOn === self::RESET_YEAR) {
			return (string)$year;
		}

		return '';
	}//end periodOf()

	/**
	 * Build the expression that reads a rendered value back apart.
	 *
	 * Derived from the SAME format string that renders, walked placeholder by
	 * placeholder, so the two cannot drift: a placeholder added to `render()` is
	 * added here in the same edit or neither works.
	 *
	 * The group NAMES come back beside the pattern, because a capture group's
	 * position means nothing on its own. `Z-{year}-{seq:5}` and `{seq:5}-{year}`
	 * both capture two numbers, and only the name says which is which.
	 *
	 * @return array{pattern: string, groups: array<int, string>} The expression and what each group holds.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function readBackPattern(): array {
		[$pattern, $groups, $offset] = ['', [], 0];
		preg_match_all(self::PLACEHOLDER, $this->format, $matches, PREG_OFFSET_CAPTURE);
		foreach ($matches[0] as $index => $placeholder) {
			$name = $matches[1][$index][0];
			$pattern .= preg_quote(substr($this->format, $offset, ($placeholder[1] - $offset)), '/');
			$pattern .= $this->groupFor(name: $name, declaredPad: $matches[2][$index][0]);
			$offset = ($placeholder[1] + strlen($placeholder[0]));
			$groups[] = $this->kindOf(name: $name);
		}

		$pattern .= preg_quote(substr($this->format, $offset), '/');
		return ['pattern' => $pattern, 'groups' => $groups];
	}//end readBackPattern()

	/**
	 * The kind of a placeholder, with a padded sequence normalised to `seq`.
	 *
	 * `{seq:5}` captures as `seq:5`, so the KIND has to be normalised before it
	 * is recorded. Storing the raw capture instead leaves every padded sequence
	 * unrecognised further down, and `parse()` then answers null for a value
	 * this very format rendered.
	 *
	 * @param string $name The placeholder's name as captured.
	 *
	 * @return string `seq`, `year` or `month`.
	 */
	private function kindOf(string $name): string {
		if (str_starts_with($name, 'seq') === true) {
			return 'seq';
		}

		return $name;
	}//end kindOf()

	/**
	 * The capture group one placeholder reads back as.
	 *
	 * A padded sequence can also have GROWN past its padding, so the lower bound
	 * is the pad and there is no upper bound. Anchoring it at exactly the pad
	 * would make the hundred-thousand-and-first value of a five-digit format
	 * unparseable, and an import of it would then advance no counter at all.
	 *
	 * @param string $name The placeholder's name.
	 * @param string $declaredPad The digits after `seq:`, or an empty string.
	 *
	 * @return string The capture group.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function groupFor(string $name, string $declaredPad): string {
		return match ($name) {
			'year' => '(\d{4})',
			'month' => '(\d{2})',
			default => '(\d{'.$this->padOf(declaredPad: $declaredPad).',})',
		};
	}//end groupFor()

	/**
	 * The least number of digits a sequence reads back as: its declared pad, else one.
	 *
	 * @param string $declaredPad The digits after `seq:`, or an empty string.
	 *
	 * @return int The pad.
	 */
	private function padOf(string $declaredPad): int {
		if ($declaredPad === '') {
			return 1;
		}

		return (int)$declaredPad;
	}//end padOf()

	/**
	 * A refusal naming the property's path.
	 *
	 * @param string $message The refusal.
	 * @param string $path    The property's path.
	 *
	 * @return GeneratedIdentifierException The refusal.
	 */
	private static function refusal(string $message, string $path): GeneratedIdentifierException {
		return new GeneratedIdentifierException($message, path: $path);
	}//end refusal()
}//end class
