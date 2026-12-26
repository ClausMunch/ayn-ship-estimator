<?php

namespace Tests\Feature;

use App\Models\ModelVariant;
use App\Models\ShippingBatch;
use App\Services\EstimationService;
use App\Services\ScraperService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MaxCapacityImportTest extends TestCase
{
    use RefreshDatabase;

    private const DASHBOARD = <<<'HTML'
<p>2026/12/1</p>
<p>AYN Thor Clear Purple Max: 3140xx--3365xx</p>
<p>2026/12/3</p>
<p>AYN Thor Clear Purple Max（512）: 3198xx--3284xx</p>
<p>2026/12/4</p>
<p>AYN Thor Clear Purple Max（512）:&nbsp;3284xx--3417xx</p>
<p>AYN Thor Black Max (512 GB): 3200xx--3300xx</p>
<p>AYN Thor Rainbow Max （512）: 3264xx--3336xx</p>
<p>AYN Thor White Max(512): 3165xx--3190xx</p>
<p>AYN Odin 3 Max (512): 3100xx--3500xx</p>
<p>AYN Thor Clear Purple Max (256): 3100xx--3500xx</p>
HTML;

    public function test_parser_keeps_capacity_labelled_batches_separate(): void
    {
        $records = app(ScraperService::class)->parse(self::DASHBOARD);

        $this->assertSame([
            'clear-purple-max', 'clear-purple-max-512', 'clear-purple-max-512',
            'black-max-512', 'rainbow-max-512', 'white-max-512',
        ], array_column($records, 'slug'));
        $this->assertSame([
            'date' => '2026-12-04', 'slug' => 'clear-purple-max-512',
            'start' => 3284, 'end' => 3417,
        ], $records[2]);
    }

    public function test_import_provisions_variants_idempotently_and_keeps_old_ids_and_data(): void
    {
        $this->withoutVite();
        config(['services.browsershot.enabled' => false, 'app.key' => str_repeat('a', 32)]);
        foreach (['Clear Purple', 'Black', 'Rainbow', 'White'] as $index => $color) {
            ModelVariant::create([
                'name' => $color.' Max',
                'slug' => strtolower(str_replace(' ', '-', $color)).'-max',
                'display_order' => $index + 1,
                'color_config' => ['border' => '#123456'],
            ]);
        }
        $old = ModelVariant::where('slug', 'clear-purple-max')->firstOrFail();
        $oldId = $old->id;
        Http::fake(['www.ayntec.com/*' => Http::response(self::DASHBOARD, 200)]);

        $scraper = app(ScraperService::class);
        $first = $scraper->run();
        $this->assertSame('success', $first->status, $first->error ?? '');
        $this->assertSame(6, $first->recordsNew);
        $this->assertSame(0, $scraper->run()->recordsNew);
        $this->assertSame(8, ModelVariant::count());

        $variant = ModelVariant::where('slug', 'clear-purple-max-512')->firstOrFail();
        $this->assertSame('Clear Purple Max (512 GB)', $variant->name);
        $this->assertSame($old->color_config, $variant->color_config);
        $this->assertSame($oldId, $old->fresh()->id);
        $this->assertSame(3365, (int) $old->shippingBatches()->max('order_range_end'));
        $this->assertSame(3417, (int) $variant->shippingBatches()->max('order_range_end'));
        $this->assertSame(6, ShippingBatch::count());

        $this->assertSame([
            'type' => 'shipped', 'date' => '2026-12-04', 'formatted' => 'Fri, Dec 4, 2026',
        ], app(EstimationService::class)->estimate($variant->id, 3400));
        $this->assertNull(app(EstimationService::class)->estimate($oldId, 3400));

        $this->get('/api/data')->assertOk()->assertJsonFragment(['slug' => 'clear-purple-max-512']);
        $this->get('/')->assertOk()->assertSee('Clear Purple Max (512 GB)')
            ->assertSee('3284–3417')->assertSee('Latest AYN-reported Thor batch');
    }
}
