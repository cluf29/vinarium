<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Tests\Unit\Service;

use OCA\Vinarium\Exception\UpstreamUnavailableException;
use OCA\Vinarium\Exception\ValidationException;
use OCA\Vinarium\Service\BarcodeLookupService;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BarcodeLookupServiceTest extends TestCase {
	private IAppManager&MockObject $appManager;

	protected function setUp(): void {
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appManager->method('getAppVersion')->with('vinarium_app')->willReturn('0.9.0');
	}

	private function serviceForResponse(int $status, ?string $body): BarcodeLookupService {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturn($response);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		return new BarcodeLookupService($clientService, $this->appManager);
	}

	public function testFoundProductMapsNameFirstBrandCategoriesColourAndHttpsImage(): void {
		$body = json_encode([
			'code' => '7612345678901',
			'status' => 1,
			'status_verbose' => 'product found',
			'product' => [
				'product_name' => '  Château Rouge  ',
				'brands' => ' Maison A, Maison B ',
				'categories' => 'Red wines, Wines',
				'categories_tags' => ['en:red-wines', 'en:wines'],
				'image_front_url' => 'https://images.openfoodfacts.org/images/products/x/front.jpg',
				'code' => '7612345678901',
			],
		], JSON_THROW_ON_ERROR);

		$result = $this->serviceForResponse(200, $body)->lookup('7612345678901');

		$this->assertSame([
			'found' => true,
			'name' => 'Château Rouge',
			'brands' => 'Maison A',
			'categories' => ['Red wines, Wines', 'en:red-wines', 'en:wines'],
			'color' => 'red',
			'imageUrl' => 'https://images.openfoodfacts.org/images/products/x/front.jpg',
			'code' => '7612345678901',
		], $result);
	}

	public function testRequestsHttpsOpenFoodFactsWithLimitedFieldsUserAgentAndTimeout(): void {
		$capturedUrl = null;
		$capturedOptions = null;
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(404);
		$response->method('getBody')->willReturn(null);
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('get')->willReturnCallback(
			function (string $url, array $options) use (&$capturedUrl, &$capturedOptions, $response): IResponse {
				$capturedUrl = $url;
				$capturedOptions = $options;
				return $response;
			},
		);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		$service = new BarcodeLookupService($clientService, $this->appManager);

		$service->lookup(' 7612345678901 ');

		$this->assertSame(
			'https://world.openfoodfacts.org/api/v2/product/7612345678901.json'
			. '?fields=product_name,brands,categories,categories_tags,image_front_url,code,status',
			$capturedUrl,
		);
		$this->assertSame('application/json', $capturedOptions['headers']['Accept']);
		$this->assertSame(
			'Vinarium/0.9.0 (Nextcloud; https://github.com/cluf29/vinarium)',
			$capturedOptions['headers']['User-Agent'],
		);
		$this->assertSame(10, $capturedOptions['timeout']);
		$this->assertSame(10, $capturedOptions['connect_timeout']);
		$this->assertFalse($capturedOptions['http_errors']);
		$this->assertFalse($capturedOptions['allow_redirects']);
	}

	public function testStatusZeroAndHttp404AreNotFoundWithoutError(): void {
		$statusZero = $this->serviceForResponse(
			200,
			'{"status":0,"status_verbose":"no code or invalid code"}',
		)->lookup('7612345678901');
		$this->assertFalse($statusZero['found']);
		$this->assertSame('7612345678901', $statusZero['code']);
		$this->assertNull($statusZero['name']);
		$this->assertNull($statusZero['brands']);
		$this->assertSame([], $statusZero['categories']);
		$this->assertNull($statusZero['color']);
		$this->assertNull($statusZero['imageUrl']);

		$notFound = $this->serviceForResponse(404, null)->lookup('7612345678901');
		$this->assertFalse($notFound['found']);
		$this->assertSame('7612345678901', $notFound['code']);
	}

	public function testMissingProductFieldsMapToNullsWithoutInventingValues(): void {
		$result = $this->serviceForResponse(
			200,
			'{"status":1,"product":{"product_name":"   ","brands":" , ","image_front_url":""}}',
		)->lookup('7612345678901');
		$this->assertTrue($result['found']);
		$this->assertNull($result['name']);
		$this->assertNull($result['brands']);
		$this->assertSame([], $result['categories']);
		$this->assertNull($result['color']);
		$this->assertNull($result['imageUrl']);

		$empty = $this->serviceForResponse(200, '{"status":1,"product":{}}')->lookup('7612345678901');
		$this->assertTrue($empty['found']);
		$this->assertNull($empty['name']);
		$this->assertNull($empty['brands']);
		$this->assertNull($empty['color']);
		$this->assertNull($empty['imageUrl']);
	}

	public function testNonHttpsImageUrlsAreIgnored(): void {
		$urls = [
			'http://images.openfoodfacts.org/front.jpg',
			'//images.openfoodfacts.org/front.jpg',
			'ftp://images.openfoodfacts.org/front.jpg',
			'https://',
			'https://example.com/a b.jpg',
			'https://images.openfoodfacts.org/' . str_repeat('a', 2049),
		];
		foreach ($urls as $url) {
			$body = json_encode([
				'status' => 1,
				'product' => ['image_front_url' => $url],
			], JSON_THROW_ON_ERROR);
			$result = $this->serviceForResponse(200, $body)->lookup('7612345678901');
			$this->assertNull($result['imageUrl'], $url);
		}

		$body = json_encode([
			'status' => 1,
			'product' => ['image_front_url' => 'https://images.openfoodfacts.org/front.jpg'],
		], JSON_THROW_ON_ERROR);
		$result = $this->serviceForResponse(200, $body)->lookup('7612345678901');
		$this->assertSame('https://images.openfoodfacts.org/front.jpg', $result['imageUrl']);
	}

	public function testColoursAreSuggestedFromWineCategoriesOnly(): void {
		$this->assertSame('red', BarcodeLookupService::colorFromCategories(['en:red-wines']));
		$this->assertSame('white', BarcodeLookupService::colorFromCategories(['en:white-wines']));
		$this->assertSame('rose', BarcodeLookupService::colorFromCategories(['fr:vins-rosés']));
		$this->assertSame('sparkling', BarcodeLookupService::colorFromCategories(['en:champagnes', 'en:sparkling-wines']));
		$this->assertSame('dessert', BarcodeLookupService::colorFromCategories(['en:dessert-wines']));
		$this->assertSame('fortified', BarcodeLookupService::colorFromCategories(['en:fortified-wines', 'en:port-wines']));
		$this->assertNull(BarcodeLookupService::colorFromCategories(['en:desserts', 'en:spreads']));
		$this->assertNull(BarcodeLookupService::colorFromCategories([]));
	}

	public function testLongProductNameAndBrandAreCappedToNameLimit(): void {
		$body = json_encode([
			'status' => 1,
			'product' => [
				'product_name' => str_repeat('x', 275),
				'brands' => ' , ' . str_repeat('y', 275) . ', Second',
			],
		], JSON_THROW_ON_ERROR);

		$result = $this->serviceForResponse(200, $body)->lookup('7612345678901');

		$this->assertSame(255, mb_strlen((string)$result['name']));
		$this->assertSame(255, mb_strlen((string)$result['brands']));
	}

	/** @dataProvider invalidCodeProvider */
	public function testInvalidCodesAreRejectedWithoutHttpCall(string $code): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->never())->method('get');
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		$service = new BarcodeLookupService($clientService, $this->appManager);

		$this->expectException(ValidationException::class);
		$service->lookup($code);
	}

	/** @return array<string, array{string}> */
	public static function invalidCodeProvider(): array {
		return [
			'empty' => [''],
			'too short' => ['1234567'],
			'length 9' => ['123456789'],
			'length 11' => ['12345678901'],
			'too long' => ['123456789012345'],
			'letters' => ['76123456789a'],
			'internal space' => ['7612 34567890'],
		];
	}

	public function testSupportedCodeLengthsAreAccepted(): void {
		foreach (['12345678', '123456789012', '1234567890123', '12345678901234'] as $code) {
			$result = $this->serviceForResponse(404, null)->lookup($code);
			$this->assertFalse($result['found']);
			$this->assertSame($code, $result['code']);
		}
	}

	/** @dataProvider upstreamFailureProvider */
	public function testUpstreamFailuresThrowCleanException(int $status, ?string $body): void {
		$this->expectException(UpstreamUnavailableException::class);
		$this->serviceForResponse($status, $body)->lookup('7612345678901');
	}

	/** @return array<string, array{int, ?string}> */
	public static function upstreamFailureProvider(): array {
		return [
			'server error' => [500, 'oops'],
			'rate limited' => [429, null],
			'redirect' => [301, ''],
			'malformed json' => [200, 'not json'],
			'missing product' => [200, '{"status":1}'],
			'product not object' => [200, '{"status":1,"product":"nope"}'],
			'product list' => [200, '{"status":1,"product":[1,2]}'],
			'oversized body' => [200, str_repeat('x', 512 * 1024 + 1)],
		];
	}

	public function testNetworkFailureThrowsCleanException(): void {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new \RuntimeException('timeout'));
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		$service = new BarcodeLookupService($clientService, $this->appManager);

		$this->expectException(UpstreamUnavailableException::class);
		$service->lookup('7612345678901');
	}
}
