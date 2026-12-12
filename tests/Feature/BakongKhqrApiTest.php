<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BakongKhqrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BakongKhqrApiTest extends TestCase
{
    use RefreshDatabase;

    private Role $studentRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studentRole = Role::create([
            'name' => 'student',
            'description' => 'Student',
        ]);
    }

    private function createStudent(string $email): User
    {
        return User::create([
            'name' => explode('@', $email)[0],
            'email' => $email,
            'password' => Hash::make('Password123!'),
            'role_id' => $this->studentRole->id,
        ]);
    }

    public function test_student_can_generate_valid_emvco_bakong_khqr_in_usd_and_khr(): void
    {
        $student = $this->createStudent('khqr.student@example.com');
        $otherStudent = $this->createStudent('other.student@example.com');

        $application = Application::create([
            'user_id' => $student->id,
            'reference_number' => 'APP-2026-77001',
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_DRAFT,
            'payment_amount' => 15.00,
        ]);

        // Another student cannot access this application's KHQR
        Sanctum::actingAs($otherStudent);
        $this->getJson("/api/v1/applications/{$application->id}/khqr")
            ->assertForbidden();

        // Owner generates USD KHQR
        Sanctum::actingAs($student);
        $usdRes = $this->getJson("/api/v1/applications/{$application->id}/khqr?currency=USD")
            ->assertOk()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.formatted_amount', '15.00')
            ->assertJsonPath('data.bill_number', 'APP-2026-77001');

        $qrUsd = (string) $usdRes->json('data.qr_string');
        $this->assertStringStartsWith('000201010212', $qrUsd);
        $this->assertStringContainsString('5303840', $qrUsd); // ISO 840 = USD
        $this->assertStringContainsString('540515.00', $qrUsd);
        $this->assertStringContainsString('APP-2026-77001', $qrUsd);
        $this->assertSame(md5($qrUsd), $usdRes->json('data.md5'));

        // Verify EMVCo CRC-16/CCITT-FALSE checksum
        $service = app(BakongKhqrService::class);
        $expectedCrc = $service->crc16CcittFalse(substr($qrUsd, 0, -4));
        $this->assertSame($expectedCrc, substr($qrUsd, -4));

        // Owner generates KHR KHQR
        $khrRes = $this->getJson("/api/v1/applications/{$application->id}/khqr?currency=KHR")
            ->assertOk()
            ->assertJsonPath('data.currency', 'KHR')
            ->assertJsonPath('data.formatted_amount', '60,000');

        $qrKhr = (string) $khrRes->json('data.qr_string');
        $this->assertStringContainsString('5303116', $qrKhr); // ISO 116 = KHR
        $this->assertStringContainsString('540560000', $qrKhr);
    }

    public function test_bakong_live_verification_auto_marks_payment_verified(): void
    {
        config()->set('bakong.api_token', 'test-bakong-jwt-token');
        config()->set('bakong.api_base_url', 'https://api-bakong.nbc.gov.kh/v1');

        Http::fake([
            'https://api-bakong.nbc.gov.kh/v1/check_transaction_by_md5' => Http::response([
                'responseCode' => 0,
                'responseMessage' => 'Success',
                'data' => [
                    'hash' => 'BAKONG-TXN-889922',
                    'amount' => 15.00,
                    'currency' => 'USD',
                ],
            ], 200),
        ]);

        $student = $this->createStudent('khqr.live@example.com');
        $application = Application::create([
            'user_id' => $student->id,
            'reference_number' => 'APP-2026-77002',
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_DRAFT,
            'payment_amount' => 15.00,
        ]);

        Sanctum::actingAs($student);

        $md5 = md5('sample-khqr-payload');

        $this->postJson("/api/v1/applications/{$application->id}/khqr/verify", [
            'md5' => $md5,
        ])
            ->assertOk()
            ->assertJsonPath('data.paid', true)
            ->assertJsonPath('data.transaction_hash', 'BAKONG-TXN-889922')
            ->assertJsonPath('data.application.payment_status', Application::PAYMENT_VERIFIED);

        $fresh = $application->fresh();
        $this->assertSame(Application::PAYMENT_VERIFIED, $fresh->payment_status);
        $this->assertSame('bakong_khqr', $fresh->payment_method);
        $this->assertSame('BAKONG-TXN-889922', $fresh->payment_reference);
    }

    public function test_bakong_khqr_reflects_dynamic_admin_system_settings(): void
    {
        SystemSetting::updateOrCreate(['key' => 'bakong_account_id'], ['value' => ['val' => 'custom_uni@aba']]);
        SystemSetting::updateOrCreate(['key' => 'bakong_merchant_name'], ['value' => ['val' => 'CUSTOM UNI PORTAL']]);
        SystemSetting::updateOrCreate(['key' => 'bakong_default_fee_usd'], ['value' => ['val' => 25.50]]);
        SystemSetting::updateOrCreate(['key' => 'bakong_khr_rate'], ['value' => ['val' => 4100]]);
        SystemSetting::updateOrCreate(['key' => 'bakong_qr_ttl_minutes'], ['value' => ['val' => 15]]);

        $student = $this->createStudent('khqr.dynamic@example.com');
        $application = Application::create([
            'user_id' => $student->id,
            'reference_number' => 'APP-2026-77003',
            'academic_year' => '2026-2027',
            'status' => Application::STATUS_DRAFT,
        ]);

        Sanctum::actingAs($student);

        $res = $this->getJson("/api/v1/applications/{$application->id}/khqr?currency=USD")
            ->assertOk()
            ->assertJsonPath('data.bakong_account_id', 'custom_uni@aba')
            ->assertJsonPath('data.merchant_name', 'CUSTOM UNI PORTAL')
            ->assertJsonPath('data.fee_usd', 25.5)
            ->assertJsonPath('data.fee_khr', 104550)
            ->assertJsonPath('data.ttl_seconds', 900);

        $qr = (string) $res->json('data.qr_string');
        $this->assertStringContainsString('custom_uni@aba', $qr);
        $this->assertStringContainsString('CUSTOM UNI PORTAL', $qr);
        $this->assertStringContainsString('540525.50', $qr);
    }
}
