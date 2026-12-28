<?php

/**
 * OpenRegister QueryParser.
 *
 * Parses SPARQL 1.1 query text into an algebra tree (SPARQL 1.1 section 18.2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * Recursive-descent parser for the Query form: SELECT, ASK, CONSTRUCT and DESCRIBE.
 *
 * The result is `['form' => ..., 'algebra' => node, 'dataset' => [...]]`, plus the
 * template of a CONSTRUCT and the resources of a DESCRIBE. An algebra node is an
 * array with an `op` key (`bgp`, `join`, `leftjoin`, `union`, `minus`, `filter`,
 * `extend`, `values`, `graph`, `service`, `group`, `orderby`, `project`, `distinct`,
 * `reduced`, `slice`). A term is an array with a `type` key (`var`, `iri`, `literal`,
 * `bnode`); prefixed names are expanded. An expression is a term or an array with
 * an `op` key and `args`.
 *
 * Property paths other than a single predicate and the Update form are parsed by the
 * next layer (task A.2b); here they are refused with the spot.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)      One method per grammar rule.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One method per grammar rule.
 * @SuppressWarnings(PHPMD.TooManyMethods)           One method per grammar rule.
 */
final class QueryParser {
	private const XSD = 'http://www.w3.org/2001/XMLSchema#';
	private const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
	private const RELATIONAL = ['=', '!=', '<', '>', '<=', '>='];
	private const AGGREGATES = ['COUNT', 'SUM', 'MIN', 'MAX', 'AVG', 'SAMPLE', 'GROUP_CONCAT'];

	/**
	 * The token cursor of the text being parsed.
	 *
	 * @var TokenStream
	 */
	private TokenStream $tokens;

	/**
	 * The declared prefixes, prefix (with colon) to namespace IRI.
	 *
	 * @var array<string,string>
	 */
	private array $prefixes = [];

	/**
	 * Counter for fresh blank nodes, named `anon:<n>`: the colon keeps them apart from any written `_:label`.
	 *
	 * @var int
	 */
	private int $fresh = 0;

	/**
	 * Whether the query being parsed uses an aggregate.
	 *
	 * @var bool
	 */
	private bool $aggregated = false;

	/**
	 * Parse query text into its form and algebra.
	 *
	 * @param string $text The SPARQL query.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws SparqlSyntaxException When the text is not a SPARQL 1.1 query.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.2
	 */
	public function parse(string $text): array {
		$this->tokens     = new TokenStream(tokens: (new Tokeniser())->tokenise(text: $text));
		$this->prefixes   = [];
		$this->fresh      = 0;
		$this->aggregated = false;
		$this->prologue();
		$query = $this->queryForm();
		if ($this->tokens->peek()->type !== TokenType::EOF) {
			throw $this->tokens->error(expected: 'end of query');
		}

		return $query;
	}//end parse()

	/**
	 * BASE and PREFIX declarations.
	 *
	 * @return void
	 */
	private function prologue(): void {
		do {
			$more = $this->prologueDeclaration();
		} while ($more === true);
	}//end prologue()

	/**
	 * One BASE or PREFIX declaration.
	 *
	 * @return bool Whether there was one.
	 */
	private function prologueDeclaration(): bool {
		if ($this->tokens->accept(value: 'BASE') === true) {
			$this->iriToken();
			return true;
		}

		if ($this->tokens->accept(value: 'PREFIX') === false) {
			return false;
		}

		$prefix = $this->prefixName();
		$this->prefixes[$prefix] = $this->iriToken();
		return true;
	}//end prologueDeclaration()

	/**
	 * The prefix name of a PREFIX declaration.
	 *
	 * @return string
	 */
	private function prefixName(): string {
		$prefix = $this->tokens->next();
		if ($prefix->type !== TokenType::PNAME || str_ends_with($prefix->value, ':') === false) {
			throw $this->tokens->error(expected: 'prefix name');
		}

		return $prefix->value;
	}//end prefixName()

	/**
	 * One of the four query forms with its WHERE clause and solution modifiers.
	 *
	 * @return array<string,mixed>
	 */
	private function queryForm(): array {
		$form = $this->tokens->next();
		return match ($form->value) {
			'SELECT' => $this->select(),
			'ASK' => ['form' => 'ASK', 'dataset' => $this->dataset(), 'algebra' => $this->modifiers(pattern: $this->where())],
			'CONSTRUCT' => $this->construct(),
			'DESCRIBE' => $this->describe(),
			default => throw new SparqlSyntaxException(
				problem: sprintf("Expected SELECT, ASK, CONSTRUCT or DESCRIBE but found '%s'", $form->value),
				sparqlLine: $form->line,
				sparqlColumn: $form->column,
				expected: 'query form'
			),
		};
	}//end queryForm()

	/**
	 * A SELECT query, also used for a subquery.
	 *
	 * @return array<string,mixed>
	 */
	private function select(): array {
		$modifier   = $this->selectModifier();
		$projection = $this->projection();
		$dataset    = $this->dataset();
		$algebra    = $this->solutionModifiers(pattern: $this->where(), select: ['projection' => $projection, 'modifier' => $modifier]);

		return ['form' => 'SELECT', 'dataset' => $dataset, 'algebra' => $algebra];
	}//end select()

	/**
	 * DISTINCT, REDUCED or nothing.
	 *
	 * @return string|null
	 */
	private function selectModifier(): ?string {
		foreach (['DISTINCT', 'REDUCED'] as $keyword) {
			if ($this->tokens->accept(value: $keyword) === true) {
				return strtolower($keyword);
			}
		}

		return null;
	}//end selectModifier()

	/**
	 * The projection: `*`, or variables and `(expression AS ?var)`.
	 *
	 * @return list<array<string,mixed>>|null Null for `*`.
	 */
	private function projection(): ?array {
		if ($this->tokens->accept(value: '*') === true) {
			return null;
		}

		$items = [];
		while ($this->startsProjectionItem() === true) {
			$items[] = $this->projectionItem();
		}

		if ($items === []) {
			throw $this->tokens->error(expected: 'variable or *');
		}

		return $items;
	}//end projection()

