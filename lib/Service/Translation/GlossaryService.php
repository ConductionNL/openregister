<?php

/**
 * OpenRegister GlossaryService
 *
 * Finds the glossary terms that apply to a text and the style guide of a
 * target language, from the translation-glossary register (design D-3, D-4).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Translation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Translation;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the glossary once per language pair and matches it in memory.
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 *
 * @psalm-type GlossaryTerm = array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}
 * @phpstan-type GlossaryTerm array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}
 */
class GlossaryService {

	/**
	 * The register the glossary lives in.
	 *
	 * @var string
	 */
	public const REGISTER = 'translation-glossary';

	/**
	 * The schema of one term.
	 *
	 * @var string
	 */
	public const TERM_SCHEMA = 'translation-term';

	/**
	 * The schema of one style guide.
	 *
	 * @var string
	 */
	public const STYLE_GUIDE_SCHEMA = 'translation-style-guide';

	/**
	 * The most entries one text is given.
	 *
	 * @var int
	 */
	public const MAX_ENTRIES = 50;

	/**
	 * The terms read so far, by `from|to`.
	 *
	 * @var array<string, list<array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}>>
	 */
	private array $termsByPair = [];

	/**
	 * The style guides read so far, by language; null when there is none.
	 *
	 * @var array<string, array{formality: string, instructions: string}|null>
	 */
	private array $styleGuides = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Reads the glossary register.
	 * @param LoggerInterface           $logger  The logger.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The glossary entries that occur in a text: the pair's global terms and
	 * the register's own, matched on word boundaries, case-folded unless a
	 * term is case sensitive, longest term first, at most 50.
	 *
	 * @param string       $text     The source text.
	 * @param LanguagePair $pair     The language pair.
	 * @param string|null  $register The register the text belongs to, if any.
	 *
	 * @return list<array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}>
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	public function entriesFor(string $text, LanguagePair $pair, ?string $register=null): array {
		if (trim($text) === '') {
			return [];
		}

		$matched = [];
		foreach (self::forRegister(terms: $this->termsFor(pair: $pair), register: $register) as $entry) {
			if (self::occurs(entry: $entry, haystack: $text) === true) {
				$matched[] = $entry;
			}
		}

		return array_slice(self::longestFirst(entries: $matched), 0, self::MAX_ENTRIES);
	}//end entriesFor()

	/**
	 * The entries ordered by term length, longest first, and equal lengths by term.
	 *
	 * @param list<array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}> $entries The entries.
	 *
	 * @return list<array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}>
	 */
	private static function longestFirst(array $entries): array {
		usort(
			$entries,
			static fn (array $a, array $b): int => [mb_strlen($b['term']), $a['term']] <=> [mb_strlen($a['term']), $b['term']]
		);

		return $entries;
	}//end longestFirst()

	/**
	 * The terms that apply to a register: the global ones and the register's own.
	 *
	 * @param list<GlossaryTerm> $terms    The pair's terms.
	 * @param string|null        $register The register the text belongs to, if any.
	 *
	 * @return list<array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}>
	 */
	private static function forRegister(array $terms, ?string $register): array {
		$applying = [];
		foreach ($terms as $entry) {
			if ($entry['register'] === '' || $entry['register'] === (string) $register) {
				$applying[] = $entry;
			}
		}

		return $applying;
	}//end forRegister()

	/**
	 * The style guide of a target language, or null when it has none.
	 *
	 * @param string $language The BCP 47 target language.
	 *
	 * @return array{formality: string, instructions: string}|null
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	public function styleGuideFor(string $language): ?array {
		if (array_key_exists($language, $this->styleGuides) === false) {
			$this->styleGuides[$language] = $this->readStyleGuide(language: $language);
		}

		return $this->styleGuides[$language];
	}//end styleGuideFor()

	/**
	 * Read the style guide of a target language from the register.
	 *
	 * @param string $language The BCP 47 target language.
	 *
	 * @return array{formality: string, instructions: string}|null
	 */
	private function readStyleGuide(string $language): ?array {
		foreach ($this->rows(schema: self::STYLE_GUIDE_SCHEMA, filters: ['language' => $language]) as $data) {
			if ((string) ($data['language'] ?? '') === $language) {
				return [
					'formality'    => (string) ($data['formality'] ?? ''),
					'instructions' => (string) ($data['instructions'] ?? ''),
				];
			}
		}

		return null;
	}//end readStyleGuide()

	/**
	 * Whether a glossary text occurs in a translation, compared with Unicode
	 * case folding.
	 *
	 * Delegates to {@see GlossaryMatch::contains()}.
	 *
	 * @param string $needle   The expected text.
	 * @param string $haystack The translation.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function contains(string $needle, string $haystack): bool {
		return GlossaryMatch::contains(needle: $needle, haystack: $haystack);
	}//end contains()

	/**
	 * The pair's terms, read once.
	 *
	 * @param LanguagePair $pair The language pair.
	 *
	 * @return list<array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}>
	 */
	private function termsFor(LanguagePair $pair): array {
		$key = $pair->fromLong.'|'.$pair->toLong;
		if (isset($this->termsByPair[$key]) === false) {
			$this->termsByPair[$key] = $this->readTerms(pair: $pair);
		}

		return $this->termsByPair[$key];
	}//end termsFor()

	/**
	 * Read the pair's usable terms from the register.
	 *
	 * @param LanguagePair $pair The language pair.
	 *
	 * @return list<array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}>
	 */
	private function readTerms(LanguagePair $pair): array {
		$terms = [];
		$rows  = $this->rows(
			schema: self::TERM_SCHEMA,
			filters: ['sourceLanguage' => $pair->fromLong, 'targetLanguage' => $pair->toLong]
		);
		foreach ($rows as $data) {
			$entry = self::entry(data: $data, pair: $pair);
			if ($entry !== null) {
				$terms[] = $entry;
			}
		}

		return $terms;
	}//end readTerms()

	/**
	 * One stored term as an entry, or null when it is not for this pair or
	 * has nothing to apply.
	 *
	 * @param array<string, mixed> $data The stored term.
	 * @param LanguagePair         $pair The language pair.
	 *
	 * @return array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string}|null
	 */
	private static function entry(array $data, LanguagePair $pair): ?array {
		$entry = [
			'term'           => trim((string) ($data['term'] ?? '')),
			'translation'    => trim((string) ($data['translation'] ?? '')),
			'doNotTranslate' => (($data['doNotTranslate'] ?? false) === true),
			'caseSensitive'  => (($data['caseSensitive'] ?? false) === true),
			'register'       => trim((string) ($data['register'] ?? '')),
		];
		if (self::isUsable(entry: $entry) === false || self::isForPair(data: $data, pair: $pair) === false) {
			return null;
		}

		return $entry;
	}//end entry()

	/**
	 * Whether an entry has a term and something to apply to it.
	 *
	 * @param array{term: string, translation: string, doNotTranslate: bool, caseSensitive: bool, register: string} $entry The entry.
	 *
	 * @return bool
	 */
	private static function isUsable(array $entry): bool {
		return $entry['term'] !== '' && self::appliesSomething(translation: $entry['translation'], doNotTranslate: $entry['doNotTranslate']);
	}//end isUsable()

	/**
	 * Whether a term has something to apply: a translation, or the instruction to leave it as it is.
	 *
	 * @param string $translation    The trimmed translation.
	 * @param bool   $doNotTranslate Whether the term must stay untranslated.
	 *
	 * @return bool
	 */
	private static function appliesSomething(string $translation, bool $doNotTranslate): bool {
		return $translation !== '' || $doNotTranslate === true;
	}//end appliesSomething()

	/**
	 * Whether a stored term is for the language pair.
	 *
	 * @param array<string, mixed> $data The stored term.
	 * @param LanguagePair         $pair The language pair.
	 *
	 * @return bool
	 */
	private static function isForPair(array $data, LanguagePair $pair): bool {
		return (string) ($data['sourceLanguage'] ?? '') === $pair->fromLong && (string) ($data['targetLanguage'] ?? '') === $pair->toLong;
	}//end isForPair()

	/**
	 * Whether an entry's term occurs in a text as a whole word or phrase, matching case only when the entry says so.
	 *
	 * @param array{term: string, caseSensitive: bool} $entry    The glossary entry: its term and whether case must match.
	 * @param string                                   $haystack The text.
	 *
	 * @return bool
	 */
	private static function occurs(array $entry, string $haystack): bool {
		$flags = 'u';
		if ($entry['caseSensitive'] === false) {
			$flags = 'iu';
		}

		$pattern = '/(?<![\p{L}\p{N}])'.preg_quote($entry['term'], '/').'(?![\p{L}\p{N}])/'.$flags;

		return preg_match($pattern, $haystack) === 1;
	}//end occurs()

	/**
	 * The data of the glossary rows of one schema, or none when the register
	 * cannot be read: a translation then runs without a glossary.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The property filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		$data = [];
		foreach ((array) $this->search(schema: $schema, filters: $filters) as $row) {
			$rowData = self::rowData(row: $row);
			if ($rowData !== null) {
				$data[] = $rowData;
			}
		}

		return $data;
	}//end rows()

	/**
	 * Search one glossary schema, or nothing (logged) when the register cannot be read.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The property filters.
	 *
	 * @return array|int The search result, or [] on failure.
	 */
	private function search(string $schema, array $filters): array|int {
		try {
			return $this->objects->searchObjectsBySlug(
				target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
				filters: $filters
			);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[GlossaryService] The translation glossary could not be read',
				['schema' => $schema, 'exception' => $failure->getMessage()]
			);
			return [];
		}
	}//end search()

	/**
	 * The data of one search result: an entity's object, or the row itself when it is an array; null otherwise.
	 *
	 * @param mixed $row The search result.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function rowData(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$row = $row->getObject();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end rowData()
}//end class
