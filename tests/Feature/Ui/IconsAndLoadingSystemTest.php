<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('serves all icons locally from public/icons/ with zero external Material Symbols CDN references', function () {
    $appLayout = file_get_contents(resource_path('views/layouts/app.blade.php'));
    $guestLayout = file_get_contents(resource_path('views/layouts/guest.blade.php'));

    expect($appLayout)->not->toContain('Material+Symbols')
        ->and($guestLayout)->not->toContain('Material+Symbols')
        ->and($appLayout)->toContain('<x-page-loader')
        ->and($guestLayout)->toContain('<x-page-loader');

    // Every static <x-icon name="..."> referenced in resources/views must exist in public/icons/
    $missing = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
    foreach ($iterator as $file) {
        if (!str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }
        $content = file_get_contents($file->getPathname());
        if (preg_match_all('/<x-icon[^>]*\b(?<!:)name="([a-z0-9_-]+)"/i', $content, $matches)) {
            foreach ($matches[1] as $name) {
                if (!is_file(public_path("icons/{$name}.svg"))) {
                    $missing[] = $name;
                }
            }
        }
    }

    expect($missing)->toBeEmpty();
});

it('renders x-icon inline SVG from public/icons/ and renders all x-skeleton variants cleanly', function () {
    $svgHtml = Blade::render('<x-icon name="dashboard" class="text-[20px] text-[#001e40]" />');
    expect($svgHtml)
        ->toContain('<svg')
        ->toContain('fill="currentColor"')
        ->toContain('text-[20px]');

    foreach (['table', 'cards', 'list', 'calendar', 'detail'] as $variant) {
        $skeletonHtml = Blade::render('<x-skeleton :variant="$variant" :rows="3" :cols="4" :count="4" />', ['variant' => $variant]);
        expect($skeletonHtml)
            ->toContain('aim-shimmer')
            ->toContain('aria-busy="true"');
    }
});

it('renders global page loader and table skeletons on authenticated admin pages', function () {
    Role::firstOrCreate(['name' => 'System Admin']);
    $admin = User::factory()->create();
    $admin->assignRole('System Admin');

    $this->actingAs($admin)
        ->get(route('admin.account-codes'))
        ->assertOk()
        ->assertSee('aimPageLoader', false)
        ->assertSee('aim-shimmer', false)
        ->assertDontSee('Material+Symbols', false);
});