	/**
	 * Whether a projected variable or `(expression AS ?var)` follows.
	 *
	 * @return bool
	 */
	private function startsProjectionItem(): bool {
		return $this->tokens->peek()->type === TokenType::VARIABLE || $this->tokens->sees(value: '(') === true;
	}//end startsProjectionItem()

	/**
	 * A projected variable or a bound expression.
	 *
	 * @return array<string,mixed> `['var' => name, 'expr' => expression|null]`.
	 */
	private function projectionItem(): array {
		if ($this->tokens->accept(value: '(') === false) {
			return ['var' => $this->tokens->next()->value, 'expr' => null];
		}

		$expression = $this->expression();
		$this->tokens->expect(value: 'AS');
		$variable = $this->variableName();
		$this->tokens->expect(value: ')');

		return ['var' => $variable, 'expr' => $expression];
	}//end projectionItem()

	/**
	 * A CONSTRUCT query with its template, or the short form `CONSTRUCT WHERE { triples }`.
	 *
	 * @return array<string,mixed>
	 */
	private function construct(): array {
		if ($this->tokens->sees(value: '{') === false) {
			return $this->shortConstruct();
		}

		$this->tokens->expect(value: '{');
		$template = $this->triplesUntil(end: '}');
		$dataset  = $this->dataset();

		return ['form' => 'CONSTRUCT', 'template' => $template, 'dataset' => $dataset, 'algebra' => $this->modifiers(pattern: $this->where())];
	}//end construct()

	/**
	 * `CONSTRUCT WHERE { triples }`: the pattern is its own template, so it holds triples only.
	 *
	 * @return array<string,mixed>
	 */
	private function shortConstruct(): array {
		$dataset = $this->dataset();
		$this->tokens->expect(value: 'WHERE');
		$this->tokens->expect(value: '{');
		$template = $this->triplesUntil(end: '}');
		$pattern  = ['op' => 'bgp', 'triples' => $template];

		return ['form' => 'CONSTRUCT', 'template' => $template, 'dataset' => $dataset, 'algebra' => $this->modifiers(pattern: $pattern)];
	}//end shortConstruct()

	/**
	 * A DESCRIBE query: its resources and an optional WHERE clause.
	 *
	 * @return array<string,mixed>
	 */
	private function describe(): array {
		$resources = [];
		if ($this->tokens->accept(value: '*') === false) {
			do {
				$resources[] = $this->varOrIri();
			} while ($this->startsVarOrIri() === true);
		}

		$dataset = $this->dataset();
		$pattern = ['op' => 'bgp', 'triples' => []];
		if ($this->tokens->sees(value: 'WHERE') === true || $this->tokens->sees(value: '{') === true) {
			$pattern = $this->where();
		}

		return ['form' => 'DESCRIBE', 'resources' => $resources, 'dataset' => $dataset, 'algebra' => $this->modifiers(pattern: $pattern)];
	}//end describe()

	/**
	 * FROM and FROM NAMED clauses.
	 *
	 * @return array{default: list<string>, named: list<string>}
	 */
	private function dataset(): array {
		$dataset = ['default' => [], 'named' => []];
		while ($this->tokens->accept(value: 'FROM') === true) {
			$key = 'default';
			if ($this->tokens->accept(value: 'NAMED') === true) {
				$key = 'named';
			}

			$dataset[$key][] = $this->iri()['value'];
		}

		return $dataset;
	}//end dataset()

	/**
	 * The WHERE clause; the keyword itself is optional.
	 *
	 * @return array<string,mixed>
	 */
	private function where(): array {
		$this->tokens->accept(value: 'WHERE');

		return $this->groupGraphPattern();
	}//end where()

	/**
	 * The solution modifiers and trailing VALUES after the WHERE clause, applied in the order of
	 * SPARQL 1.1 section 18.2.4: group and having, the VALUES join, select expressions, order,
	 * project, DISTINCT or REDUCED, and the slice.
	 *
	 * @param array<string,mixed>      $pattern The WHERE algebra.
	 * @param array<string,mixed>|null $select  For a SELECT its `projection` (null for `*`) and `modifier`; null for the other forms.
	 *
	 * @return array<string,mixed>
	 */
	private function solutionModifiers(array $pattern, ?array $select): array {
		$clauses = $this->clauses();
		$pattern = $this->grouped(pattern: $pattern, clauses: $clauses);
		if ($clauses['values'] !== null) {
			$pattern = ['op' => 'join', 'args' => [$pattern, $clauses['values']]];
		}

		$pattern = self::selectExpressions(pattern: $pattern, projection: ($select['projection'] ?? []));
		if ($clauses['order'] !== []) {
			$pattern = ['op' => 'orderby', 'conditions' => $clauses['order'], 'pattern' => $pattern];
		}

		if ($select !== null) {
			$pattern = self::projected(pattern: $pattern, select: $select);
		}

		return self::sliced(pattern: $pattern, slice: $clauses['slice']);
	}//end solutionModifiers()

	/**
	 * GROUP BY, HAVING, ORDER BY, LIMIT and OFFSET, and a trailing VALUES block, read before the algebra is built.
	 *
	 * Reading ORDER BY first lets an aggregate used only there group the query.
	 *
	 * @return array{
	 *     group: list<array<string,mixed>>|null,
	 *     having: list<array<string,mixed>>,
	 *     order: list<array<string,mixed>>,
	 *     slice: array{limit: int|null, offset: int|null},
	 *     values: array<string,mixed>|null
	 * }
	 */
	private function clauses(): array {
		$clauses = [
			'group'  => $this->groupClause(),
			'having' => $this->havingClause(),
			'order'  => $this->orderClause(),
			'slice'  => $this->sliceClause(),
			'values' => null,
		];
		if ($this->tokens->accept(value: 'VALUES') === true) {
			$clauses['values'] = $this->dataBlock();
		}

		return $clauses;
	}//end clauses()

