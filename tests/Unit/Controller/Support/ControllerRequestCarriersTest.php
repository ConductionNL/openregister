<?php

/**
 * Seven controller support classes that no test named: the caller's admin
 * check, a property conversion, a bulk translation, a coded-options
 * request, a purge request, a JSON-RPC error and an object export
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AdminGroupMembership;
use OCA\OpenRegister\Controller\Support\BulkTranslation;
use OCA\OpenRegister\Controller\Support\CodedOptionsRequest;
use OCA\OpenRegister\Controller\Support\ObjectExport;
use OCA\OpenRegister\Controller\Support\PropertyConversionChange;
use OCA\OpenRegister\Controller\Support\PurgeRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\Controller\Support\JsonRpcError;
use OCA\OpenRegister\Service\Deletion\DeletionWindowInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclaration;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each class tested on its own rather than through the controller that
 * builds it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ControllerRequestCarriersTest extends TestCase {

	/**
	 * The caller is an administrator only when signed in and in the admin
	 * group.
	 *
	 * @return void
	 */
	public function testTheCallerIsAdminOnlyWhenInTheAdminGroup(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$signedIn = $this->createMock(IUserSession::class);
		$signedIn->method('getUser')->willReturn($user);
		$anonymous = $this->createMock(IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'beheerder');

		$this->assertTrue(AdminGroupMembership::ofCaller($signedIn, $groups));
		$this->assertFalse(AdminGroupMembership::ofCaller($anonymous, $groups));
	}//end testTheCallerIsAdminOnlyWhenInTheAdminGroup()

	/**
	 * A property conversion publishes property, from and to, not the schema.
	 *
	 * @return void
	 */
	public function testAPropertyConversionPublishesItsChange(): void {
		$change = new PropertyConversionChange(9, 'bedrag', 'string', 'number');

		$this->assertSame(['property' => 'bedrag', 'from' => 'string', 'to' => 'number'], $change->toArray());
		$this->assertSame(9, $change->schemaId);
	}//end testAPropertyConversionPublishesItsChange()

	/**
	 * Language pairs with the languages a bulk translation needs.
	 *
	 * @return array<string, array{0: ?string, 1: ?string, 2: bool}>
	 */
	public static function languagePairs(): array {
		return [
			'both given'   => ['nl', 'en', false],
			'no source'    => [null, 'en', true],
			'empty source' => ['', 'en', true],
			'no target'    => ['nl', null, true],
			'empty target' => ['nl', '', true],
		];
	}//end languagePairs()

	/**
	 * A bulk translation misses its languages when either is absent or empty.
	 *
	 * @param string|null $from    Source language.
	 * @param string|null $to      Target language.
	 * @param bool        $missing Whether it is missing a language.
	 *
	 * @return void
	 */
	#[DataProvider('languagePairs')]
	public function testABulkTranslationNeedsBothLanguages(?string $from, ?string $to, bool $missing): void {
		$this->assertSame($missing, (new BulkTranslation($from, $to, null))->languagesMissing());
	}//end testABulkTranslationNeedsBothLanguages()

	/**
	 * A coded-options request answers with property, scheme and language.
	 *
	 * @return void
	 */
	public function testACodedOptionsRequestNamesItsScheme(): void {
		$request = new CodedOptionsRequest(new CodedPropertyDeclaration('https://example.org/zaaktypen'), 'zaaktype', 'nl');

		$this->assertSame(
			['property' => 'zaaktype', 'scheme' => 'https://example.org/zaaktypen', 'language' => 'nl'],
			$request->envelope()
		);
	}//end testACodedOptionsRequestNamesItsScheme()

	/**
	 * A purge is refused only while a deletion window is still open and the
	 * caller does not force it.
	 *
	 * @return void
	 */
	public function testAPurgeIsRefusedOnlyInAnOpenWindowWithoutForce(): void {
		$open = $this->createMock(DeletionWindowInterface::class);
		$open->method('hasLapsed')->willReturn(false);
		$lapsed = $this->createMock(DeletionWindowInterface::class);
		$lapsed->method('hasLapsed')->willReturn(true);
		$object = new ObjectEntity();

		$this->assertTrue((new PurgeRequest($object, null, $open, false))->windowRefuses());
		$this->assertFalse((new PurgeRequest($object, null, $open, true))->windowRefuses());
		$this->assertFalse((new PurgeRequest($object, null, $lapsed, false))->windowRefuses());
		$this->assertFalse((new PurgeRequest($object, null, null, false))->windowRefuses());
	}//end testAPurgeIsRefusedOnlyInAnOpenWindowWithoutForce()

	/**
	 * A JSON-RPC error answers HTTP 200 with the request id and the error in
	 * the JSON-RPC 2.0 shape.
	 *
	 * @return void
	 */
	public function testAJsonRpcErrorUsesTheJsonRpcShape(): void {
		$response = (new JsonRpcError(-32601, 'Method not found'))->responseFor(7);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['jsonrpc' => '2.0', 'id' => 7, 'error' => ['code' => -32601, 'message' => 'Method not found']],
			$response->getData()
		);
	}//end testAJsonRpcErrorUsesTheJsonRpcShape()

	/**
	 * Export formats with the extension and content type of the download.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function exportFormats(): array {
		return [
			'csv'   => ['csv', 'csv', 'text/csv'],
			'tsv'   => ['tsv', 'tsv', 'text/tab-separated-values; charset=utf-8'],
			'json'  => ['json', 'json', 'application/json'],
			'xml'   => ['xml', 'xml', 'application/xml; charset=utf-8'],
			'pdf'   => ['pdf', 'pdf', 'application/pdf'],
			'excel' => ['excel', 'xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
			'ods'   => ['ods', 'ods', 'application/vnd.oasis.opendocument.spreadsheet'],
		];
	}//end exportFormats()

	/**
	 * An export downloads under its base name with the format's extension
	 * and content type.
	 *
	 * @param string $format      The requested format.
	 * @param string $extension   The file extension.
	 * @param string $contentType The content type.
	 *
	 * @return void
	 */
	#[DataProvider('exportFormats')]
	public function testAnExportDownloadsWithTheFormatsTypeAndExtension(string $format, string $extension, string $contentType): void {
		$export   = new ObjectExport(new Register(), new Schema(), [], 'zaken-2026-12-05');
		$response = $export->download($format, 'content');

		$this->assertSame($contentType, $response->getHeaders()['Content-Type']);
		$this->assertSame('attachment; filename=zaken-2026-12-05.'.$extension, $response->getHeaders()['Content-Disposition']);
	}//end testAnExportDownloadsWithTheFormatsTypeAndExtension()
}//end class
