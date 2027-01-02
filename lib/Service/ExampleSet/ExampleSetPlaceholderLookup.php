<?php

/**
 * OpenRegister Example Set Placeholder Lookup
 *
 * What one `{{...}}` placeholder of an example set stands for: a path in a map of
 * entries (`cast`, `view`, `task`, `flow`, `accessLink`, `account`), a value by
 * name (`lookup`, `organisation`, `instance`, `register`, `schema`, `set`, `app`),
 * an object field, a file id, a day or month, or a flow's runtime template.
 * Split out of ExampleSetValues, which fills values and asks this class what each
 * placeholder stands for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Resolves one placeholder against a fill context.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
 */
class ExampleSetPlaceholderLookup {
	/**
	 * The placeholder kinds that name a path in a map of entries (`kind:key.path`), by the context key of that map.
	 */
	private const PATH_KINDS = [
		'cast'       => 'cast',
		'view'       => 'views',
		'task'       => 'tasks',
		'flow'       => 'flows',
		'accessLink' => 'accessLinks',
		'account'    => 'accounts',
	];

	/**
	 * The placeholder kinds that name one value by its name (`kind:name`), by the context key of their map.
	 */
	private const NAMED_KINDS = [
		'lookup'       => 'lookups',
		'organisation' => 'organisations',
		'instance'     => 'instance',
		'register'     => 'registers',
		'schema'       => 'schemas',
		'set'          => 'set',
		'app'          => 'apps',
	];

	/**
	 * Constructor.
	 *
	 * @param ExampleSetMoment $moment Days and moments counted from the install day.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetMoment $moment=new ExampleSetMoment(),
	) {
	}//end __construct()

	/**
	 * What one placeholder stands for, or null when it cannot be filled.
	 *
	 * @param string               $placeholder The text between the braces.
	 * @param array<string, mixed> $context     See ExampleSetValues::fill().
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-register-or-schema-is-named-by-slug-and-written-as-its-id-req-exs-021
	 */
	public function valueOf(string $placeholder, array $context): mixed {
		$parts = $this->partsOf(placeholder: $placeholder);
		if (isset(self::PATH_KINDS[$parts['kind']]) === true) {
			return $this->pathIn(entries: $this->entries(context: $context, key: self::PATH_KINDS[$parts['kind']]), reference: $parts['rest']);
		}

		if (isset(self::NAMED_KINDS[$parts['kind']]) === true) {
			return $this->present(value: ($context[self::NAMED_KINDS[$parts['kind']]][$parts['rest']] ?? null));
		}

		return $this->otherValue(parts: $parts, context: $context);
	}//end valueOf()

	/**
	 * A placeholder's kind and the reference after it, with a flow's `self` read as `self.uuid`.
	 *
	 * @param string $placeholder The text between the braces.
	 *
	 * @return array{kind: string, rest: string}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-quote-its-own-uuid
	 */
	private function partsOf(string $placeholder): array {
		[$kind, $rest] = array_pad(explode(':', $placeholder, 2), 2, '');
		$rest          = trim($rest);
		if ($kind === 'flow' && $rest === 'self') {
			$rest = 'self.uuid';
		}

		return ['kind' => $kind, 'rest' => $rest];
	}//end partsOf()

	/**
	 * What a placeholder of a kind that is neither a path nor a name stands for: an object field, a file id, a day,
	 * or, in a flow, a template the flow fills when it runs.
	 *
	 * @param array{kind: string, rest: string} $parts   The placeholder's kind and reference.
	 * @param array<string, mixed>              $context See ExampleSetValues::fill().
	 *
	 * @return mixed Null for an unknown kind.
	 */
	private function otherValue(array $parts, array $context): mixed {
		return match ($parts['kind']) {
			'object' => $this->objectField(objects: $this->entries(context: $context, key: 'objects'), reference: $parts['rest']),
			'file'   => $this->fileId(files: $this->entries(context: $context, key: 'files'), reference: $parts['rest']),
			'date', 'datetime' => $this->moment->dayOrMoment(parts: $parts, today: ($context['today'] ?? null)),
			'month'  => $this->moment->month(rest: $parts['rest'], today: ($context['today'] ?? null)),
			'runtime' => $this->runtimeTemplate(expression: $parts['rest'], context: $context),
			default  => null,
		};
	}//end otherValue()