	/**
	 * GROUP BY and HAVING around the pattern; an aggregate without GROUP BY groups everything.
	 *
	 * @param array<string,mixed> $pattern The WHERE algebra.
	 * @param array<string,mixed> $clauses The clauses read after it.
	 *
	 * @return array<string,mixed>
	 */
	private function grouped(array $pattern, array $clauses): array {
		if ($clauses['group'] !== null || $this->aggregated === true) {
			$pattern = ['op' => 'group', 'by' => ($clauses['group'] ?? []), 'pattern' => $pattern];
		}

		if ($clauses['having'] !== []) {
			$pattern = ['op' => 'filter', 'expr' => self::conjunction(expressions: $clauses['having']), 'pattern' => $pattern];
		}

		return $pattern;
	}//end grouped()

	/**
	 * The projection, then DISTINCT or REDUCED.
	 *
	 * @param array<string,mixed> $pattern The pattern so far.
	 * @param array<string,mixed> $select  The SELECT's `projection` and `modifier`.
	 *
	 * @return array<string,mixed>
	 */
	private static function projected(array $pattern, array $select): array {
		$pattern = ['op' => 'project', 'vars' => self::projectedVariables(projection: $select['projection']), 'pattern' => $pattern];
		if ($select['modifier'] !== null) {
			$pattern = ['op' => $select['modifier'], 'pattern' => $pattern];
		}

		return $pattern;
	}//end projected()

	/**
	 * An extend per `(expression AS ?var)` of the projection, in order.
	 *
	 * @param array<string,mixed>       $pattern    The pattern so far.
	 * @param list<array<string,mixed>> $projection The projection.
	 *
	 * @return array<string,mixed>
	 */
	private static function selectExpressions(array $pattern, array $projection): array {
		foreach ($projection as $item) {
			if ($item['expr'] !== null) {
				$pattern = ['op' => 'extend', 'var' => $item['var'], 'expr' => $item['expr'], 'pattern' => $pattern];
			}
		}

		return $pattern;
	}//end selectExpressions()

	/**
	 * The projected variable names, or null for `*`.
	 *
	 * @param list<array<string,mixed>>|null $projection The projection.
	 *
	 * @return list<string>|null
	 */
	private static function projectedVariables(?array $projection): ?array {
		if ($projection === null) {
			return null;
		}

		return array_column($projection, 'var');
	}//end projectedVariables()

	/**
	 * Modifiers for ASK, CONSTRUCT and DESCRIBE: as for a SELECT, without the projection.
	 *
	 * @param array<string,mixed> $pattern The WHERE algebra.
	 *
	 * @return array<string,mixed>
	 */
	private function modifiers(array $pattern): array {
		return $this->solutionModifiers(pattern: $pattern, select: null);
	}//end modifiers()

	/**
	 * GROUP BY conditions, or null without the clause.
	 *
	 * @return list<array<string,mixed>>|null
	 */
	private function groupClause(): ?array {
		if ($this->tokens->accept(value: 'GROUP') === false) {
			return null;
		}

		$this->tokens->expect(value: 'BY');
		$conditions = [];
		do {
			$conditions[] = $this->groupCondition();
		} while ($this->startsCondition() === true);

		return $conditions;
	}//end groupClause()

	/**
	 * One GROUP BY condition: a variable, a call, or `(expression AS ?var)`.
	 *
	 * @return array<string,mixed>
	 */
	private function groupCondition(): array {
		if ($this->tokens->accept(value: '(') === false) {
			return $this->primary();
		}

		$expression = $this->expression();
		if ($this->tokens->accept(value: 'AS') === true) {
			$expression = ['op' => 'as', 'var' => $this->variableName(), 'args' => [$expression]];
		}

		$this->tokens->expect(value: ')');
		return $expression;
	}//end groupCondition()

	/**
	 * HAVING constraints.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function havingClause(): array {
		$constraints = [];
		if ($this->tokens->accept(value: 'HAVING') === true) {
			do {
				$constraints[] = $this->constraint();
			} while ($this->startsCondition() === true);
		}

		return $constraints;
	}//end havingClause()

	/**
	 * ORDER BY conditions, each `['expr' => ..., 'direction' => 'ASC'|'DESC']`.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function orderClause(): array {
		$conditions = [];
		if ($this->tokens->accept(value: 'ORDER') === true) {
			$this->tokens->expect(value: 'BY');
			do {
				$conditions[] = $this->orderCondition();
			} while ($this->startsCondition() === true || $this->startsDirection() === true);
		}

		return $conditions;
	}//end orderClause()

	/**
	 * One ORDER BY condition.
	 *
	 * @return array{expr: array<string,mixed>, direction: string}
	 */
	private function orderCondition(): array {
		foreach (['ASC', 'DESC'] as $direction) {
			if ($this->tokens->accept(value: $direction) === true) {
				return ['expr' => $this->bracketted(), 'direction' => $direction];
			}
		}

		return ['expr' => $this->constraint(), 'direction' => 'ASC'];
	}//end orderCondition()

	/**
	 * LIMIT and OFFSET, in either order.
	 *
	 * @return array{limit: int|null, offset: int|null}
	 */
	private function sliceClause(): array {
		$slice = ['limit' => null, 'offset' => null];
		while ($this->tokens->sees(value: 'LIMIT') === true || $this->tokens->sees(value: 'OFFSET') === true) {
			$key = strtolower($this->tokens->next()->value);
			$slice[$key] = $this->integer();
		}

		return $slice;
	}//end sliceClause()

	/**
	 * A slice around the pattern, or the pattern itself without LIMIT and OFFSET.
	 *
	 * @param array<string,mixed>                     $pattern The pattern to slice.
	 * @param array{limit: int|null, offset: int|null} $slice   The LIMIT and OFFSET.
	 *
	 * @return array<string,mixed>
	 */
	private static function sliced(array $pattern, array $slice): array {
		if ($slice === ['limit' => null, 'offset' => null]) {
			return $pattern;
		}

		return ['op' => 'slice', 'limit' => $slice['limit'], 'offset' => $slice['offset'], 'pattern' => $pattern];
	}//end sliced()

