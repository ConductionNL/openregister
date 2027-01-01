<?php

/**
 * View-based search composition: one view, two views, and a view's term beside the caller's.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Search\Service\StoredViewQueries;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The zoeken-filteren view composition scenarios, each through ViewScopeApplier::apply().
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ViewScopeApplier::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\StoredViewQueries::class)]
final class ViewCompositionScenarioTest extends TestCase {

	/**
	 * An applier whose views are the given stored queries, by id.
	 *
	 * @param array<int, array<string, mixed>> $views Stored view queries by id.
	 *
	 * @return ViewScopeApplier
	 */
	private function applier(array $views): ViewScopeApplier {
		$mapper = $this->createMock(ViewMapper::class);
		$mapper->method('find')->willReturnCallback(
			static function ($id) use ($views): View {
				$view = new View();
				$view->setQuery($views[(int)$id]);

				return $view;
			}
		);

		return new ViewScopeApplier(
			new StoredViewQueries($mapper, $this->createMock(ViewService::class)),
			$this->createMock(LoggerInterface::class)
		);
	}//end applier()

	/**
	 * One view sets the registers, the schemas and its search term.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-apply-a-single-view-to-a-search
	 *
	 * @return void
	 */
	public function testOneViewSetsRegistersSchemasAndItsTerm(): void {
		$query = $this->applier([1 => ['registers' => [1, 2], 'schemas' => [3, 4], 'searchTerms' => ['overlast']]])->apply([], [1]);

		$this->assertSame([1, 2], $query['@self']['register']);
		$this->assertSame([3, 4], $query['@self']['schema']);
		$this->assertStringContainsString('overlast', $query['_search']);
	}//end testOneViewSetsRegistersSchemasAndItsTerm()

	/**
	 * Two views' registers add up, each once.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-combine-multiple-views
	 *
	 * @return void
	 */
	public function testTwoViewsAddTheirRegistersUp(): void {
		$query = $this->applier([1 => ['registers' => [1]], 2 => ['registers' => [2, 3]]])->apply([], [1, 2]);

		$this->assertSame([1, 2, 3], $query['@self']['register']);
	}//end testTwoViewsAddTheirRegistersUp()

	/**
	 * The caller's typed term and the view's term are joined with a space.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-view-with-search-terms-merged-into-existing-search
	 *
	 * @return void
	 */
	public function testAViewTermJoinsTheTypedTerm(): void {
		$query = $this->applier([1 => ['registers' => [1], 'searchTerms' => ['overlast']]])->apply(['_search' => 'centrum'], [1]);

		$this->assertSame('centrum overlast', $query['_search']);
	}//end testAViewTermJoinsTheTypedTerm()
}//end class
