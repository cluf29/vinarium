<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Service;

use OCA\Vinarium\AppInfo\Application;
use OCA\Vinarium\Exception\UpstreamUnavailableException;
use OCA\Vinarium\Exception\ValidationException;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;

/**
 * Explicit, user-triggered Open Food Facts lookup by barcode.
 *
 * Only HTTPS requests to the fixed world.openfoodfacts.org host are made. The
 * validated barcode is the only data sent; the barcode and response body are
 * never logged. Mapping follows the companion Android client: first brand,
 * colour heuristic from wine categories, HTTPS-only image URL.
 */
class BarcodeLookupService {

	public const BASE_URL = 'https://world.openfoodfacts.org';
	public const TIMEOUT = 10;

	private const PRODUCT_FIELDS = 'product_name,brands,categories,categories_tags,image_front_url,code,status';
	private const ALLOWED_CODE_LENGTHS = [8, 12, 13, 14];
	private const MAX_JSON_BYTES = 512 * 1024;
	private const MAX_IMAGE_URL_LENGTH = 2048;

	public function __construct(
		private readonly IClientService $clientService,
		private readonly IAppManager $appManager,
	) {
	}

	/**
	 * Looks up a barcode on Open Food Facts.
	 *
	 * @return array{found: bool, name: ?string, brands: ?string, categories: list<string>, color: ?string, imageUrl: ?string, code: string}
	 * @throws ValidationException when the code is not a supported barcode
	 * @throws UpstreamUnavailableException when Open Food Facts cannot be queried
	 */
	public function lookup(string $code): array {
		$code = trim($code);
		if (!self::isValidCode($code)) {
			throw new ValidationException('Invalid barcode (expected 8, 12, 13 or 14 digits)');
		}

		try {
			$response = $this->clientService->newClient()->get(self::productUrl($code), [
				'headers' => [
					'Accept' => 'application/json',
					'User-Agent' => $this->userAgent(),
				],
				'timeout' => self::TIMEOUT,
				'connect_timeout' => self::TIMEOUT,
				'http_errors' => false,
				// No redirects: the target host is fixed and HTTPS-only.
				'allow_redirects' => false,
			]);
		} catch (\Throwable) {
			throw new UpstreamUnavailableException('Open Food Facts unavailable');
		}

		$status = $response->getStatusCode();
		if ($status === 404) {
			return self::notFound($code);
		}
		if ($status < 200 || $status >= 300) {
			throw new UpstreamUnavailableException('Open Food Facts unavailable');
		}

		$body = $response->getBody();
		if (!is_string($body) || strlen($body) > self::MAX_JSON_BYTES) {
			throw new UpstreamUnavailableException('Invalid Open Food Facts response');
		}

		return $this->parseResponse($body, $code);
	}

	/**
	 * @return array{found: bool, name: ?string, brands: ?string, categories: list<string>, color: ?string, imageUrl: ?string, code: string}
	 */
	private function parseResponse(string $body, string $code): array {
		$data = json_decode($body, true);
		if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
			throw new UpstreamUnavailableException('Invalid Open Food Facts response');
		}

		$status = $data['status'] ?? 0;
		if (!is_numeric($status) || (int)$status !== 1) {
			return self::notFound($code);
		}

		$product = $data['product'] ?? null;
		if (!is_array($product) || ($product !== [] && array_is_list($product))) {
			throw new UpstreamUnavailableException('Invalid Open Food Facts response');
		}

		$name = self::cleanText($product['product_name'] ?? null);
		$brands = self::firstBrand($product['brands'] ?? null);
		$categories = self::categories($product);

