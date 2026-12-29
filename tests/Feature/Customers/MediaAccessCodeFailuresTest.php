<?php

namespace Tests\Feature\Customers;

use App\Features\Concerts\Models\Concert;
use App\Features\Customers\Actions\AddCustomerConcertVideo;
use App\Features\Customers\Actions\PruneMediaCodeFailures;
use App\Features\Customers\Models\MediaAccessCodeFailure;
use App\Features\Customers\Services\CustomerPrivacyData;
use App\Features\Customers\Services\MediaCodeFailures;
use App\Features\Studios\Models\Studio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MediaAccessCodeFailuresTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_and_recoverable_legacy_media_codes_ignore_letter_case(): void
    {
        $concert = Concert::factory()->passwordProtected('MiXeD-code')->create();
        $this->assertTrue($concert->passwordMatches('mixed-CODE'));
        $this->assertTrue($concert->passwordMatches(' MIXED-code '));
        $this->assertFalse($concert->passwordMatches('wrong'));
        $concert->update(['access_password_hash' => Hash::make('OldMiXeD'), 'access_password_encrypted' => 'OldMiXeD']);
        $this->assertTrue($concert->fresh()->passwordMatches('oldmixed'));
        $this->assertTrue($concert->fresh()->passwordMatches('OLDMIXED'));
        $studio = Studio::factory()->create(['code' => 'StudioX']);
        $this->assertTrue($studio->matchesPhotoAccessCode('studiox'));
    }

    public function test_failed_customer_media_entry_survives_rollback_is_encrypted_and_report_is_admin_only(): void
    {
        $user = User::factory()->customer()->create();
        try {
            app(AddCustomerConcertVideo::class)->execute($user, 'Mistyped-code', 2026);
            $this->fail('Expected invalid access');
        } catch (ValidationException) {
        }
        $failure = MediaAccessCodeFailure::firstOrFail();
        $this->assertSame('Mistyped-code', $failure->entered_code);
        $this->assertNotSame('Mistyped-code', DB::table('media_access_code_failures')->value('entered_code'));
        $this->actingAs($user)->get(route('admin.media-sales.index', ['tab' => 'access_codes']))->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->get(route('admin.media-sales.index', ['tab' => 'access_codes']))->assertOk()->assertSee($user->email)->assertSee('Mistyped-code')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame('Mistyped-code', app(CustomerPrivacyData::class)->export($user)['media_access_code_failures'][0]['entered_code']);
        $this->travel(91)->days();
        $this->assertSame(1, app(PruneMediaCodeFailures::class)->execute());
        $this->assertDatabaseCount('media_access_code_failures', 0);
    }

    public function test_support_simulation_and_anonymous_requests_do_not_record_customer_mistakes(): void
    {
        $user = User::factory()->customer()->create();
        $service = app(MediaCodeFailures::class);
        $service->record(null, 'code', ['scope' => 'concert']);
        request()->attributes->set('support_session', true);
        $service->record($user, 'code', ['scope' => 'concert']);
        $this->assertDatabaseCount('media_access_code_failures', 0);
    }
}
