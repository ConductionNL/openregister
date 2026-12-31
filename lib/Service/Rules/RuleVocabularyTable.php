<?php

/**
 * OpenRegister RuleVocabularyTable
 *
 * The three closed sets of the rules engine's vocabulary, as tables, and the
 * listing a consuming surface renders from them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

/**
 * The kinds, verdicts and actions tables behind {@see RuleVocabulary}.
 *
 * RuleVocabulary publishes the words and is read from all over the engine;
 * the tables that describe them, and the listing built from them, live here
 * so the widely read class stays a list of names.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class RuleVocabularyTable {

	/**
	 * The kinds, verdicts and actions tables, in a JSON file beside this class.
	 *
	 * Under `kinds`, each kind's `order` is the position the save pipeline
	 * evaluates it in, and the sort key of the inventory. It is a property of the
	 * pipeline, not of an individual rule: a calculation always runs before a
	 * lifecycle condition sees the object, because the condition reads what it
	 * wrote. A flow sits after the administered validation (5 after 4) because a
	 * validation refuses before the object is stored and a flow runs after it is.
	 *
	 * @var string
	 */
	private const FILE = __DIR__ . '/rule-vocabulary.json';

	/**
	 * The three tables, read from FILE once per process.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $tables = null;

	/**
	 * Every kind, with the annotation it is read from, its actions and what it does.
	 *
	 * @return array<string, array{order: int, source: string, actions: array<int, string>, description: string}>
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public static function kinds(): array {
		return self::part(name: 'kinds');
	}//end kinds()

	/**
	 * Every verdict, with the sentence a surface renders for it.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public static function verdicts(): array {
		return self::part(name: 'verdicts');
	}//end verdicts()

	/**
	 * Every action, with the sentence a surface renders for it.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public static function actions(): array {
		return self::part(name: 'actions');
	}//end actions()

	/**
	 * One table of FILE.
	 *
	 * @param string $name `kinds`, `verdicts` or `actions`.
	 *
	 * @return array<string, mixed>
	 */
	private static function part(string $name): array {
		self::$tables ??= json_decode((string) file_get_contents(self::FILE), true, 8, JSON_THROW_ON_ERROR);
		return self::$tables[$name];
	}//end part()

	/**
	 * The whole vocabulary, in the shape a consuming surface renders.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The three closed sets,
	 *   keyed `kinds`, `verdicts` and `actions`.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function listing(): array {
		$kinds = [];
		foreach (self::kinds() as $kind => $descriptor) {
			$kinds[] = array_merge(['kind' => (string)$kind], $descriptor);
		}

		return [
			'kinds' => $kinds,
			'verdicts' => $this->pairs(table: self::verdicts(), key: 'verdict'),
			'actions' => $this->pairs(table: self::actions(), key: 'action'),
		];
	}//end listing()

	/**
	 * One closed set of words with their sentences, as a list.
	 *
	 * @param array<string, string> $table The word => sentence table.
	 * @param string                $key   The key the word is listed under.
	 *
	 * @return array<int, array<string, string>> The entries.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function pairs(array $table, string $key): array {
		$entries = [];
		foreach ($table as $word => $description) {
			$entries[] = [$key => (string)$word, 'description' => $description];
		}

		return $entries;
	}//end pairs()
}//end class