	/**
	 * An integer token's value.
	 *
	 * @return int
	 */
	private function integer(): int {
		$number = $this->tokens->next();
		if ($number->type !== TokenType::INTEGER) {
			throw $this->tokens->error(expected: 'integer');
		}

		return (int) $number->value;
	}//end integer()

	/**
	 * A group graph pattern `{ ... }` in algebra (SPARQL 1.1 section 18.2.2.6), or a subquery.
	 *
	 * @return array<string,mixed>
	 */
	private function groupGraphPattern(): array {
		$this->tokens->expect(value: '{');
		if ($this->tokens->accept(value: 'SELECT') === true) {
			return $this->subquery();
		}

		$algebra = ['op' => 'bgp', 'triples' => []];
		$filters = [];
		while ($this->tokens->accept(value: '}') === false) {
			$this->groupElement(algebra: $algebra, filters: $filters);
		}

		if ($filters !== []) {
			$algebra = ['op' => 'filter', 'expr' => self::conjunction(expressions: $filters), 'pattern' => $algebra];
		}

		return $algebra;
	}//end groupGraphPattern()

	/**
	 * A subquery's algebra, its SELECT already taken; aggregates inside it do not group the outer query.
	 *
	 * @return array<string,mixed>
	 */
	private function subquery(): array {
		$aggregated = $this->aggregated;
		$this->aggregated = false;
		$query = $this->select();
		$this->aggregated = $aggregated;
		$this->tokens->expect(value: '}');

		return $query['algebra'];
	}//end subquery()

	/**
	 * One element of a group: triples, OPTIONAL, MINUS, GRAPH, SERVICE, FILTER, BIND, VALUES or a union.
	 *
	 * @param array<string,mixed>       $algebra The group's algebra so far, extended in place.
	 * @param list<array<string,mixed>> $filters The group's filters so far, extended in place.
	 *
	 * @return void
	 */
	private function groupElement(array &$algebra, array &$filters): void {
		if ($this->tokens->accept(value: '.') === true) {
			return;
		}

		if ($this->tokens->accept(value: 'FILTER') === true) {
			$filters[] = $this->constraint();
			return;
		}

		if ($this->startsTriples() === true) {
			$algebra = self::join(left: $algebra, right: ['op' => 'bgp', 'triples' => $this->triplesBlock()]);
			return;
		}

		$algebra = $this->patternElement(algebra: $algebra);
	}//end groupElement()

	/**
	 * A graph pattern element that is not triples or a filter, joined onto the group.
	 *
	 * @param array<string,mixed> $algebra The group's algebra so far.
	 *
	 * @return array<string,mixed>
	 */
	private function patternElement(array $algebra): array {
		if ($this->tokens->sees(value: '{') === true) {
			return self::join(left: $algebra, right: $this->union());
		}

		$keyword = $this->tokens->next()->value;
		if (in_array($keyword, ['VALUES', 'GRAPH', 'SERVICE'], true) === true) {
			return self::join(left: $algebra, right: $this->joinedElement(keyword: $keyword));
		}

		return $this->wrappingElement(keyword: $keyword, algebra: $algebra);
	}//end patternElement()

	/**
	 * VALUES, GRAPH or SERVICE: a pattern of its own, joined onto the group.
	 *
	 * @param string $keyword The element's keyword, already taken.
	 *
	 * @return array<string,mixed>
	 */
	private function joinedElement(string $keyword): array {
		return match ($keyword) {
			'VALUES' => $this->dataBlock(),
			'GRAPH' => ['op' => 'graph', 'name' => $this->varOrIri(), 'pattern' => $this->groupGraphPattern()],
			default => $this->service(),
		};
	}//end joinedElement()

	/**
	 * OPTIONAL, MINUS or BIND: an operator over the group so far.
	 *
	 * @param string              $keyword The element's keyword, already taken.
	 * @param array<string,mixed> $algebra The group's algebra so far.
	 *
	 * @return array<string,mixed>
	 */
	private function wrappingElement(string $keyword, array $algebra): array {
		return match ($keyword) {
			'OPTIONAL' => self::leftJoin(left: $algebra, right: $this->groupGraphPattern()),
			'MINUS' => ['op' => 'minus', 'args' => [$algebra, $this->groupGraphPattern()]],
			'BIND' => $this->bind(algebra: $algebra),
			default => throw $this->tokens->error(expected: 'graph pattern'),
		};
	}//end wrappingElement()

	/**
	 * `{ A } UNION { B } ...`, left-associative.
	 *
	 * @return array<string,mixed>
	 */
	private function union(): array {
		$pattern = $this->groupGraphPattern();
		while ($this->tokens->accept(value: 'UNION') === true) {
			$pattern = ['op' => 'union', 'args' => [$pattern, $this->groupGraphPattern()]];
		}

		return $pattern;
	}//end union()

	/**
	 * `BIND (expression AS ?var)` as an extend of the group so far.
	 *
	 * @param array<string,mixed> $algebra The group's algebra so far.
	 *
	 * @return array<string,mixed>
	 */
	private function bind(array $algebra): array {
		$this->tokens->expect(value: '(');
		$expression = $this->expression();
		$this->tokens->expect(value: 'AS');
		$variable = $this->variableName();
		$this->tokens->expect(value: ')');

		return ['op' => 'extend', 'var' => $variable, 'expr' => $expression, 'pattern' => $algebra];
	}//end bind()

	/**
	 * `SERVICE SILENT? <iri> { ... }`.
	 *
	 * @return array<string,mixed>
	 */
	private function service(): array {
		$silent = $this->tokens->accept(value: 'SILENT');

		return ['op' => 'service', 'silent' => $silent, 'endpoint' => $this->varOrIri(), 'pattern' => $this->groupGraphPattern()];
	}//end service()

