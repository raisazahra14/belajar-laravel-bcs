<?php

namespace App\Console\Commands;

use App\Models\WebhookDelivery;
use Illuminate\Console\Command;

class PruneWebhookDeliveriesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'webhooks:prune-deliveries
        {--days= : Jumlah hari retensi log pengiriman webhook (default dari konfigurasi WEBHOOK_DELIVERIES_RETENTION_DAYS)}
        {--include-active : Sertakan juga log berstatus pending/retrying yang sudah melewati batas retensi}
        {--dry-run : Simulasikan jumlah log yang akan dihapus tanpa mengubah database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bersihkan log pengiriman webhook (webhook_deliveries) lama yang telah melewati masa retensi.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $daysOption = $this->option('days');

        if ($daysOption !== null) {
            $rawDays = trim((string) $daysOption);
            if ($rawDays === '' || ! ctype_digit($rawDays) || (int) $rawDays < 1) {
                $this->error('Nilai --days harus berupa bilangan bulat positif minimal 1 hari.');

                return self::FAILURE;
            }
            $days = (int) $rawDays;
        } else {
            $days = max(1, (int) config('services.webhooks.retention_days', 30));
        }

        $cutoff = now()->subDays($days);

        $query = WebhookDelivery::query()
            ->when(
                ! $this->option('include-active'),
                fn ($q) => $q->whereIn('status', [WebhookDelivery::STATUS_SUCCEEDED, WebhookDelivery::STATUS_FAILED]),
            )
            ->where('created_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $count = (clone $query)->count();
            $this->info("[DRY RUN] Ditemukan {$count} log pengiriman webhook yang memenuhi syarat pembersihan (retensi {$days} hari, sebelum {$cutoff->toDateTimeString()}).");

            return self::SUCCESS;
        }

        $deleted = 0;

        while (($ids = (clone $query)->orderBy('id')->limit(500)->pluck('id'))->isNotEmpty()) {
            $deleted += WebhookDelivery::query()->whereIn('id', $ids)->delete();
        }

        $this->info("Berhasil menghapus {$deleted} log pengiriman webhook lama (retensi {$days} hari, sebelum {$cutoff->toDateTimeString()}).");

        return self::SUCCESS;
    }
}
