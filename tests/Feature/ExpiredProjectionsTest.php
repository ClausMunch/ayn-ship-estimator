<?php

namespace Tests\Feature;

use App\Mail\DeviceStatusConfirmation;
use App\Mail\EstimateChanged;
use App\Models\ModelVariant;
use App\Models\ShippingBatch;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\EstimationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ExpiredProjectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_expired_projections_match_the_frontend_and_preserve_known_and_future_dates(): void
    {
        $variant = $this->variant();
        $estimator = app(EstimationService::class);
        Carbon::setTestNow('2027-01-01 22:00:00 UTC');
        $expired = ['type' => 'expired', 'latestReportedDate' => '2026-12-04', 'formatted' => 'Fri, Dec 4, 2026'];
        $this->assertSame($expired, $estimator->estimate($variant->id, 3420));
        $this->assertSame($expired, $estimator->estimate($variant->id, 3500));
        $this->assertNull($estimator->estimateDate($variant->id, 3420));
        $this->assertSame('shipped', $estimator->estimate($variant->id, 3400)['type']);
        $this->assertSame('2026-12-04', $estimator->estimateDate($variant->id, 3400)->toDateString());
        $this->assertSame(['type' => 'extrapolated', 'formatted' => 'Wed, Feb 3, 2027'], $estimator->estimate($variant->id, 4000));

        foreach (['2026-12-03 23:59:59 UTC', '2026-12-04 23:59:59 UTC'] as $now) {
            Carbon::setTestNow($now);
            $this->assertSame(['type' => 'extrapolated', 'formatted' => 'Fri, Dec 4, 2026'], $estimator->estimate($variant->id, 3420));
        }
        Carbon::setTestNow('2026-12-05 00:00:00 UTC');
        $this->assertSame($expired, $estimator->estimate($variant->id, 3420));
    }

    public function test_latest_batch_can_be_a_later_cleanup_at_a_duplicate_endpoint(): void
    {
        $variant = $this->variant();
        ShippingBatch::create(['model_variant_id' => $variant->id, 'ship_date' => '2026-12-06', 'order_range_start' => 3350, 'order_range_end' => 3417]);
        Carbon::setTestNow('2027-01-01 22:00:00 UTC');
        $this->assertSame(['type' => 'expired', 'latestReportedDate' => '2026-12-06', 'formatted' => 'Sun, Dec 6, 2026'], app(EstimationService::class)->estimate($variant->id, 3420));
    }

    public function test_expired_projection_never_sends_a_dated_email_and_does_not_block_confirmed_delivery(): void
    {
        Carbon::setTestNow('2027-01-01 22:00:00 UTC');
        Mail::fake();
        $variant = $this->variant();
        $unconfirmed = $this->subscriber($variant, 'unconfirmed@example.com');
        $confirmed = $this->subscriber($variant, 'confirmed@example.com');
        $confirmed->update(['shipped_confirmed_at' => '2026-12-07 12:00:00']);

        $this->artisan('notify')->assertSuccessful();
        Mail::assertNotQueued(EstimateChanged::class);
        $this->assertSame('2026-12-18', $unconfirmed->refresh()->last_estimated_date->toDateString());
        $this->artisan('subscribers:request-device-confirmations')->assertSuccessful();
        Mail::assertQueued(DeviceStatusConfirmation::class, fn ($mail): bool => $mail->subscriber->is($confirmed) && $mail->milestone === 'delivered');
        Mail::assertQueuedCount(1);

        $this->actingAs(User::factory()->create())->get('/admin/subscribers')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('subscribers.data.0.shipping_expectation.status', 'unknown')
            ->where('subscribers.data.0.shipping_expectation.ship_date', null)
            ->where('subscribers.data.1.shipping_expectation.status', 'unknown')
        );
    }

    public function test_expired_result_is_accepted_by_estimation_analytics(): void
    {
        $variant = $this->variant();
        $this->postJson('/api/track/estimation', ['model_variant_id' => $variant->id, 'order_prefix' => 3420, 'result_type' => 'expired'])->assertOk();
        $this->assertDatabaseHas('estimation_logs', ['model_variant_id' => $variant->id, 'order_prefix' => 3420, 'result_type' => 'expired']);
    }

    private function variant(): ModelVariant
    {
        $variant = ModelVariant::create(['name' => 'Clear Purple Max (512 GB)', 'slug' => 'test-512', 'display_order' => 1, 'color_config' => []]);
        $start = 2700;
        foreach ([['2026-10-08', 2876], ['2026-10-19', 2940], ['2026-10-30', 3023], ['2026-11-11', 3157], ['2026-11-23', 3198], ['2026-12-03', 3284], ['2026-12-04', 3417]] as [$date, $end]) {
            ShippingBatch::create(['model_variant_id' => $variant->id, 'ship_date' => $date, 'order_range_start' => $start, 'order_range_end' => $end]);
            $start = $end;
        }

        return $variant;
    }

    private function subscriber(ModelVariant $variant, string $email): Subscriber
    {
        return Subscriber::create([
            'email' => $email,
            'model_variant_id' => $variant->id,
            'order_prefix' => 3420,
            'last_estimated_date' => '2026-12-18',
            'email_verified_at' => now(),
            'verification_token' => Str::random(64),
            'unsubscribe_token' => Str::random(64),
        ]);
    }
}