	/**
	 * A VALUES data block, one variable or a list of them.
	 *
	 * @return array<string,mixed>
	 */
	private function dataBlock(): array {
		if ($this->tokens->peek()->type === TokenType::VARIABLE) {
			$variable = $this->variableName();
			$this->tokens->expect(value: '{');
			$rows = [];
			while ($this->tokens->accept(value: '}') === false) {
				$rows[] = [$this->dataValue()];
			}

			return ['op' => 'values', 'vars' => [$variable], 'rows' => $rows];
		}

		$variables = $this->variableList();
		return ['op' => 'values', 'vars' => $variables, 'rows' => $this->dataRows(width: count($variables))];
	}//end dataBlock()

	/**
	 * `( ?a ?b ... )`.
	 *
	 * @return list<string>
	 */
	private function variableList(): array {
		$this->tokens->expect(value: '(');
		$variables = [];
		while ($this->tokens->accept(value: ')') === false) {
			$variables[] = $this->variableName();
		}

		return $variables;
	}//end variableList()

	/**
	 * `{ ( value ... ) ... }`, each row as wide as the variable list.
	 *
	 * @param int $width The number of variables.
	 *
	 * @return list<list<array<string,mixed>|null>>
	 */
	private function dataRows(int $width): array {
		$this->tokens->expect(value: '{');
		$rows = [];
		while ($this->tokens->accept(value: '}') === false) {
			$rows[] = $this->dataRow(width: $width);
		}

		return $rows;
	}//end dataRows()

	/**
	 * One `( value ... )` row of a VALUES block.
	 *
	 * @param int $width The number of variables.
	 *
	 * @return list<array<string,mixed>|null>
	 */
	private function dataRow(int $width): array {
		$this->tokens->expect(value: '(');
		$row = [];
		while ($this->tokens->accept(value: ')') === false) {
			$row[] = $this->dataValue();
		}

		if (count($row) !== $width) {
			throw $this->tokens->error(expected: sprintf('%d values', $width));
		}

		return $row;
	}//end dataRow()

	/**
	 * One VALUES cell: a term, or null for UNDEF.
	 *
	 * @return array<string,mixed>|null
	 */
	private function dataValue(): ?array {
		if ($this->tokens->accept(value: 'UNDEF') === true) {
			return null;
		}

		return $this->term();
	}//end dataValue()

	/**
	 * Triples up to an end token, for a CONSTRUCT template.
	 *
	 * @param string $end The closing punctuation.
	 *
	 * @return list<array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,mixed>}>
	 */
	private function triplesUntil(string $end): array {
		$triples = [];
		while ($this->tokens->accept(value: $end) === false) {
			$triples = array_merge($triples, $this->triplesBlock());
			$this->tokens->accept(value: '.');
		}

		return $triples;
	}//end triplesUntil()

	/**
	 * Triples sharing subjects, separated by `.`, until something that is not a triple.
	 *
	 * @return list<array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,mixed>}>
	 */
	private function triplesBlock(): array {
		$triples = [];
		do {
			$triples = array_merge($triples, $this->triplesSameSubject());
		} while ($this->tokens->accept(value: '.') === true && $this->startsTriples() === true);

		return $triples;
	}//end triplesBlock()

	/**
	 * A subject with its property list: `s p o, o ; p o`.
	 *
	 * @return list<array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,mixed>}>
	 */
	private function triplesSameSubject(): array {
		$triples = [];
		$subject = $this->node(triples: $triples);
		if ($this->tokens->sees(value: '.') === true || $this->tokens->sees(value: '}') === true) {
			if (($subject['anonymous'] ?? false) === true) {
				return $triples;
			}
		}

		return array_merge($triples, $this->propertyList(subject: $subject));
	}//end triplesSameSubject()

	/**
	 * `verb objects (; verb objects?)*` for one subject; the first verb is required.
	 *
	 * @param array<string,mixed> $subject The subject term.
	 *
	 * @return list<array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,mixed>}>
	 */
	private function propertyList(array $subject): array {
		$triples = [];
		$first   = true;
		do {
			if ($first === false && $this->endsPropertyList() === true) {
				continue;
			}

			$first   = false;
			$this->objectList(edge: [self::plain(term: $subject), $this->verb()], triples: $triples);
		} while ($this->tokens->accept(value: ';') === true);

		return $triples;
	}//end propertyList()

	/**
	 * `object (, object)*` for one subject and verb, added to the triples.
	 *
	 * @param array{0: array<string,mixed>, 1: array<string,mixed>} $edge    The subject and the verb.
	 * @param list<array<int,array<string,mixed>>>                  $triples The triples so far, extended in place.
	 *
	 * @return void
	 */
	private function objectList(array $edge, array &$triples): void {
		do {
			$object    = $this->node(triples: $triples, role: 'object');
			$triples[] = [$edge[0], $edge[1], self::plain(term: $object)];
		} while ($this->tokens->accept(value: ',') === true);
	}//end objectList()

	/**
	 * Whether the current token ends a property list (or is an empty `;` step).
	 *
	 * @return bool
	 */
	private function endsPropertyList(): bool {
		foreach ([';', '.', '}', ']'] as $end) {
			if ($this->tokens->sees(value: $end) === true) {
				return true;
			}
		}

		return false;
	}//end endsPropertyList()

	/**
	 * A predicate: a variable, an IRI or `a`; a property path is refused here (task A.2b).
	 *
	 * @return array<string,mixed>
	 */
	private function verb(): array {
		$verb = $this->plainVerb();
		foreach (['/', '|', '*', '+', '?'] as $pathOperator) {
			if ($this->tokens->sees(value: $pathOperator) === true) {
				throw $this->tokens->error(expected: 'object (a property path is parsed from task A.2b on)');
			}
		}

		return $verb;
	}//end verb()

	/**
	 * `a`, a variable or an IRI as a predicate.
	 *
	 * @return array<string,mixed>
	 */
	private function plainVerb(): array {
		$token = $this->tokens->peek();
		if ($token->type === TokenType::KEYWORD && $token->value === 'a') {
			$this->tokens->next();
			return ['type' => 'iri', 'value' => self::RDF_TYPE];
		}

		if ($this->startsVarOrIri() === false) {
			throw $this->tokens->error(expected: 'predicate');
		}

		return $this->varOrIri();
	}//end plainVerb()

