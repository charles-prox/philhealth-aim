<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class DownloadIconCommand extends Command
{
    protected $signature = 'aim:icon {names* : One or more Material Symbols Outlined icon names (e.g. dashboard receipt_long)}';

    protected $description = 'Download official Material Symbols Outlined SVG icon(s) into public/icons/ for local offline use';

    public function handle(): int
    {
        $dir = public_path('icons');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $failed = 0;
        foreach ($this->argument('names') as $rawName) {
            $name = preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string) $rawName)));
            if ($name === '') {
                continue;
            }

            $url = "https://fonts.gstatic.com/s/i/short-term/release/materialsymbolsoutlined/{$name}/default/24px.svg";
            $response = Http::timeout(15)->get($url);

            if ($response->successful() && str_contains($response->body(), '<svg')) {
                $svg = $response->body();
                if (!str_contains($svg, 'fill=')) {
                    $svg = str_replace('<svg ', '<svg fill="currentColor" ', $svg);
                }
                file_put_contents("{$dir}/{$name}.svg", $svg);
                $this->info("Saved public/icons/{$name}.svg");
            } else {
                $this->error("Failed to download '{$name}' (HTTP {$response->status()}). Verify the icon name at fonts.google.com/icons.");
                $failed++;
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
