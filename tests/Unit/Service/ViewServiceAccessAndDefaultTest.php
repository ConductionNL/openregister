<?php

/**
 * ViewServiceAccessAndDefaultTest
 *
 * Who may read a saved view, and the one-default-view-per-user rule on create.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#access-control-on-find-hides-other-users-private-views
 * @spec openspec/specs/zoeken-filteren/spec.md#creating-a-default-view-clears-the-previous-default
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Service\View\ViewAlertDeclarations;
use OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Access control on find() and the default-view invariant on create().
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\ViewService::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlertDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEditApplier::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewPresentationRules::class)]
final class ViewServiceAccessAndDefaultTest extends TestCase {

	/**
	 * The views the mapper holds, by id.
	 *
	 * @var array<int, View>
	 */
	private array $store = [];

	/**
	 * Mapper writes, in order, as "insert" or "update:<id>:<isDefault>".
	 *
	 * @var string[]
	 */
	private array $writes = [];

	/**
	 * A service over an in-memory view store.
	 *
	 * @return ViewService
	 */
	private function service(): ViewService {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('find')->willReturnCallback(
			function (int|string $id): View {
				if (isset($this->store[(int) $id]) === false) {
					throw new DoesNotExistException('no view');
				}

				return $this->store[(int) $id];
			}
		);
		$mapper->method('findAll')->willReturnCallback(
			fn (?string $owner = null): array => array_values(
				array_filter($this->store, fn (View $v): bool => $v->getOwner() === $owner || $v->getIsPublic() === true)
			)
		);
		$mapper->method('insert')->willReturnCallback(
			function (View $view): View {
				$this->writes[] = 'insert';
				$this->store[100] = $view;
				return $view;
			}
		);
		$mapper->method('update')->willReturnCallback(
			function (View $view): View {
				$this->writes[] = 'update:' . $view->getName() . ':' . var_export($view->getIsDefault(), true);
				return $view;
			}
		);

		return new ViewService(viewMapper: $mapper, logger: $this->createMock(LoggerInterface::class), edits: new \OCA\OpenRegister\Search\Service\ViewEditApplier(viewMapper: $mapper, viewAlerts: new ViewAlertDeclarations(), presentationRules: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(schemaMapper: $this->createMock(SchemaMapperInterface::class), objectAccess: new HierarchyOnlyAccess())));
	}//end service()

	/**
	 * Put a view in the store.
	 *
	 * @param int    $id        Its id
	 * @param string $owner     Its owner
	 * @param bool   $isPublic  Whether everyone may read it
	 * @param bool   $isDefault Whether it is its owner's default
	 *
	 * @return View
	 */
	private function stored(int $id, string $owner, bool $isPublic, bool $isDefault = false): View {
		$view = new View();
		$view->setId($id);
		$view->setName('view-' . $id);
		$view->setOwner($owner);
		$view->setIsPublic($isPublic);
		$view->setIsDefault($isDefault);
		$view->setQuery([]);
		$view->setFavoredBy([]);
		$this->store[$id] = $view;
		return $view;
	}//end stored()

	/**
	 * Bob asking for alice's private view gets the not-found answer.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#access-control-on-find-hides-other-users-private-views
	 *
	 * @return void
	 */
	public function testAnotherUsersPrivateViewReadsAsNotFound(): void {
		$this->stored(id: 1, owner: 'alice', isPublic: false);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('View not found or access denied');

		$this->service()->find(id: 1, owner: 'bob');
	}//end testAnotherUsersPrivateViewReadsAsNotFound()

	/**
	 * The owner reads a private view; anyone reads a public one.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#access-control-on-find-hides-other-users-private-views
	 *
	 * @return void
	 */
	public function testTheOwnerOrAPublicViewIsReturned(): void {
		$private = $this->stored(id: 1, owner: 'alice', isPublic: false);
		$public = $this->stored(id: 2, owner: 'alice', isPublic: true);
		$service = $this->service();

		$this->assertSame($private, $service->find(id: 1, owner: 'alice'));
		$this->assertSame($public, $service->find(id: 2, owner: 'bob'));
	}//end testTheOwnerOrAPublicViewIsReturned()

	/**
	 * A new default view unsets the old one first, leaving exactly one default, and nobody favours it yet.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#creating-a-default-view-clears-the-previous-default
	 *
	 * @return void
	 */
	public function testCreatingADefaultViewClearsThePreviousDefault(): void {
		$old = $this->stored(id: 1, owner: 'alice', isPublic: false, isDefault: true);
		$other = $this->stored(id: 2, owner: 'alice', isPublic: false);
		$bobs = $this->stored(id: 3, owner: 'bob', isPublic: true, isDefault: true);

		$created = $this->service()->create(
			new ViewEdit(
				definition: new ViewDefinition(name: 'new', description: '', query: []),
				audience: new ViewAudience(owner: 'alice', isPublic: false, isDefault: true)
			)
		);

		$this->assertSame(['update:view-1:false', 'insert'], $this->writes);
		$this->assertFalse($old->getIsDefault());
		$this->assertFalse($other->getIsDefault());
		$this->assertTrue($bobs->getIsDefault(), 'another owner\'s default is not touched');
		$this->assertTrue($created->getIsDefault());
		$this->assertSame([], $created->getFavoredBy());

		$alicesDefaults = array_filter(
			$this->store,
			fn (View $v): bool => $v->getOwner() === 'alice' && $v->getIsDefault() === true
		);
		$this->assertCount(1, $alicesDefaults);
	}//end testCreatingADefaultViewClearsThePreviousDefault()

	/**
	 * A view that is not a default leaves the existing default alone.
	 *
	 * @return void
	 */
	public function testANonDefaultViewLeavesTheDefaultAlone(): void {
		$old = $this->stored(id: 1, owner: 'alice', isPublic: false, isDefault: true);

		$this->service()->create(
			new ViewEdit(
				definition: new ViewDefinition(name: 'new', description: '', query: []),
				audience: new ViewAudience(owner: 'alice', isPublic: false, isDefault: false)
			)
		);

		$this->assertSame(['insert'], $this->writes);
		$this->assertTrue($old->getIsDefault());
	}//end testANonDefaultViewLeavesTheDefaultAlone()
}//end class