		return [
			'found' => true,
			'name' => $name,
			'brands' => $brands,
			'categories' => $categories,
			'color' => self::colorFromCategories($categories),
			'imageUrl' => self::httpsUrlOrNull($product['image_front_url'] ?? null),
			'code' => $code,
		];
	}

	/**
	 * @return array{found: bool, name: null, brands: null, categories: list<string>, color: null, imageUrl: null, code: string}
	 */
	private static function notFound(string $code): array {
		return [
			'found' => false,
			'name' => null,
			'brands' => null,
			'categories' => [],
			'color' => null,
			'imageUrl' => null,
			'code' => $code,
		];
	}

	private static function isValidCode(string $code): bool {
		return in_array(strlen($code), self::ALLOWED_CODE_LENGTHS, true) && ctype_digit($code);
	}

	private static function productUrl(string $code): string {
		return self::BASE_URL . '/api/v2/product/' . rawurlencode($code) . '.json?fields=' . self::PRODUCT_FIELDS;
	}

	private function userAgent(): string {
		return sprintf(
			'Vinarium/%s (Nextcloud; https://github.com/cluf29/vinarium)',
			$this->appManager->getAppVersion(Application::APP_ID),
		);
	}

	/**
	 * @param array<array-key, mixed> $product
	 * @return list<string>
	 */
	private static function categories(array $product): array {
		$categories = [];
		$raw = $product['categories'] ?? null;
		if (is_string($raw)) {
			$trimmed = trim($raw);
			if ($trimmed !== '') {
				$categories[] = $trimmed;
			}
		}
		$tags = $product['categories_tags'] ?? null;
		if (is_array($tags)) {
			foreach ($tags as $tag) {
				if (!is_string($tag)) {
					continue;
				}
				$trimmed = trim($tag);
				if ($trimmed !== '') {
					$categories[] = $trimmed;
				}
			}
		}
		return $categories;
	}

	/**
	 * Suggests a wine colour from Open Food Facts categories only. Same
	 * precedence and vocabulary as the Android client.
	 *
	 * @param list<string> $categories
	 */
	public static function colorFromCategories(array $categories): ?string {
		if ($categories === []) {
			return null;
		}
		$text = mb_strtolower(str_replace(['-', '_'], ' ', implode(' | ', $categories)));
		$containsAny = static function (array $terms) use ($text): bool {
			foreach ($terms as $term) {
				if (str_contains($text, $term)) {
					return true;
				}
			}
			return false;
		};

		if ($containsAny([
			'sparkling', 'champagne', 'cremant', 'crémant', 'prosecco', 'cava',
			'spumante', 'mousseux', 'pétillant', 'petillant', 'sekt',
		])) {
			return 'sparkling';
		}
		if ($containsAny([
			'fortified', 'port wine', 'sherry', 'xérès', 'xeres', 'madeira', 'madère',
			'marsala', 'vin doux naturel', 'vins doux naturels', 'banyuls', 'maury',
		])) {
			return 'fortified';
		}
		if ($containsAny([
			'dessert wine', 'liquoreux', 'sauternes', 'monbazillac', 'tokaji',
			'vin de liqueur', 'vins de liqueur',
		])) {
			return 'dessert';
		}
		if ($containsAny([
			'rosé', 'rose wine', 'rose wines', 'vin rosé', 'vin rose',
			'vins rosés', 'vins roses', 'rosado', 'rosada', 'rosato',
		])) {
			return 'rose';
		}
		if ($containsAny([
			'red wine', 'red wines', 'vin rouge', 'vins rouges', 'rotwein',
			'vino rosso', 'vino tinto',
		])) {
			return 'red';
		}
		if ($containsAny([
			'white wine', 'white wines', 'vin blanc', 'vins blancs', 'weisswein',
			'weißwein', 'vino bianco', 'vino blanco',
		])) {
			return 'white';
		}
		return null;
	}

	private static function cleanText(mixed $value): ?string {
		if (!is_string($value)) {
			return null;
		}
		$trimmed = trim($value);
		if ($trimmed === '') {
			return null;
		}
		return mb_substr($trimmed, 0, FieldLimits::NAME);
	}

	private static function firstBrand(mixed $value): ?string {
		if (!is_string($value)) {
			return null;
		}
		foreach (explode(',', $value) as $part) {
			$trimmed = trim($part);
			if ($trimmed !== '') {
				return mb_substr($trimmed, 0, FieldLimits::NAME);
			}
		}
		return null;
	}

	private static function httpsUrlOrNull(mixed $raw): ?string {
		if (!is_string($raw)) {
			return null;
		}
		$value = trim($raw);
		if ($value === '' || strlen($value) > self::MAX_IMAGE_URL_LENGTH) {
			return null;
		}
		if (preg_match('/[\s\x00-\x1F\x7F]/', $value) === 1) {
			return null;
		}
		$parts = parse_url($value);
		if (!is_array($parts)) {
			return null;
		}
		$scheme = strtolower((string)($parts['scheme'] ?? ''));
		$host = $parts['host'] ?? null;
		if ($scheme !== 'https' || !is_string($host) || trim($host) === '') {
			return null;
		}
		return $value;
	}
}