	/**
	 * A subject or object: a term or a blank node property list `[ p o ]`.
	 *
	 * @param list<array<int,array<string,mixed>>> $triples Triples of nested property lists, extended in place.
	 * @param string                               $role    `subject` or `object`, for the error.
	 *
	 * @return array<string,mixed>
	 */
	private function node(array &$triples, string $role='subject'): array {
		if ($this->tokens->accept(value: '[') === false) {
			if ($this->startsTerm() === false) {
				throw $this->tokens->error(expected: $role);
			}

			return $this->term();
		}

		return $this->anonymousNode(triples: $triples);
	}//end node()

	/**
	 * A fresh blank node for `[]` or `[ p o ]`, its `[` already taken.
	 *
	 * @param list<array<int,array<string,mixed>>> $triples Triples of its property list, extended in place.
	 *
	 * @return array<string,mixed>
	 */
	private function anonymousNode(array &$triples): array {
		$node = ['type' => 'bnode', 'value' => 'anon:'.(++$this->fresh)];
		if ($this->tokens->accept(value: ']') === true) {
			// `[]` is a plain blank node: as a subject it still needs a predicate.
			return $node;
		}

		$triples = array_merge($triples, $this->propertyList(subject: $node));
		$this->tokens->expect(value: ']');
		$node['anonymous'] = true;

		return $node;
	}//end anonymousNode()

	/**
	 * A FILTER or HAVING constraint: a bracketted expression or a call.
	 *
	 * @return array<string,mixed>
	 */
	private function constraint(): array {
		if ($this->tokens->sees(value: '(') === true) {
			return $this->bracketted();
		}

		return $this->primary();
	}//end constraint()

	/**
	 * `( expression )`.
	 *
	 * @return array<string,mixed>
	 */
	private function bracketted(): array {
		$this->tokens->expect(value: '(');
		$expression = $this->expression();
		$this->tokens->expect(value: ')');

		return $expression;
	}//end bracketted()

	/**
	 * An expression: `||` over `&&` over relational over additive over multiplicative over unary.
	 *
	 * @return array<string,mixed>
	 */
	private function expression(): array {
		$left = $this->conjunctionExpression();
		while ($this->tokens->accept(value: '||') === true) {
			$left = ['op' => '||', 'args' => [$left, $this->conjunctionExpression()]];
		}

		return $left;
	}//end expression()

	/**
	 * `&&` over relational expressions.
	 *
	 * @return array<string,mixed>
	 */
	private function conjunctionExpression(): array {
		$left = $this->relational();
		while ($this->tokens->accept(value: '&&') === true) {
			$left = ['op' => '&&', 'args' => [$left, $this->relational()]];
		}

		return $left;
	}//end conjunctionExpression()

	/**
	 * A comparison, IN or NOT IN, or a bare additive expression.
	 *
	 * @return array<string,mixed>
	 */
	private function relational(): array {
		$left     = $this->additive();
		$operator = $this->relationalOperator();
		if ($operator === null) {
			return $left;
		}

		if ($operator === 'in' || $operator === 'notin') {
			return ['op' => $operator, 'args' => [$left, ...$this->argumentList()]];
		}

		return ['op' => $operator, 'args' => [$left, $this->additive()]];
	}//end relational()

	/**
	 * Take a comparison operator, IN or NOT IN.
	 *
	 * @return string|null The operator (`in` and `notin` for the two lists), or null.
	 */
	private function relationalOperator(): ?string {
		foreach (self::RELATIONAL as $operator) {
			if ($this->tokens->accept(value: $operator) === true) {
				return $operator;
			}
		}

		return $this->membershipOperator();
	}//end relationalOperator()

	/**
	 * Take IN or NOT IN.
	 *
	 * @return string|null `in`, `notin`, or null.
	 */
	private function membershipOperator(): ?string {
		if ($this->tokens->accept(value: 'IN') === true) {
			return 'in';
		}

		if ($this->tokens->sees(value: 'NOT') === true && $this->tokens->peek(ahead: 1)->value === 'IN') {
			$this->tokens->next();
			$this->tokens->next();
			return 'notin';
		}

		return null;
	}//end membershipOperator()

	/**
	 * `+` and `-` over multiplicative expressions.
	 *
	 * @return array<string,mixed>
	 */
	private function additive(): array {
		$left = $this->multiplicative();
		while ($this->tokens->sees(value: '+') === true || $this->tokens->sees(value: '-') === true) {
			$operator = $this->tokens->next()->value;
			$left     = ['op' => $operator, 'args' => [$left, $this->multiplicative()]];
		}

		return $left;
	}//end additive()

	/**
	 * `*` and `/` over unary expressions.
	 *
	 * @return array<string,mixed>
	 */
	private function multiplicative(): array {
		$left = $this->unary();
		while ($this->tokens->sees(value: '*') === true || $this->tokens->sees(value: '/') === true) {
			$operator = $this->tokens->next()->value;
			$left     = ['op' => $operator, 'args' => [$left, $this->unary()]];
		}

		return $left;
	}//end multiplicative()

	/**
	 * `!`, unary `+` and unary `-`.
	 *
	 * @return array<string,mixed>
	 */
	private function unary(): array {
		foreach (['!' => 'not', '-' => 'negate', '+' => 'plus'] as $operator => $name) {
			if ($this->tokens->accept(value: $operator) === true) {
				return ['op' => $name, 'args' => [$this->unary()]];
			}
		}

		return $this->primary();
	}//end unary()

	/**
	 * A bracketted expression, a call, EXISTS, an aggregate, a term or a function IRI.
	 *
	 * @return array<string,mixed>
	 */
	private function primary(): array {
		if ($this->tokens->sees(value: '(') === true) {
			return $this->bracketted();
		}

		if ($this->startsCall() === true) {
			return $this->call();
		}

		$term = $this->term();
		if ($term['type'] === 'iri' && $this->tokens->sees(value: '(') === true) {
			return ['op' => 'function', 'iri' => $term['value'], 'args' => $this->argumentList()];
		}

		return $term;
	}//end primary()

