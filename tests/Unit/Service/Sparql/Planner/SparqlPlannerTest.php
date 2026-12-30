<?php

/**
 * Tests of the SPARQL planner: dataset restriction, pattern resolution and access by predicate map.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Planner;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\PredicateMap;
use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\Parser\QueryParser;
use OCA\OpenRegister\Service\Sparql\Planner\PlannedQuery;
use OCA\OpenRegister\Service\Sparql\Planner\PlannerDataset;
use OCA\OpenRegister\Service\Sparql\Planner\PlannerSchema;
use OCA\OpenRegister\Service\Sparql\Planner\SparqlPlanner;
use OCA\OpenRegister\Service\Sparql\Planner\SparqlPlanningException;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Pins REQ-SPQ-002 and REQ-SPQ-006 for task F.1: patterns resolve through the caller's predicate
 * maps to magic-engine scans, and the dataset follows FROM and the route.
 *
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\SparqlPlanner
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\BgpPlanner
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\DatasetRestriction
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\FilterConditions
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\PatternPlan
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\PatternJoins
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\PatternFilters
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\SubjectGroups
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\SubjectGroup
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\ScanCandidate
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\ScanPlanner
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\PlannerDataset
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\PatternBindings
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\PlannedQuery
 * @covers \OCA\OpenRegister\Service\Sparql\Planner\SparqlPlanningException
 */
final class SparqlPlannerTest extends TestCase {

	private const BASE = 'https://or.example/index.php/apps/openregister';

	private const PREFIX = 'PREFIX ex: <http://ex/> ';

