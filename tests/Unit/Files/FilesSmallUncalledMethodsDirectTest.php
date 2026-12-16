<?php

/**
 * Direct calls of the small public lib/Files methods no test called by name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Files
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

use OCA\OpenRegister\Files\Repair\MoveObjectFilesToOpenRegisterAccount;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandler;
use OCA\OpenRegister\Files\Service\File\ObjectFolderResponder;
use OCA\OpenRegister\Files\Service\File\OfficeSessionService;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\NlPatternSet;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

/**
 * OoxmlPartNames::resolve, NlPatternSet::getCode, the repair step's name, the office availability check,
 * the no-upload answer and the ownership handler's current user.
 */
class FilesSmallUncalledMethodsDirectTest extends TestCase {

	/**
	 * Relationship targets and where they land in the package.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function relationshipTargets(): array {
		return [
			'sibling of the part'          => ['word/document.xml', 'media/image1.png', 'word/media/image1.png'],
			'up one folder'                => ['ppt/slides/slide1.xml', '../media/image2.png', 'ppt/media/image2.png'],
			'absolute from the root'       => ['ppt/slides/slide1.xml', '/ppt/notesSlides/notesSlide1.xml', 'ppt/notesSlides/notesSlide1.xml'],
			'part at the package root'     => ['[Content_Types].xml', 'docProps/core.xml', 'docProps/core.xml'],
			'dot and empty segments'       => ['xl/workbook.xml', './worksheets//sheet1.xml', 'xl/worksheets/sheet1.xml'],
			'above the root stays at root' => ['xl/workbook.xml', '../../x.xml', 'x.xml'],
		];
	}//end relationshipTargets()

	/**
	 * @param string $source   The part holding the relationship.
	 * @param string $target   The relationship's target.
	 * @param string $resolved The package path it names.
	 *
	 * @return void
	 */
	#[DataProvider('relationshipTargets')]
	public function testARelationshipTargetResolvesAgainstItsSourcePart(string $source, string $target, string $resolved): void {
		$this->assertSame($resolved, OoxmlPartNames::resolve($source, $target));
	}//end testARelationshipTargetResolvesAgainstItsSourcePart()

	public function testTheDutchPatternSetNamesItsJurisdiction(): void {
		$this->assertSame('nl', (new NlPatternSet())->getCode());
	}//end testTheDutchPatternSetNamesItsJurisdiction()

	public function testTheRepairStepSaysWhatItDoes(): void {
		$step = (new ReflectionClass(MoveObjectFilesToOpenRegisterAccount::class))->newInstanceWithoutConstructor();

		$this->assertSame('Move object files into the OpenRegister account', $step->getName());
	}//end testTheRepairStepSaysWhatItDoes()

	/**
	 * An office session service over the given app manager.
	 *
	 * @param IAppManager $apps The app manager.
	 *
	 * @return OfficeSessionService
	 */
	private function office(IAppManager $apps): OfficeSessionService {
		$service = (new ReflectionClass(OfficeSessionService::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(OfficeSessionService::class, 'appManager'))->setValue($service, $apps);

		return $service;
	}//end office()

	public function testOfficeIsAvailableWhenRichdocumentsIsEnabledForAnyone(): void {
		$on = $this->createMock(IAppManager::class);
		$on->expects($this->once())->method('isEnabledForAnyone')->with('richdocuments')->willReturn(true);
		$off = $this->createMock(IAppManager::class);
		$off->method('isEnabledForAnyone')->willReturn(false);

		$this->assertTrue($this->office($on)->isAvailable());
		$this->assertFalse($this->office($off)->isAvailable());
	}//end testOfficeIsAvailableWhenRichdocumentsIsEnabledForAnyone()

	public function testOfficeIsUnavailableWhenTheAppCheckFails(): void {
		$broken = $this->createMock(IAppManager::class);
		$broken->method('isEnabledForAnyone')->willThrowException(new RuntimeException('app store down'));

		$this->assertFalse($this->office($broken)->isAvailable());
	}//end testOfficeIsUnavailableWhenTheAppCheckFails()

	public function testNoUploadIsABadRequestInTheReadersLanguage(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')->with('No file was uploaded')->willReturn('Er is geen bestand geüpload');

		$response = (new ObjectFolderResponder(l10n: $l10n, logger: new NullLogger()))->noUpload();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Er is geen bestand geüpload'], $response->getData());
	}//end testNoUploadIsABadRequestInTheReadersLanguage()

	public function testTheOwnershipHandlersCurrentUserIsTheSessionsUser(): void {
		$user    = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);

		$handler = (new ReflectionClass(FileOwnershipHandler::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(FileOwnershipHandler::class, 'userSession'))->setValue($handler, $session);

		$this->assertSame($user, $handler->getCurrentUser());
		$this->assertNull($handler->getCurrentUser());
	}//end testTheOwnershipHandlersCurrentUserIsTheSessionsUser()
}//end class
