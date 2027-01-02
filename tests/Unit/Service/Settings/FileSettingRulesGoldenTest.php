<?php

/**
 * Golden test for the stored file settings that follow the Files rules.
 *
 * Pins what FileSettingsHandler reads, writes and refuses for the parts of the
 * file settings whose rules Files owns: the archive bounds, the mask forms and
 * the jurisdiction pattern sets. Records the result and every app config write
 * over a set of stored states and phone regions, in
 * fixtures/file-setting-rules-golden.json. Set UPDATE_GOLDEN=1 to rewrite it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Service\Settings\EntityPatternSetSetting;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\RedactionSettingsReader;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(\OCA\OpenRegister\Service\Settings\FileSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ReviewDefaultSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\OpenAnonymiserPasswordStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsForm::class)]
#[CoversClass(\OCA\OpenRegister\Service\Settings\EntityPatternSetSetting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\OfficialsSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileSettingRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ArchiveBounds::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\MaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\JurisdictionPatternSets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Settings\UploadSettingsValues::class)]
class FileSettingRulesGoldenTest extends TestCase {

	private const FIXTURE = __DIR__ . '/fixtures/file-setting-rules-golden.json';

	/**
	 * The keys of the file settings whose rules Files owns, and the key order they are stored in.
	 *
	 * @var string[]
	 */
	private const RULED_KEYS = ['anonymisation', 'archive', 'entityPatternSets'];

	/**
	 * Stored `fileManagement` values.
	 *
	 * @return array<string, string|null>
	 */
	private static function stores(): array {
		return [
			'empty' => null,
			'archive partial' => '{"archive":{"maxMembers":5,"maxDepth":"7"}}',
			'archive wrong' => '{"archive":{"maxMembers":-1,"maxTotalBytes":"x","maxRatio":0,"other":3}}',
			'archive not array' => '{"archive":"text"}',
			'mask forms' => '{"anonymisation":{"maskForms":{"PERSON":{"form":"generalise"},"EMAIL":{"form":"first","n":2},"IBAN":"last:4"}}}',
			'mask forms wrong' => '{"anonymisation":{"maskForms":{"PERSON":{"form":"nope"}}}}',
			'pattern sets' => '{"entityPatternSets":["nl","be",3]}',
			'pattern sets wrong' => '{"entityPatternSets":"nl"}',
		];
	}

	/**
	 * Scenarios: [store, region, call, argument].
	 *
	 * @return array<string, array>
	 */
	public static function scenarios(): array {
		$out = [];
		foreach (array_keys(self::stores()) as $store) {
			foreach (['', 'NL', 'XX'] as $region) {
				$out[$store . ' region ' . $region . ' get'] = [$store, $region, 'getFileSettingsOnly', null];
			}

			$out[$store . ' mask forms'] = [$store, 'NL', 'maskForms', null];
		}

		$updates = [
			'nothing' => [],
			'archive' => ['archive' => ['maxMembers' => 10, 'maxTotalBytes' => 2048, 'maxRatio' => '3', 'maxDepth' => 0]],
			'archive wrong' => ['archive' => ['maxMembers' => 'many', 'other' => 1]],
			'archive null' => ['archive' => null],
			'mask forms' => ['anonymisation' => ['maskForms' => ['PERSON' => ['form' => 'placeholder'], ' email ' => ['form' => 'email-local'], 'IBAN' => ['form' => 'last', 'n' => '4']]]],
			'mask forms empty' => ['anonymisation' => ['maskForms' => []]],
			'mask forms unknown' => ['anonymisation' => ['maskForms' => ['PERSON' => ['form' => 'nope']]]],
			'mask forms n low' => ['anonymisation' => ['maskForms' => ['IBAN' => ['form' => 'last', 'n' => 0]]]],
			'anonymisation without mask forms' => ['anonymisation' => ['confidenceThreshold' => 0.7]],
			'pattern sets' => ['entityPatternSets' => [' NL ', 'nl', 'be']],
			'pattern sets empty' => ['entityPatternSets' => []],
			'pattern sets unknown' => ['entityPatternSets' => ['nl', 'zz']],
			'pattern sets not list' => ['entityPatternSets' => 'nl'],
		];
		foreach (array_keys(self::stores()) as $store) {
			foreach ($updates as $name => $data) {
				$out[$store . ' update ' . $name] = [$store, 'NL', 'updateFileSettingsOnly', $data];
			}
		}

		return $out;
	}

	/**
	 * The handler under test, as the container builds it.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param string     $region    The instance's phone region.
	 *
	 * @return FileSettingsHandler
	 */
	private function handler(IAppConfig $appConfig, string $region): FileSettingsHandler {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(
			fn (string $key, string $default = '') => ($key === 'default_phone_region' ? $region : $default)
		);

		$rules = new FileSettingRules();

		return new FileSettingsHandler($appConfig, null, new EntityPatternSetSetting(config: $config, rules: $rules), $rules);
	}

	/**
	 * The parts of a settings array whose rules Files owns; anything else as given.
	 *
	 * @param mixed $settings The settings, a mask forms map or a refusal.
	 *
	 * @return mixed
	 */
	private static function ruled(mixed $settings): mixed {
		if (is_array($settings) === false || array_key_exists('thrown', $settings) === true || array_key_exists('archive', $settings) === false) {
			return $settings;
		}

		return array_intersect_key($settings, array_flip(self::RULED_KEYS));
	}

	/**
	 * One app config write, a stored `fileManagement` value narrowed to the ruled keys.
	 *
	 * @param array $write The logged write.
	 *
	 * @return array
	 */
	private static function ruledWrite(array $write): array {
		if ($write[0] === 'setValueString' && $write[1] === 'fileManagement') {
			$write[2] = self::ruled(settings: json_decode($write[2], true));
		}

		return $write;
	}

	#[DataProvider('scenarios')]
	public function testStoredFileSettingsGolden(string $store, string $region, string $call, ?array $argument): void {
		$log = [];
		$values = [];
		if (self::stores()[$store] !== null) {
			$values['fileManagement'] = self::stores()[$store];
		}

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use (&$values) {
				return $values[$key] ?? $default;
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false) use (&$log, &$values) {
				$log[] = ['setValueString', $key, $value, $sensitive];
				$values[$key] = $value;
				return true;
			}
		);
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key) use (&$log, &$values) {
				$log[] = ['deleteKey', $key];
				unset($values[$key]);
			}
		);

		$handler = $this->handler(appConfig: $appConfig, region: $region);
		if (method_exists($handler, $call) === false) {
			// The redaction reads moved to their own reader over the same stored settings.
			$handler = new RedactionSettingsReader($appConfig, rules: new FileSettingRules());
		}

		try {
			if ($argument === null) {
				$result = $handler->$call();
			} else {
				$result = $handler->$call($argument);
			}
		} catch (Throwable $e) {
			$result = ['thrown' => get_class($e), 'message' => $e->getMessage()];
		}

		$actual = ['result' => self::ruled(settings: $result), 'writes' => array_map(self::ruledWrite(...), $log)];
		$name = $this->dataName();
		$golden = [];
		if (file_exists(self::FIXTURE) === true) {
			$golden = json_decode((string) file_get_contents(self::FIXTURE), true);
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			$golden[$name] = $actual;
			ksort($golden);
			// One scenario per line, so a changed scenario is one changed line.
			$lines = [];
			foreach ($golden as $key => $entry) {
				$lines[] = "\t" . json_encode($key, JSON_UNESCAPED_SLASHES) . ': ' . json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
			}

			file_put_contents(self::FIXTURE, "{\n" . implode(",\n", $lines) . "\n}\n");
		}

		$this->assertArrayHasKey($name, $golden, 'No golden recorded for ' . $name);
		$this->assertSame($golden[$name], json_decode(json_encode($actual, JSON_PRESERVE_ZERO_FRACTION), true));
	}
}