	/**
	 * Whether the current token is a keyword that starts a call (any keyword but true and false).
	 *
	 * @return bool
	 */
	private function startsCall(): bool {
		$token = $this->tokens->peek();

		return ($token->type === TokenType::KEYWORD && in_array($token->value, ['TRUE', 'FALSE'], true) === false);
	}//end startsCall()

	/**
	 * A built-in call, an aggregate, or EXISTS / NOT EXISTS.
	 *
	 * @return array<string,mixed>
	 */
	private function call(): array {
		$name   = $this->tokens->next()->value;
		$exists = $this->existsOperator(name: $name);
		if ($exists !== null) {
			return ['op' => $exists, 'pattern' => $this->groupGraphPattern()];
		}

		if (in_array($name, self::AGGREGATES, true) === true) {
			return $this->aggregate(name: $name);
		}

		if ($this->tokens->sees(value: '(') === false) {
			throw $this->tokens->error(expected: '(');
		}

		return ['op' => 'call', 'name' => $name, 'args' => $this->argumentList()];
	}//end call()

	/**
	 * `exists` for EXISTS, `notexists` for NOT EXISTS (taking EXISTS), else null.
	 *
	 * @param string $name The keyword just taken.
	 *
	 * @return string|null
	 */
	private function existsOperator(string $name): ?string {
		if ($name === 'EXISTS') {
			return 'exists';
		}

		if ($name === 'NOT' && $this->tokens->accept(value: 'EXISTS') === true) {
			return 'notexists';
		}

		return null;
	}//end existsOperator()

	/**
	 * An aggregate: `COUNT(DISTINCT? * | expr)`, `GROUP_CONCAT(expr ; SEPARATOR = "x")` and the others.
	 *
	 * @param string $name The aggregate's name.
	 *
	 * @return array<string,mixed>
	 */
	private function aggregate(string $name): array {
		$this->aggregated = true;
		$this->tokens->expect(value: '(');
		$distinct  = $this->tokens->accept(value: 'DISTINCT');
		$arguments = [];
		if ($name !== 'COUNT' || $this->tokens->accept(value: '*') === false) {
			$arguments[] = $this->expression();
		}

		$aggregate = ['op' => 'aggregate', 'name' => $name, 'distinct' => $distinct, 'args' => $arguments];
		if ($this->tokens->accept(value: ';') === true) {
			$aggregate['separator'] = $this->separator();
		}

		$this->tokens->expect(value: ')');
		return $aggregate;
	}//end aggregate()

	/**
	 * `SEPARATOR = "x"` of a GROUP_CONCAT, its `;` already taken.
	 *
	 * @return string
	 */
	private function separator(): string {
		$this->tokens->expect(value: 'SEPARATOR');
		$this->tokens->expect(value: '=');

		return $this->term()['value'];
	}//end separator()

	/**
	 * `( expression, ... )`, possibly empty.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function argumentList(): array {
		$this->tokens->expect(value: '(');
		$arguments = [];
		if ($this->tokens->accept(value: ')') === true) {
			return $arguments;
		}

		$this->tokens->accept(value: 'DISTINCT');
		do {
			$arguments[] = $this->expression();
		} while ($this->tokens->accept(value: ',') === true);

		$this->tokens->expect(value: ')');
		return $arguments;
	}//end argumentList()

	/**
	 * A term: variable, IRI, prefixed name, blank node, literal or boolean.
	 *
	 * @return array<string,mixed>
	 */
	private function term(): array {
		$type = $this->tokens->peek()->type;
		if ($type === TokenType::VARIABLE || $type === TokenType::BNODE) {
			return ['type' => ['variable' => 'var', 'bnode' => 'bnode'][$type->value], 'value' => $this->tokens->next()->value];
		}

		return match ($type) {
			TokenType::IRI, TokenType::PNAME => $this->iri(),
			TokenType::STRING => $this->literal(),
			TokenType::INTEGER, TokenType::DECIMAL, TokenType::DOUBLE => $this->numeric(sign: ''),
			default => $this->otherTerm(),
		};
	}//end term()

	/**
	 * A boolean or a signed number, else a syntax error.
	 *
	 * @return array<string,mixed>
	 */
	private function otherTerm(): array {
		$token = $this->tokens->peek();
		if ($token->type === TokenType::KEYWORD && in_array($token->value, ['TRUE', 'FALSE'], true) === true) {
			$this->tokens->next();
			return ['type' => 'literal', 'value' => strtolower($token->value), 'datatype' => self::XSD.'boolean'];
		}

		if ($this->startsSignedNumber() === true) {
			return $this->numeric(sign: $this->tokens->next()->value);
		}

		throw $this->tokens->error(expected: 'term');
	}//end otherTerm()

	/**
	 * A number as a typed literal.
	 *
	 * @param string $sign `-`, `+` or empty.
	 *
	 * @return array<string,mixed>
	 */
	private function numeric(string $sign): array {
		$token = $this->tokens->next();

		return ['type' => 'literal', 'value' => $sign.$token->value, 'datatype' => self::XSD.$token->type->value];
	}//end numeric()

	/**
	 * A string with an optional language tag or `^^` datatype.
	 *
	 * @return array<string,mixed>
	 */
	private function literal(): array {
		$literal = ['type' => 'literal', 'value' => $this->tokens->next()->value];
		if ($this->tokens->peek()->type === TokenType::LANGTAG) {
			$literal['lang'] = strtolower($this->tokens->next()->value);
			return $literal;
		}

		if ($this->tokens->accept(value: '^^') === true) {
			$literal['datatype'] = $this->iri()['value'];
		}

		return $literal;
	}//end literal()

	/**
	 * An IRI or a prefixed name, expanded.
	 *
	 * @return array{type: string, value: string}
	 */
	private function iri(): array {
		$token = $this->tokens->peek();
		if ($token->type === TokenType::IRI) {
			return ['type' => 'iri', 'value' => $this->iriToken()];
		}

		if ($token->type !== TokenType::PNAME) {
			throw $this->tokens->error(expected: 'IRI');
		}

		return ['type' => 'iri', 'value' => $this->expandedName(name: $token->value)];
	}//end iri()