	/**
	 * The resolver, with a router that answers like Nextcloud's for `objects.show`.
	 *
	 * @return IriResolver
	 */
	private function iris(): IriResolver {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $parameters): string => self::BASE.'/api/objects/'.implode('/', $parameters)
		);

		return new IriResolver(urlGenerator: $urls);
	}//end iris()

	/**
	 * The dataset: bag/pand and bag/adres, vergunningen/vergunning, hr/medewerker.
	 *
	 * @param bool $salaris Whether the caller may read `salaris` (group hr).
	 *
	 * @return list<PlannerSchema>
	 */
	private static function schemas(bool $salaris=false): array {
		$medewerker = ['http://ex/naam' => 'naam'];
		if ($salaris === true) {
			$medewerker['http://ex/salaris'] = 'salaris';
		}

		return [
			new PlannerSchema(
				table: new SchemaRef(register: 'bag', schema: 'pand'),
				predicates: new PredicateMap(
					typeIri: 'http://ex/Pand',
					columns: ['http://ex/bouwjaar' => 'bouwjaar', 'http://ex/naam' => 'naam', 'http://ex/heeftAdres' => 'heeft_adres']
				)
			),
			new PlannerSchema(
				table: new SchemaRef(register: 'bag', schema: 'adres'),
				predicates: new PredicateMap(typeIri: 'http://ex/Adres', columns: ['http://ex/straat' => 'straat'])
			),
			new PlannerSchema(
				table: new SchemaRef(register: 'vergunningen', schema: 'vergunning'),
				predicates: new PredicateMap(typeIri: 'http://ex/Vergunning', columns: ['http://ex/naam' => 'naam', 'http://ex/betreftPand' => 'betreft_pand'])
			),
			new PlannerSchema(
				table: new SchemaRef(register: 'hr', schema: 'medewerker'),
				predicates: new PredicateMap(typeIri: 'http://ex/Medewerker', columns: $medewerker)
			),
		];
	}//end schemas()

	/**
	 * Parse and plan a query.
	 *
	 * @param string      $query   The SPARQL text, after the `ex:` prefix.
	 * @param bool        $salaris Whether the caller may read `salaris`.
	 * @param string|null $route   The register of a register-scoped route.
	 *
	 * @return PlannedQuery
	 */
	private function plan(string $query, bool $salaris=false, ?string $route=null): PlannedQuery {
		$parsed = (new QueryParser())->parse(text: self::PREFIX.$query);

		return (new SparqlPlanner(iris: $this->iris()))->plan(
			query: $parsed,
			dataset: new PlannerDataset(schemas: self::schemas(salaris: $salaris), routeRegister: $route)
		);
	}//end plan()

	/**
	 * The registers the plan scans.
	 *
	 * @param PlannedQuery $planned The planned query.
	 *
	 * @return list<string>
	 */
	private static function registers(PlannedQuery $planned): array {
		$registers = array_map(static fn (Scan $scan): string => $scan->register.'/'.$scan->schema, $planned->plan->scans());
		sort($registers);

		return $registers;
	}//end registers()

	/**
	 * Scenario "FROM a register": a predicate both registers map is read from bag only.
	 *
	 * @return void
	 */
	public function testFromRestrictsTheDatasetToThatRegister(): void {
		$everywhere = $this->plan(query: 'SELECT ?s WHERE { ?s ex:naam ?n }');
		$this->assertSame(['bag/pand', 'hr/medewerker', 'vergunningen/vergunning'], self::registers(planned: $everywhere));

		$bag = $this->plan(query: 'SELECT ?s FROM <'.self::BASE.'/api/ld/bag> WHERE { ?s ex:naam ?n }');
		$this->assertSame(['bag/pand'], self::registers(planned: $bag));
	}//end testFromRestrictsTheDatasetToThatRegister()

	/**
	 * A register-scoped route keeps its own register, and refuses a FROM of another one.
	 *
	 * @return void
	 */
	public function testTheRouteRestrictsTheDatasetAndRefusesAnotherFrom(): void {
		$routed = $this->plan(query: 'SELECT ?s WHERE { ?s ex:naam ?n }', route: 'vergunningen');
		$this->assertSame(['vergunningen/vergunning'], self::registers(planned: $routed));

		try {
			$this->plan(query: 'SELECT ?s FROM <'.self::BASE.'/api/ld/bag> WHERE { ?s ex:naam ?n }', route: 'vergunningen');
			$this->fail('A FROM of another register on a register route must be refused');
		} catch (SparqlPlanningException $exception) {
			$this->assertSame(SparqlPlanningException::UNKNOWN_GRAPH, $exception->errorCode);
		}
	}//end testTheRouteRestrictsTheDatasetAndRefusesAnotherFrom()

	/**
	 * A FROM that names no register the caller may query is `unknown_graph`.
	 *
	 * @return void
	 */
	public function testAnUnknownGraphIsRefused(): void {
		$this->expectException(SparqlPlanningException::class);
		$this->expectExceptionMessage('unknown_graph');
		$this->plan(query: 'SELECT ?s FROM <'.self::BASE.'/api/ld/intern> WHERE { ?s ex:naam ?n }');
	}//end testAnUnknownGraphIsRefused()

	/**
	 * Scenario "SPARQL and the list endpoint agree": `?s a <type>` is exactly the one scan of that
	 * schema, read through the engine as the list endpoint is, with `?s` on the row's uuid.
	 *
	 * @return void
	 */
	public function testATypePatternIsTheListScanOfThatSchema(): void {
		$planned = $this->plan(query: 'SELECT ?s WHERE { ?s a ex:Pand }');

		$this->assertInstanceOf(Project::class, $planned->plan->root);
		$this->assertInstanceOf(Scan::class, $planned->plan->root->input);
		$this->assertSame(['bag/pand'], self::registers(planned: $planned));
		$this->assertSame('_uuid', $planned->variables['s']->column);
	}//end testATypePatternIsTheListScanOfThatSchema()

	/**
	 * Two patterns on one subject are columns of one scan; a bound object is a filter on its column.
	 *
	 * @return void
	 */
	public function testPatternsOnOneSubjectShareOneScan(): void {
		$planned = $this->plan(query: 'SELECT ?s ?b WHERE { ?s a ex:Pand ; ex:bouwjaar ?b ; ex:naam "De Waag" }');
		$filter  = $planned->plan->root->input;

		$this->assertInstanceOf(Filter::class, $filter);
		$this->assertInstanceOf(Scan::class, $filter->input);
		$this->assertSame(['g0s0.naam' => 'De Waag'], $filter->condition);
		$this->assertSame('g0s0.bouwjaar', $planned->variables['b']->name());
	}//end testPatternsOnOneSubjectShareOneScan()

	/**
	 * The same bound value twice on one property is one condition, not a refusal.
	 *
	 * @return void
	 */
	public function testARepeatedBoundValueIsOneCondition(): void {
		$planned = $this->plan(query: 'SELECT ?s WHERE { ?s a ex:Pand ; ex:naam "De Waag" ; ex:naam "De Waag" }');

		$this->assertSame(['g0s0.naam' => 'De Waag'], $planned->plan->root->input->condition);
	}//end testARepeatedBoundValueIsOneCondition()

	/**
	 * A bound predicate without a type is every schema that maps it, unioned.
	 *
	 * @return void
	 */
	public function testABoundPredicateWithoutATypeUnionsTheSchemasThatMapIt(): void {
		$planned = $this->plan(query: 'SELECT ?s ?n WHERE { ?s ex:naam ?n }');
		$union   = $planned->plan->root->input;

		$this->assertInstanceOf(Union::class, $union);
		$this->assertSame('g0u2', $planned->variables['n']->alias);
		$this->assertSame('naam', $planned->variables['n']->column);
	}//end testABoundPredicateWithoutATypeUnionsTheSchemasThatMapIt()

	/**
	 * A variable in object position of one pattern and subject position of another joins the
	 * relation column to the related row's uuid, across registers.
	 *
	 * @return void
	 */
	public function testASharedVariableJoinsTheRelationColumnToTheRelatedRow(): void {
		$planned = $this->plan(query: 'SELECT ?v ?b WHERE { ?v a ex:Vergunning ; ex:betreftPand ?p . ?p a ex:Pand ; ex:bouwjaar ?b }');
		$join    = $planned->plan->root->input;

		$this->assertInstanceOf(Join::class, $join);
		$this->assertCount(1, $join->pairs);
		$this->assertSame(['g0s0.betreft_pand', 'g1s0._uuid'], [$join->pairs[0][0]->name(), $join->pairs[0][1]->name()]);
		$this->assertSame(['bag/pand', 'vergunningen/vergunning'], self::registers(planned: $planned));
	}//end testASharedVariableJoinsTheRelationColumnToTheRelatedRow()

	/**
	 * Scenario "ASK does not leak": an ASK on one thing scans only that thing's table, filtered on
	 * its uuid, so the engine's row rule decides whether it exists for the caller. The scenario's
	 * `?p ?o` form needs the unpivot scan (X4) and answers `unsupported_feature` until it lands.
	 *
	 * @return void
	 */
	public function testAskOnAThingScansOnlyThatRow(): void {
		$thing   = '<'.self::BASE.'/api/objects/hr/medewerker/u-1>';
		$planned = $this->plan(query: 'ASK { '.$thing.' ex:naam ?n }');
		$filter  = $planned->plan->root;

		$this->assertInstanceOf(Filter::class, $filter);
		$this->assertSame(['g0s0._uuid' => 'u-1'], $filter->condition);
		$this->assertSame(['hr/medewerker'], self::registers(planned: $planned));

		$this->expectException(SparqlPlanningException::class);
		$this->expectExceptionMessage('unsupported_feature');
		$this->plan(query: 'ASK { '.$thing.' ?p ?o }');
	}//end testAskOnAThingScansOnlyThatRow()

	/**
	 * Scenario "Hidden property is invisible to FILTER": without `salaris` in the caller's map the
	 * pattern matches nothing and no statement runs.
	 *
	 * @return void
	 */
	public function testAHiddenPropertyMatchesNothing(): void {
		$planned = $this->plan(query: 'SELECT ?s WHERE { ?s ex:salaris ?x FILTER(?x > 100000) }');

		$this->assertTrue($planned->isEmpty());
	}//end testAHiddenPropertyMatchesNothing()

	/**
	 * Scenario "HR sees the property": with `salaris` in the map the FILTER is a condition on its column.
	 *
	 * @return void
	 */
	public function testAVisiblePropertyIsFilteredOnItsColumn(): void {
		$planned = $this->plan(query: 'SELECT ?s WHERE { ?s ex:salaris ?x FILTER(?x > 100000) }', salaris: true);
		$filter  = $planned->plan->root->input;

		$this->assertInstanceOf(Filter::class, $filter);
		$this->assertSame(['g0s0.salaris' => ['gt' => '100000']], $filter->condition);
		$this->assertSame(['hr/medewerker'], self::registers(planned: $planned));
	}//end testAVisiblePropertyIsFilteredOnItsColumn()

	/**
	 * A literal on the left of a comparison is mirrored; a FILTER on an unbound variable is false.
	 *
	 * @return void
	 */
	public function testFilterComparisonsMirrorAndUnboundVariablesMatchNothing(): void {
		$mirrored = $this->plan(query: 'SELECT ?s WHERE { ?s a ex:Pand ; ex:bouwjaar ?b FILTER(1900 <= ?b && ?b < 1950) }');
		$this->assertSame(['g0s0.bouwjaar' => ['gte' => '1900', 'lt' => '1950']], $mirrored->plan->root->input->condition);

		$unbound = $this->plan(query: 'SELECT ?s WHERE { ?s a ex:Pand FILTER(?nergens > 1) }');
		$this->assertTrue($unbound->isEmpty());
	}//end testFilterComparisonsMirrorAndUnboundVariablesMatchNothing()

	/**
	 * A SELECT list keeps its own order, whatever order the pattern binds in.
	 *
	 * @return void
	 */
	public function testTheProjectionFollowsTheSelectOrder(): void {
		$planned = $this->plan(query: 'SELECT ?b ?s WHERE { ?s a ex:Pand ; ex:bouwjaar ?b }');

		$this->assertSame(['b', 's'], array_keys($planned->variables));
		$this->assertSame(['g0s0.bouwjaar', 'g0s0._uuid'], array_map(static fn ($ref): string => $ref->name(), $planned->plan->root->columns));
	}//end testTheProjectionFollowsTheSelectOrder()

	/**
	 * What the engine cannot run yet is `unsupported_feature`, never a silent wrong answer.
	 *
	 * @return void
	 */
	public function testWhatTheEngineCannotRunYetIsUnsupported(): void {
		$queries = [
			'SELECT ?s WHERE { ?s ?p ?o }',
			'SELECT ?s WHERE { ?s a ?t }',
			'SELECT ?s WHERE { ?s ex:naam ?n . ?s2 ex:naam ?n }',
			'SELECT ?s WHERE { ?s a ex:Pand OPTIONAL { ?s ex:naam ?n } }',
			'SELECT ?s WHERE { ?s a ex:Pand ; ex:naam ?n FILTER(CONTAINS(?n, "W")) }',
			'SELECT ?s WHERE { ?s a ex:Pand ; ex:naam "De Waag" ; ex:naam "Het Pand" }',
		];
		foreach ($queries as $query) {
			try {
				$this->plan(query: $query);
				$this->fail('Expected unsupported_feature for '.$query);
			} catch (SparqlPlanningException $exception) {
				$this->assertSame(SparqlPlanningException::UNSUPPORTED_FEATURE, $exception->errorCode, $query);
			}
		}
	}//end testWhatTheEngineCannotRunYetIsUnsupported()
	/**
	 * FROM NAMED without FROM has an empty default graph; until GRAPH patterns land (F.3) it is
	 * `unsupported_feature`, never a read over every register.
	 *
	 * @return void
	 */
	public function testFromNamedIsUnsupportedUntilGraphPatternsLand(): void {
		foreach (['FROM NAMED <'.self::BASE.'/api/ld/bag>', 'FROM <'.self::BASE.'/api/ld/bag> FROM NAMED <'.self::BASE.'/api/ld/bag>'] as $dataset) {
			try {
				$this->plan(query: 'SELECT ?s '.$dataset.' WHERE { ?s ex:naam ?n }');
				$this->fail('Expected unsupported_feature for '.$dataset);
			} catch (SparqlPlanningException $exception) {
				$this->assertSame(SparqlPlanningException::UNSUPPORTED_FEATURE, $exception->errorCode, $dataset);
			}
		}
	}//end testFromNamedIsUnsupportedUntilGraphPatternsLand()

	/**
	 * A SELECT list that names no variable the pattern binds keeps one solution per match, with
	 * no bindings: no projection of zero columns; under DISTINCT at most one row.
	 *
	 * @return void
	 */
	public function testSelectingOnlyUnboundVariablesKeepsTheRowsWithoutBindings(): void {
		$planned = $this->plan(query: 'SELECT ?z WHERE { ?s a ex:Pand }');

		$this->assertSame([], $planned->variables);
		$this->assertNotInstanceOf(Project::class, $planned->plan->root);
		$this->assertSame(['bag/pand'], self::registers(planned: $planned));

		$distinct = $this->plan(query: 'SELECT DISTINCT ?z WHERE { ?s a ex:Pand }');
		$this->assertSame([], $distinct->variables);
		$this->assertInstanceOf(Slice::class, $distinct->plan->root);
		$this->assertSame(1, $distinct->plan->root->limit);
	}//end testSelectingOnlyUnboundVariablesKeepsTheRowsWithoutBindings()

	/**
	 * A union over schemas that map one predicate to different columns projects each side's own
	 * column, and names the output after the first side, as SQL names a UNION's columns.
	 *
	 * @return void
	 */
	public function testAUnionProjectsEachSidesOwnColumnUnderTheFirstSidesName(): void {
		$schemas = [
			new PlannerSchema(
				table: new SchemaRef(register: 'bag', schema: 'pand'),
				predicates: new PredicateMap(typeIri: 'http://ex/Pand', columns: ['http://ex/naam' => 'naam'])
			),
			new PlannerSchema(
				table: new SchemaRef(register: 'hr', schema: 'medewerker'),
				predicates: new PredicateMap(typeIri: 'http://ex/Medewerker', columns: ['http://ex/naam' => 'volledige_naam'])
			),
		];
		$planned = (new SparqlPlanner(iris: $this->iris()))->plan(
			query: (new QueryParser())->parse(text: self::PREFIX.'SELECT ?s ?n WHERE { ?s ex:naam ?n }'),
			dataset: new PlannerDataset(schemas: $schemas)
		);
		$union   = $planned->plan->root->input;

		$this->assertInstanceOf(Union::class, $union);
		$this->assertSame('naam', $planned->variables['n']->column);
		$this->assertSame(['_uuid', 'naam'], array_map(static fn ($ref): string => $ref->column, $union->left->columns));
		$this->assertSame(['_uuid', 'volledige_naam'], array_map(static fn ($ref): string => $ref->column, $union->right->columns));
	}//end testAUnionProjectsEachSidesOwnColumnUnderTheFirstSidesName()
}//end class