	/**
	 * `{{runtime:assignee}}` in a flow becomes the flow's own template `{{ assignee }}`, which the flow fills per item
	 * when it runs. Only a flow's rows may write one (its fill context sets ExampleSetValues::RUNTIME); anywhere else it stays a gap.
	 *
	 * @param string               $expression What the flow template reads, such as `assignee`.
	 * @param array<string, mixed> $context    See ExampleSetValues::fill().
	 *
	 * @return string|null The flow template, or null outside a flow or for an empty expression.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-carry-the-templates-it-fills-when-it-runs
	 */
	private function runtimeTemplate(string $expression, array $context): ?string {
		if (($context[ExampleSetValues::RUNTIME] ?? false) !== true || $expression === '') {
			return null;
		}

		return '{{ '.$expression.' }}';
	}//end runtimeTemplate()

	/**
	 * One map of entries of the context, empty when it has none.
	 *
	 * @param array<string, mixed> $context See ExampleSetValues::fill().
	 * @param string               $key     The context key.
	 *
	 * @return array<mixed>
	 */
	private function entries(array $context, string $key): array {
		return (array) ($context[$key] ?? []);
	}//end entries()

	/**
	 * The id of one file an object declared earlier in the fragment carries.
	 *
	 * @param array<string, array<int, int>> $files     File ids by object key, in declared order.
	 * @param string                         $reference `key.n`, n counted from 0.
	 *
	 * @return int|null The file id, or null when there is no such file.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	private function fileId(array $files, string $reference): ?int {
		[$key, $index] = array_pad(explode('.', $reference, 2), 2, '');
		if (ctype_digit($index) === false) {
			return null;
		}

		$id = ($files[$key][(int) $index] ?? 0);
		if (is_int($id) === false || $id <= 0) {
			return null;
		}

		return $id;
	}//end fileId()

	/**
	 * A field of an object declared earlier in the fragment.
	 *
	 * @param array<string, array<string, mixed>> $objects   Rows by key.
	 * @param string                              $reference `key.path`.
	 *
	 * @return mixed
	 */
	private function objectField(array $objects, string $reference): mixed {
		$found = $this->pathIn(entries: $objects, reference: $reference);
		if ($found !== null) {
			return $found;
		}

		[$key] = explode('.', $reference, 2);
		if (($objects[$key][ExampleSetValues::PLANNED] ?? false) === true && str_contains($reference, '.') === true) {
			return 'example-set-stand-in:'.$reference;
		}

		return null;
	}//end objectField()

	/**
	 * The value at `key.path` in a map of entries, or null.
	 *
	 * @param array<string, mixed> $entries   Entries by key.
	 * @param string               $reference `key.path`, the path dot-separated.
	 *
	 * @return mixed
	 */
	private function pathIn(array $entries, string $reference): mixed {
		$parts = explode('.', $reference);
		if (count($parts) < 2) {
			return null;
		}

		return $this->present(value: $this->dig(here: $entries, parts: $parts));
	}//end pathIn()

	/**
	 * The value at a path of keys, or null when a key on the way is missing.
	 *
	 * @param mixed              $here  Where the path starts.
	 * @param array<int, string> $parts The keys, outermost first.
	 *
	 * @return mixed
	 */
	private function dig(mixed $here, array $parts): mixed {
		foreach ($parts as $part) {
			if (is_array($here) === false || array_key_exists($part, $here) === false) {
				return null;
			}

			$here = $here[$part];
		}

		return $here;
	}//end dig()

	/**
	 * A found value, or null when it is nothing.
	 *
	 * @param mixed $value The found value.
	 *
	 * @return mixed
	 */
	private function present(mixed $value): mixed {
		if ($value === null || $value === '' || $value === []) {
			return null;
		}

		return $value;
	}//end present()
}//end class