	/**
	 * A prefixed name as the IRI its declared prefix stands for; the name's token is taken.
	 *
	 * @param string $name The prefixed name.
	 *
	 * @return string
	 */
	private function expandedName(string $name): string {
		$prefix = substr($name, 0, (int) strpos($name, ':') + 1);
		if (isset($this->prefixes[$prefix]) === false) {
			throw $this->tokens->error(expected: sprintf("a declared prefix ('%s' is not declared)", $prefix));
		}

		$this->tokens->next();
		return $this->prefixes[$prefix].stripslashes(substr($name, strlen($prefix)));
	}//end expandedName()

	/**
	 * The value of an IRI token.
	 *
	 * @return string
	 */
	private function iriToken(): string {
		if ($this->tokens->peek()->type !== TokenType::IRI) {
			throw $this->tokens->error(expected: 'IRI');
		}

		return $this->tokens->next()->value;
	}//end iriToken()

	/**
	 * A variable or an IRI.
	 *
	 * @return array<string,mixed>
	 */
	private function varOrIri(): array {
		if ($this->tokens->peek()->type === TokenType::VARIABLE) {
			return ['type' => 'var', 'value' => $this->tokens->next()->value];
		}

		return $this->iri();
	}//end varOrIri()

	/**
	 * A variable's name.
	 *
	 * @return string
	 */
	private function variableName(): string {
		if ($this->tokens->peek()->type !== TokenType::VARIABLE) {
			throw $this->tokens->error(expected: 'variable');
		}

		return $this->tokens->next()->value;
	}//end variableName()

	/**
	 * Whether the current token starts a variable or an IRI.
	 *
	 * @return bool
	 */
	private function startsVarOrIri(): bool {
		return in_array($this->tokens->peek()->type, [TokenType::VARIABLE, TokenType::IRI, TokenType::PNAME], true);
	}//end startsVarOrIri()

	/**
	 * Whether the current token starts a term.
	 *
	 * @return bool
	 */
	private function startsTerm(): bool {
		$types = [
			TokenType::VARIABLE, TokenType::IRI, TokenType::PNAME, TokenType::BNODE,
			TokenType::STRING, TokenType::INTEGER, TokenType::DECIMAL, TokenType::DOUBLE,
		];

		if (in_array($this->tokens->peek()->type, $types, true) === true) {
			return true;
		}

		if ($this->tokens->sees(value: 'TRUE') === true || $this->tokens->sees(value: 'FALSE') === true) {
			return true;
		}

		return $this->startsSignedNumber();
	}//end startsTerm()

	/**
	 * Whether the current token is `-` or `+` before a number.
	 *
	 * @return bool
	 */
	private function startsSignedNumber(): bool {
		if ($this->tokens->sees(value: '-') === false && $this->tokens->sees(value: '+') === false) {
			return false;
		}

		return in_array($this->tokens->peek(ahead: 1)->type, [TokenType::INTEGER, TokenType::DECIMAL, TokenType::DOUBLE], true);
	}//end startsTerm()

	/**
	 * Whether the current token starts a triple.
	 *
	 * @return bool
	 */
	private function startsTriples(): bool {
		return ($this->startsTerm() === true || $this->tokens->sees(value: '[') === true);
	}//end startsTriples()

	/**
	 * Whether the current token starts a GROUP BY, HAVING or ORDER BY condition.
	 *
	 * @return bool
	 */
	private function startsCondition(): bool {
		$token = $this->tokens->peek();
		if ($token->type === TokenType::KEYWORD) {
			return in_array($token->value, ['LIMIT', 'OFFSET', 'ORDER', 'HAVING', 'VALUES', 'ASC', 'DESC'], true) === false;
		}

		return ($this->tokens->sees(value: '(') === true || $this->startsVarOrIri() === true);
	}//end startsCondition()

	/**
	 * Whether the current token is ASC or DESC.
	 *
	 * @return bool
	 */
	private function startsDirection(): bool {
		return ($this->tokens->sees(value: 'ASC') === true || $this->tokens->sees(value: 'DESC') === true);
	}//end startsDirection()

	/**
	 * Join two patterns; an empty BGP is the identity, adjacent BGPs merge.
	 *
	 * @param array<string,mixed> $left  The pattern so far.
	 * @param array<string,mixed> $right The next pattern.
	 *
	 * @return array<string,mixed>
	 */
	private static function join(array $left, array $right): array {
		if ($left['op'] === 'bgp' && $left['triples'] === []) {
			return $right;
		}

		if ($left['op'] === 'bgp' && $right['op'] === 'bgp') {
			return ['op' => 'bgp', 'triples' => array_merge($left['triples'], $right['triples'])];
		}

		return ['op' => 'join', 'args' => [$left, $right]];
	}//end join()

	/**
	 * OPTIONAL: a left join, its own filter lifted into the join condition.
	 *
	 * @param array<string,mixed> $left  The pattern so far.
	 * @param array<string,mixed> $right The optional pattern.
	 *
	 * @return array<string,mixed>
	 */
	private static function leftJoin(array $left, array $right): array {
		$condition = null;
		if ($right['op'] === 'filter') {
			$condition = $right['expr'];
			$right     = $right['pattern'];
		}

		return ['op' => 'leftjoin', 'args' => [$left, $right], 'expr' => $condition];
	}//end leftJoin()

	/**
	 * Several constraints as one `&&` expression.
	 *
	 * @param list<array<string,mixed>> $expressions At least one expression.
	 *
	 * @return array<string,mixed>
	 */
	private static function conjunction(array $expressions): array {
		$result = $expressions[0];
		foreach (array_slice($expressions, 1) as $expression) {
			$result = ['op' => '&&', 'args' => [$result, $expression]];
		}

		return $result;
	}//end conjunction()

	/**
	 * A term without the parser's bookkeeping keys.
	 *
	 * @param array<string,mixed> $term The term.
	 *
	 * @return array<string,mixed>
	 */
	private static function plain(array $term): array {
		unset($term['anonymous']);

		return $term;
	}//end plain()
}//end class
