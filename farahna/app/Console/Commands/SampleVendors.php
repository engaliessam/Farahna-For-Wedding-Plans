<?php

namespace App\Console\Commands;

use App\Models\Vendor;
use Illuminate\Console\Command;

/**
 * php artisan vendors:samples            shows how many demo listings exist
 * php artisan vendors:samples --mark     marks every hand-added/seeded vendor as a demo listing
 *
 * Demo listings disappear from the public site once HIDE_SAMPLE_VENDORS=true.
 */
class SampleVendors extends Command
{
    protected $signature = 'vendors:samples {--mark : Mark all vendors that did not come from sign-up or an import as samples}';

    protected $description = 'Show or mark the demo vendor listings that are hidden at launch';

    public function handle(): int
    {
        if ($this->option('mark')) {
            $count = Vendor::query()->whereNull('source')->where('is_sample', false)->update(['is_sample' => true]);
            $this->info("Marked {$count} vendor(s) as samples.");
        }

        $samples = Vendor::query()->where('is_sample', true)->count();
        $real = Vendor::query()->where('is_sample', false)->count();
        $this->line("Sample vendors: {$samples}");
        $this->line("Real vendors: {$real}");
        $this->line('Samples hidden from the public site: '.(config('marketplace.hide_sample_vendors') ? 'yes' : 'no (set HIDE_SAMPLE_VENDORS=true)'));

        return self::SUCCESS;
    }
}
