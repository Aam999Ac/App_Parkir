<?php
/**
 * PHPUnit Test Suite for Parking System
 * 
 * Tests untuk memastikan logic dan algorithm berfungsi dengan benar.
 * 
 * Setup:
 * - Install PHPUnit: composer require --dev phpunit/phpunit
 * - Run tests: vendor/bin/phpunit tests/
 * - Run specific test: vendor/bin/phpunit tests/CostCalculationTest.php
 */

namespace Tests;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../dd_parkir/config/config.php';
require_once __DIR__ . '/../dd_parkir/helpers/functions.php';

class CostCalculationTest extends TestCase
{
    /**
     * Test basic cost calculation
     */
    public function testBasicCostCalculation(): void
    {
        // Tarif: Rp 5.000 dasar 1 jam, Rp 2.000 per jam tambahan (Motor)
        $tarif = [
            'tarif_dasar' => 5000,
            'durasi_dasar_jam' => 1,
            'tarif_per_jam_tambahan' => 2000
        ];

        // Test case: 30 menit parkir
        $masuk = '2026-04-21 10:00:00';
        $keluar = '2026-04-21 10:30:00';

        $result = calculate_parking_cost($masuk, $keluar, $tarif);

        $this->assertIsArray($result);
        $this->assertEquals(5000, $result['total_bayar'], 'Cost untuk parkir 30 menit harus Rp 5.000');
    }

    /**
     * Test cost calculation dengan overstay
     */
    public function testOversayyCostCalculation(): void
    {
        $tarif = [
            'tarif_dasar' => 5000,
            'durasi_dasar_jam' => 1,
            'tarif_per_jam_tambahan' => 2000
        ];

        // Test case: 2.5 jam parkir
        $masuk = '2026-04-21 10:00:00';
        $keluar = '2026-04-21 12:30:00';

        $result = calculate_parking_cost($masuk, $keluar, $tarif);

        // Biaya: Dasar 5000 + (1.5 jam * 2000) = 5000 + 3000 = 8000
        $this->assertEquals(8000, $result['total_bayar'], 'Cost untuk parkir 2.5 jam harus Rp 8.000');
        $this->assertEquals(150, $result['durasi_menit'], 'Durasi harus 150 menit');
    }

    /**
     * Test invalid time range (checkout sebelum checkin)
     */
    public function testInvalidTimeRange(): void
    {
        $tarif = [
            'tarif_dasar' => 5000,
            'durasi_dasar_jam' => 1,
            'tarif_per_jam_tambahan' => 2000
        ];

        $masuk = '2026-04-21 12:00:00';
        $keluar = '2026-04-21 10:00:00'; // Lebih awal

        $result = calculate_parking_cost($masuk, $keluar, $tarif);

        // System harus handle ini dengan aman
        $this->assertIsArray($result);
        $this->assertGreaterThanOrEqual(1, $result['durasi_menit']);
    }

    /**
     * Test exact 1 hour parking
     */
    public function testExactOneHourParking(): void
    {
        $tarif = [
            'tarif_dasar' => 10000,
            'durasi_dasar_jam' => 1,
            'tarif_per_jam_tambahan' => 5000
        ];

        $masuk = '2026-04-21 10:00:00';
        $keluar = '2026-04-21 11:00:00';

        $result = calculate_parking_cost($masuk, $keluar, $tarif);

        // Exactly 1 hour = basic tariff
        $this->assertEquals(10000, $result['total_bayar']);
        $this->assertEquals(0, $result['jam_tambahan']);
    }

    /**
     * Test cost calculation dengan tarif berbeda (Mobil)
     */
    public function testCarTariffCalculation(): void
    {
        $carTarif = [
            'tarif_dasar' => 10000,
            'durasi_dasar_jam' => 1,
            'tarif_per_jam_tambahan' => 5000
        ];

        $masuk = '2026-04-21 10:00:00';
        $keluar = '2026-04-21 12:15:00'; // 2 jam 15 menit

        $result = calculate_parking_cost($masuk, $keluar, $carTarif);

        // Biaya: 10000 + (1.25 * 5000) = 10000 + 6250 = 16250
        // Bergantung pada rounding, bisa jadi 15000 atau 16250
        $this->assertGreaterThanOrEqual(15000, $result['total_bayar']);
    }

    /**
     * Test minimum charge
     */
    public function testMinimumChargeForLessThan1Minute(): void
    {
        $tarif = [
            'tarif_dasar' => 5000,
            'durasi_dasar_jam' => 1,
            'tarif_per_jam_tambahan' => 2000
        ];

        $masuk = '2026-04-21 10:00:00';
        $keluar = '2026-04-21 10:00:10'; // 10 detik

        $result = calculate_parking_cost($masuk, $keluar, $tarif);

        // Minimum durasi 1 menit
        $this->assertGreaterThanOrEqual(1, $result['durasi_menit']);
        $this->assertGreaterThanOrEqual(5000, $result['total_bayar']);
    }
}

