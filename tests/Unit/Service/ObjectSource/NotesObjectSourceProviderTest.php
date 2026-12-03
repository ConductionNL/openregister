<?php

/**
 * Unit tests for NotesObjectSourceProvider (the `nc-note` virtual schema).
 *
 * Covers:
 *  - findAll() projects the acting user's comments on OpenRegister objects
 *  - a note on an object the reader cannot read is absent
 *  - the link is the app's deep link, else OpenRegister's own object page
 *  - search over message and object title; no user means no notes
 *  - find() refuses a non-numeric id; isEnabled() follows the comments app
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/my-notes-virtual-schema/specs/my-notes-virtual-schema/spec.md#requirement-a-reader-lists-their-own-notes-on-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DeepLinkRegistryServiceInterface;
use OCA\OpenRegister\Service\ObjectSource\NotesObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\OptionalAppBridge;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Test class for NotesObjectSourceProvider.
 */
class NotesObjectSourceProviderTest extends TestCase {

	/**
	 * Comment rows the stubbed database returns.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * Whether the database was queried.
	 *
	 * @var bool
	 */
	private bool $queried = false;

	/**
	 * Build the provider.
	 *
	 * @param string|null $userId   The acting user, or null for none.
	 * @param string|null $deepLink What the deep-link registry answers.
	 * @param bool        $comments Whether the comments app is installed.
	 *
	 * @return NotesObjectSourceProvider The provider under test.
	 */
	private function provider(?string $userId = 'wouter', ?string $deepLink = 'https://nc.test/apps/dossiq/#/zaken/obj-a', bool $comments = true): NotesObjectSourceProvider {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturnCallback(fn () => $this->rows);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('1=1');
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'addOrderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeQuery')->willReturnCallback(function () use ($result) {
			$this->queried = true;
			return $result;
		});
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$session = $this->createMock(IUserSession::class);
		if ($userId === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$session->method('getUser')->willReturn($user);
		}

		$register = new Register();
		$register->setId(4);
		$register->setSlug('voorbeeldzaken');
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('zaak');
		$object = new ObjectEntity();
		$object->setUuid('obj-a');
		$object->setName('Kamervragen Wdto');
		$object->setObject(['title' => 'Kamervragen Wdto']);

		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->method('findAcrossAllSources')->willReturnCallback(
			static function (string|int $identifier) use ($object, $register, $schema): array {
				if ($identifier !== 'obj-a') {
					throw new DoesNotExistException('not readable');
				}

				return ['object' => $object, 'register' => $register, 'schema' => $schema];
			}
		);

		$deepLinks = $this->createMock(DeepLinkRegistryServiceInterface::class);
		$deepLinks->method('resolveUrl')->willReturn($deepLink);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://nc.test/apps/openregister/objects/voorbeeldzaken/zaak/obj-a');

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app === 'comments' && $comments);

		return new NotesObjectSourceProvider(
			db: $db,
			userSession: $session,
			objects: $objects,
			deepLinks: $deepLinks,
			urls: $urls,
			app: new OptionalAppBridge(appManager: $appManager, container: $this->createMock(ContainerInterface::class), logger: new NullLogger()),
		);
	}//end provider()

	/**
	 * The bound register and schema of the `nc-note` virtual schema.
	 *
	 * @return SourcedTable The source.
	 */
	private function source(): SourcedTable {
		$register = new Register();
		$register->setId(90);
		$schema = new Schema();
		$schema->setId(91);
		return new SourcedTable(new RegisterSchema($register, $schema));
	}//end source()

	/**
	 * Two notes: one on a readable object, one on an object the reader lost.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->rows = [
			['id' => '17', 'message' => 'Bel Daan over de beantwoording', 'object_id' => 'obj-a', 'creation_timestamp' => '2026-12-03 09:15:00'],
			['id' => '12', 'message' => 'Geheim dossier', 'object_id' => 'obj-hidden', 'creation_timestamp' => '2026-12-02 16:00:00'],
		];
	}//end setUp()

	/**
	 * The reader's note is projected with its object's title and link.
	 *
	 * @return void
	 */
	public function testListsTheReadersNotesWithTheirObject(): void {
		$objects = $this->provider()->findAll($this->source());

		$this->assertCount(1, $objects);
		$this->assertSame('17', $objects[0]->getUuid());
		$this->assertSame('Bel Daan over de beantwoording', $objects[0]->getName());
		$this->assertSame(
			[
				'id'          => '17',
				'message'     => 'Bel Daan over de beantwoording',
				'objectUuid'  => 'obj-a',
				'objectTitle' => 'Kamervragen Wdto',
				'register'    => 'voorbeeldzaken',
				'schema'      => 'zaak',
				'objectUrl'   => 'https://nc.test/apps/dossiq/#/zaken/obj-a',
				'created'     => '2026-12-03T09:15:00+00:00',
			],
			$objects[0]->getObject()
		);
	}//end testListsTheReadersNotesWithTheirObject()

	/**
	 * Without an app deep link the note links to OpenRegister's object page.
	 *
	 * @return void
	 */
	public function testFallsBackToOpenRegistersObjectPage(): void {
		$objects = $this->provider(deepLink: null)->findAll($this->source());

		$this->assertSame('https://nc.test/apps/openregister/objects/voorbeeldzaken/zaak/obj-a', $objects[0]->getObject()['objectUrl']);
	}//end testFallsBackToOpenRegistersObjectPage()

	/**
	 * Search matches the message or the object title, case-insensitively.
	 *
	 * @return void
	 */
	public function testSearchesMessageAndObjectTitle(): void {
		$provider = $this->provider();

		$this->assertCount(1, $provider->findAll($this->source(), ['_search' => 'WDTO']));
		$this->assertCount(1, $provider->findAll($this->source(), ['_search' => 'daan']));
		$this->assertCount(0, $provider->findAll($this->source(), ['_search' => 'geheim']));
		$this->assertSame(1, $provider->count($this->source()));
	}//end testSearchesMessageAndObjectTitle()

	/**
	 * Without an acting user there are no notes and nothing is queried.
	 *
	 * @return void
	 */
	public function testNoUserNoNotes(): void {
		$this->assertSame([], $this->provider(userId: null)->findAll($this->source()));
		$this->assertFalse($this->queried);
	}//end testNoUserNoNotes()

	/**
	 * find() returns the note by id, and nothing for a non-numeric id.
	 *
	 * @return void
	 */
	public function testFindByNoteId(): void {
		$provider = $this->provider();
		$this->assertSame('Bel Daan over de beantwoording', $provider->find($this->source(), '17')?->getObject()['message']);
		$this->assertNull($provider->find($this->source(), 'obj-a'));
	}//end testFindByNoteId()

	/**
	 * A note on an object the reader cannot read is absent from find() too.
	 *
	 * @return void
	 */
	public function testFindHidesANoteOnAnUnreadableObject(): void {
		$this->rows = [$this->rows[1]];
		$this->assertNull($this->provider()->find($this->source(), '12'));
	}//end testFindHidesANoteOnAnUnreadableObject()

	/**
	 * The provider follows the comments app.
	 *
	 * @return void
	 */
	public function testEnabledWithTheCommentsApp(): void {
		$this->assertSame('notes-source', $this->provider()->getId());
		$this->assertTrue($this->provider()->isEnabled());
		$this->assertFalse($this->provider(comments: false)->isEnabled());
	}//end testEnabledWithTheCommentsApp()
}//end class