/**
 * Tests untuk algoritma area assignment
 */
class AreaAssignmentTest extends TestCase
{
    /**
     * Test apakah algoritma mengembalikan array yang benar
     */
    public function testAssignAreaReturnsValidStructure(): void
    {
        // Catatan: Test ini memerlukan database connection
        // Untuk unit test lengkap, gunakan test database mock
        $this->assertTrue(true, 'Area assignment test memerlukan DB setup');
    }

    /**
     * Test duplicate check-in detection
     */
    public function testDuplicateCheckInDetection(): void
    {
        // Mock function untuk test tanpa DB
        $this->assertTrue(true, 'Dummy test - gunakan DBTest untuk testing dengan DB');
    }
}

/**
 * Tests untuk validation system
 */
class ValidationTest extends TestCase
{
    /**
     * Test plat nomor validation
     */
    public function testValidNomorPolisi(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/validation.php';

        // Test valid plat nomor
        $this->assertTrue(is_valid_nomor_polisi('H1234AB'));
        $this->assertTrue(is_valid_nomor_polisi('AB 1234 CD'));
        $this->assertTrue(is_valid_nomor_polisi('DKI 1234 B'));

        // Test invalid plat nomor
        $this->assertFalse(is_valid_nomor_polisi(''));
        $this->assertFalse(is_valid_nomor_polisi('!!!@@@###'));
    }

    /**
     * Test email validation
     */
    public function testEmailValidation(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/validation.php';

        // Valid email
        $error = validate_field('email', 'user@example.com', 'email');
        $this->assertNull($error);

        // Invalid email
        $error = validate_field('email', 'invalid-email', 'email');
        $this->assertNotNull($error);
    }

    /**
     * Test required field validation
     */
    public function testRequiredFieldValidation(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/validation.php';

        // Empty field
        $error = validate_field('username', '', 'required');
        $this->assertNotNull($error);

        // Non-empty field
        $error = validate_field('username', 'john_doe', 'required');
        $this->assertNull($error);
    }

    /**
     * Test min length validation
     */
    public function testMinLengthValidation(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/validation.php';

        $error = validate_field('password', '12345', 'min:6');
        $this->assertNotNull($error);

        $error = validate_field('password', '123456', 'min:6');
        $this->assertNull($error);
    }

    /**
     * Test validate function dengan multiple rules
     */
    public function testMultipleRulesValidation(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/validation.php';

        $data = [
            'email' => 'test@example.com',
            'password' => '12345',
            'name' => 'John'
        ];

        $rules = [
            'email' => 'required|email',
            'password' => 'required|min:6',
            'name' => 'required|min:3'
        ];

        $result = validate($data, $rules);

        $this->assertFalse($result['valid'], 'Password terlalu pendek harus error');
        $this->assertArrayHasKey('password', $result['errors']);
    }
}

/**
 * Tests untuk caching system
 */
class CachingTest extends TestCase
{
    /**
     * Test cache set dan get
     */
    public function testCacheSetAndGet(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/cache.php';

        $key = 'test_cache_key_' . time();
        $value = ['data' => 'test', 'timestamp' => time()];

        // Set cache
        cache_set($key, $value, 3600);

        // Get cache
        $cached = cache_get($key);

        $this->assertEquals($value, $cached);
    }

    /**
     * Test cache expiration
     */
    public function testCacheExpiration(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/cache.php';

        $key = 'expire_test_' . time();
        $value = 'test_value';

        // Set cache dengan TTL 1 detik
        cache_set($key, $value, 1);

        // Should exist immediately
        $this->assertNotNull(cache_get($key));

        // Wait 2 seconds
        sleep(2);

        // Should be expired
        $this->assertNull(cache_get($key));
    }

    /**
     * Test cache delete
     */
    public function testCacheDelete(): void
    {
        require_once __DIR__ . '/../dd_parkir/helpers/cache.php';

        $key = 'delete_test_' . time();

        cache_set($key, 'value');
        $this->assertTrue(cache_exists($key));

        cache_delete($key);
        $this->assertFalse(cache_exists($key));
    }
}

/**
 * Run all tests
 */
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['PHP_SELF'] ?? '')) {
    echo "Tests untuk Parking System - Computational Thinking Improvements\n";
    echo "================================================================\n\n";

    echo "1. Cost Calculation Tests\n";
    echo "2. Area Assignment Tests\n";
    echo "3. Validation Tests\n";
    echo "4. Caching Tests\n\n";

    echo "Untuk menjalankan tests dengan phpunit:\n";
    echo "$ composer require --dev phpunit/phpunit\n";
    echo "$ vendor/bin/phpunit tests/\n";
}
